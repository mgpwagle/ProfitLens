<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Fixtures\FailingQueueProbe;
use Tests\TestCase;

class QueueFailureHandlingTest extends TestCase
{
    use RefreshDatabase;

    public function test_exhausted_queue_job_is_recorded_in_failed_jobs_without_dumping_payload(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.after_commit' => false]);
        Queue::connection('database')->push(new FailingQueueProbe);

        Artisan::call('queue:work', [
            'connection' => 'database',
            '--once' => true,
            '--tries' => 1,
            '--timeout' => 10,
        ]);

        $this->assertDatabaseCount('failed_jobs', 1);
        $failed = (array) DB::table('failed_jobs')->first();
        $this->assertArrayHasKey('payload', $failed);
        $this->assertStringContainsString('FailingQueueProbe', $failed['payload']);
        $this->assertSame(1, Artisan::call('profitlens:queue-health'));
        $this->assertStringNotContainsString('Intentional queue failure test', Artisan::output());
    }

    public function test_database_queue_uses_after_commit_and_retry_window_exceeds_worker_timeout(): void
    {
        $connection = config('queue.connections.database');

        $this->assertTrue($connection['after_commit']);
        $this->assertGreaterThan(90, $connection['retry_after']);
        $this->assertSame('database-uuids', config('queue.failed.driver'));
    }
}
