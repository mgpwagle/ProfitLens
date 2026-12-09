<?php

namespace Tests\Feature;

use App\Services\InboxProcessor;
use App\Services\OutboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class OutboxInboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_outbox_append_requires_the_business_transaction_and_is_atomic(): void
    {
        $workspaceId = $this->createWorkspace();
        $service = app(OutboxService::class);

        try {
            DB::transaction(function () use ($service, $workspaceId): void {
                $service->append($workspaceId, 'invoice', 'invoice-1', 1, 'invoice.created', ['invoice_id' => 'invoice-1'], 'INGESTION');
                throw new \RuntimeException('rollback producer');
            });
        } catch (\RuntimeException) {
            $this->assertDatabaseCount('outbox_events', 0);
        }

        $first = DB::transaction(fn () => $service->append(
            $workspaceId, 'invoice', 'invoice-1', 1, 'invoice.created',
            ['invoice_id' => 'invoice-1'], 'INGESTION',
        ));
        $second = DB::transaction(fn () => $service->append(
            $workspaceId, 'invoice', 'invoice-1', 2, 'invoice.updated',
            ['invoice_id' => 'invoice-1'], 'INGESTION',
        ));

        $this->assertSame(1, (int) DB::table('outbox_events')->where('event_id', $first)->value('sequence_no'));
        $this->assertSame(2, (int) DB::table('outbox_events')->where('event_id', $second)->value('sequence_no'));
    }

    public function test_outbox_rejects_missing_or_suspended_workspace_context(): void
    {
        $workspaceId = $this->createWorkspace();
        DB::table('workspaces')->where('id', $workspaceId)->update(['status' => 'SUSPENDED']);

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(fn () => app(OutboxService::class)->append(
            $workspaceId, 'invoice', 'suspended-invoice', 1, 'invoice.created',
            ['invoice_id' => 'suspended-invoice'], 'INGESTION',
        ));
    }

    public function test_inbox_refuses_to_run_consumer_effect_for_suspended_workspace(): void
    {
        $workspaceId = $this->createWorkspace();
        $eventId = DB::transaction(fn () => app(OutboxService::class)->append(
            $workspaceId, 'invoice', 'suspended-consumer', 1, 'invoice.created',
            ['invoice_id' => 'suspended-consumer'], 'INGESTION',
        ));
        $event = (array) DB::table('outbox_events')->where('event_id', $eventId)->first();
        DB::table('workspaces')->where('id', $workspaceId)->update(['status' => 'SUSPENDED']);
        $effectCalled = false;

        try {
            app(InboxProcessor::class)->process('suspended-consumer', $event, function () use (&$effectCalled): void {
                $effectCalled = true;
            });
            $this->fail('Suspended workspace events must not be processed.');
        } catch (InvalidArgumentException) {
            $this->assertFalse($effectCalled);
        }
    }

    public function test_outbox_rejects_sensitive_payload_keys(): void
    {
        $workspaceId = $this->createWorkspace();

        $this->expectException(InvalidArgumentException::class);
        DB::transaction(fn () => app(OutboxService::class)->append(
            $workspaceId, 'invoice', 'invoice-2', 1, 'invoice.created',
            ['nested' => ['access_token' => 'must-not-persist']], 'INGESTION',
        ));
    }

    public function test_inbox_deduplicates_and_holds_out_of_order_events_until_gap_is_filled(): void
    {
        $workspaceId = $this->createWorkspace();
        $service = app(OutboxService::class);
        $eventIds = [];
        foreach ([1, 2] as $version) {
            $eventIds[] = DB::transaction(fn () => $service->append(
                $workspaceId, 'invoice', 'invoice-3', $version, 'invoice.changed',
                ['invoice_id' => 'invoice-3', 'version' => $version], 'INGESTION',
            ));
        }
        $rows = DB::table('outbox_events')->whereIn('event_id', $eventIds)->orderBy('sequence_no')->get();
        $events = $rows->map(fn ($row) => (array) $row)->all();
        $calls = 0;
        $processor = app(InboxProcessor::class);

        $this->assertFalse($processor->process('analytics-projection', $events[1], function () use (&$calls): void { $calls++; }));
        $this->assertSame('SEQUENCE_GAP', DB::table('inbox_events')->where('event_id', $eventIds[1])->value('processing_state'));
        config(['queue.default' => 'database', 'queue.connections.database.driver' => 'database', 'queue.connections.database.connection' => null, 'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => 'default', 'queue.failed.driver' => 'database-uuids', 'queue.failed.database' => config('database.default'), 'queue.failed.table' => 'failed_jobs']);
        $this->assertSame(1, \Illuminate\Support\Facades\Artisan::call('profitlens:queue-health'));
        $health = json_decode(trim(\Illuminate\Support\Facades\Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $health['inbox_sequence_gaps']);

        $this->assertTrue($processor->process('analytics-projection', $events[0], function () use (&$calls): void { $calls++; }));
        $this->assertTrue($processor->process('analytics-projection', $events[1], function () use (&$calls): void { $calls++; }));
        $this->assertFalse($processor->process('analytics-projection', $events[1], function () use (&$calls): void { $calls++; }));
        $this->assertSame(2, $calls);
        $this->assertSame(2, (int) DB::table('inbox_cursors')->where('consumer_name', 'analytics-projection')->value('last_sequence'));
    }

    public function test_outbox_publisher_dispatches_and_acknowledges_claimed_event(): void
    {
        Event::fake();
        $workspaceId = $this->createWorkspace();
        $eventId = DB::transaction(fn () => app(OutboxService::class)->append(
            $workspaceId, 'invoice', 'invoice-4', 1, 'invoice.created',
            ['invoice_id' => 'invoice-4'], 'INGESTION',
        ));

        $this->artisan('profitlens:outbox-publish')->assertExitCode(0);
        $this->assertSame('PUBLISHED', DB::table('outbox_events')->where('event_id', $eventId)->value('status'));
        Event::assertDispatched(\App\Events\OutboxMessagePublished::class);
    }


    public function test_later_aggregate_events_wait_until_prior_event_is_published(): void
    {
        $workspaceId = $this->createWorkspace();
        $service = app(OutboxService::class);
        $first = DB::transaction(fn () => $service->append(
            $workspaceId, 'invoice', 'ordered-aggregate', 1, 'invoice.created',
            ['invoice_id' => 'ordered-aggregate'], 'INGESTION',
        ));
        $second = DB::transaction(fn () => $service->append(
            $workspaceId, 'invoice', 'ordered-aggregate', 2, 'invoice.updated',
            ['invoice_id' => 'ordered-aggregate'], 'INGESTION',
        ));

        DB::table('outbox_events')->where('event_id', $first)->update(['status' => 'DEAD_LETTER']);
        Event::fake();

        $this->artisan('profitlens:outbox-publish')->assertExitCode(0);

        $this->assertSame('DEAD_LETTER', DB::table('outbox_events')->where('event_id', $first)->value('status'));
        $this->assertSame('PENDING', DB::table('outbox_events')->where('event_id', $second)->value('status'));
        Event::assertNotDispatched(\App\Events\OutboxMessagePublished::class);
    }

    public function test_inbox_failure_uses_backoff_and_successful_retry(): void
    {
        $workspaceId = $this->createWorkspace();
        $eventId = DB::transaction(fn () => app(OutboxService::class)->append(
            $workspaceId, 'invoice', 'invoice-retry', 1, 'invoice.created',
            ['invoice_id' => 'invoice-retry'], 'INGESTION',
        ));
        $event = (array) DB::table('outbox_events')->where('event_id', $eventId)->first();
        $processor = app(InboxProcessor::class);

        try {
            $processor->process('retry-consumer', $event, static function (): void {
                throw new \RuntimeException('transient consumer failure');
            });
            $this->fail('The simulated consumer failure should be rethrown.');
        } catch (\RuntimeException) {
            $row = DB::table('inbox_events')->where('consumer_name', 'retry-consumer')->where('event_id', $eventId)->first();
            $this->assertSame('RETRY', $row->processing_state);
            $this->assertSame(1, (int) $row->attempt_count);
        }

        config(['queue.default' => 'database', 'queue.connections.database.driver' => 'database', 'queue.connections.database.connection' => null, 'queue.connections.database.table' => 'jobs', 'queue.connections.database.queue' => 'default', 'queue.failed.driver' => 'database-uuids', 'queue.failed.database' => config('database.default'), 'queue.failed.table' => 'failed_jobs']);
        $this->assertSame(1, \Illuminate\Support\Facades\Artisan::call('profitlens:queue-health'));

        $this->assertFalse($processor->process('retry-consumer', $event, static fn () => true));
        \Illuminate\Support\Carbon::setTestNow(now()->addSeconds(31));
        $this->assertTrue($processor->process('retry-consumer', $event, static fn () => ['projection_id' => 'p-1']));
        $row = DB::table('inbox_events')->where('consumer_name', 'retry-consumer')->where('event_id', $eventId)->first();
        $this->assertSame('PROCESSED', $row->processing_state);
        $this->assertSame(2, (int) $row->attempt_count);
        \Illuminate\Support\Carbon::setTestNow();
    }


    public function test_inbox_moves_to_dead_letter_after_twelve_failed_effect_attempts(): void
    {
        $workspaceId = $this->createWorkspace();
        $eventId = DB::transaction(fn () => app(OutboxService::class)->append(
            $workspaceId, 'invoice', 'invoice-dead-letter', 1, 'invoice.created',
            ['invoice_id' => 'invoice-dead-letter'], 'INGESTION',
        ));
        $event = (array) DB::table('outbox_events')->where('event_id', $eventId)->first();
        $processor = app(InboxProcessor::class);
        $base = now();

        for ($attempt = 1; $attempt <= 12; $attempt++) {
            \Illuminate\Support\Carbon::setTestNow($base->copy()->addSeconds(100000 * $attempt));
            try {
                $processor->process('dead-letter-consumer', $event, static function (): void {
                    throw new \RuntimeException('permanent consumer failure');
                });
                $this->fail('The simulated consumer failure should be rethrown.');
            } catch (\RuntimeException) {
                $row = DB::table('inbox_events')->where('consumer_name', 'dead-letter-consumer')
                    ->where('event_id', $eventId)->first();
                $this->assertSame($attempt, (int) $row->attempt_count);
            }
        }

        $this->assertSame('DEAD_LETTER', $row->processing_state);
        $this->assertNotNull($row->dead_lettered_at);
        $this->assertFalse($processor->process('dead-letter-consumer', $event, static fn () => true));
        \Illuminate\Support\Carbon::setTestNow();
    }

    private function createWorkspace(): string
    {
        $email = 'outbox-'.Str::uuid().'@example.com';
        $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'Outbox Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');

        return $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Outbox Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
    }
}
