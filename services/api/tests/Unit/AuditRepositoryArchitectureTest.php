<?php

namespace Tests\Unit;

use App\Repositories\AuditRepository;
use App\Services\AuditLogger;
use Tests\TestCase;

class AuditRepositoryArchitectureTest extends TestCase
{
    public function test_audit_logger_delegates_persistence_to_audit_repository(): void
    {
        $source = file_get_contents((new \ReflectionClass(AuditLogger::class))->getFileName());

        $this->assertIsString($source);
        $this->assertStringNotContainsString('DB::', $source);
        $this->assertStringContainsString('AuditRepository', $source);
        $this->assertTrue(method_exists(AuditRepository::class, 'insert'));
    }

    public function test_audit_logger_keeps_sensitive_metadata_redaction(): void
    {
        $repository = \Mockery::mock(AuditRepository::class);
        $repository->shouldReceive('insert')
            ->once()
            ->with(\Mockery::on(function (array $event): bool {
                $metadata = json_decode($event['metadata_json'], true);

                return ($metadata['safe'] ?? null) === 'kept'
                    && ! array_key_exists('password', $metadata)
                    && ($metadata['nested']['count'] ?? null) === 2
                    && ! array_key_exists('token', $metadata['nested'] ?? []);
            }));

        app()->instance(AuditRepository::class, $repository);
        app(AuditLogger::class)->record('TEST', 'workspace-1', 'user-1', [
            'safe' => 'kept',
            'password' => 'never-store',
            'nested' => ['token' => 'never-store', 'count' => 2],
        ]);
    }
}
