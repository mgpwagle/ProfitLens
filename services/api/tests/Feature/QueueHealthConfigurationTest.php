<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QueueHealthConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_health_command_uses_configured_queue_and_failed_job_tables(): void
    {
        Schema::create('tenant_queue_jobs', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('tenant_failed_queue', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });

        $now = now()->timestamp;
        DB::table('tenant_queue_jobs')->insert([
            ['queue' => 'reports', 'payload' => 'private-payload', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now, 'created_at' => $now - 30],
            ['queue' => 'default', 'payload' => 'other-queue', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now, 'created_at' => $now - 900],
        ]);
        DB::table('tenant_failed_queue')->insert([
            'uuid' => 'failed-uuid',
            'connection' => 'database',
            'queue' => 'reports',
            'payload' => 'private-failed-payload',
            'exception' => 'test exception',
            'failed_at' => now(),
        ]);

        config([
            'queue.default' => 'database',
            'queue.connections.database.driver' => 'database',
            'queue.connections.database.connection' => DB::getDefaultConnection(),
            'queue.connections.database.table' => 'tenant_queue_jobs',
            'queue.connections.database.queue' => 'reports',
            'queue.failed.driver' => 'database-uuids',
            'queue.failed.database' => DB::getDefaultConnection(),
            'queue.failed.table' => 'tenant_failed_queue',
        ]);

        $this->assertSame(1, Artisan::call('profitlens:queue-health'));
        $output = Artisan::output();
        $summary = json_decode(trim($output), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('database', $summary['queue_connection']);
        $this->assertSame('reports', $summary['queue']);
        $this->assertSame('tenant_queue_jobs', $summary['jobs_table']);
        $this->assertSame(1, $summary['pending_jobs']);
        $this->assertSame('tenant_failed_queue', $summary['failed_jobs_table']);
        $this->assertSame(1, $summary['failed_jobs']);
        $this->assertStringNotContainsString('private-payload', $output);
        $this->assertStringNotContainsString('private-failed-payload', $output);
    }

    public function test_health_command_fails_closed_for_unsupported_queue_driver(): void
    {
        config(['queue.default' => 'redis', 'queue.connections.redis.driver' => 'redis']);

        $this->assertSame(1, Artisan::call('profitlens:queue-health'));
        $summary = json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);

        $this->assertFalse($summary['monitor_supported']);
        $this->assertSame('redis', $summary['queue_driver']);
    }
}
