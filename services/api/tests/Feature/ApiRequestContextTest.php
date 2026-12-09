<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiRequestContextTest extends TestCase
{
    public function test_stderr_logging_uses_json_formatter_by_default(): void
    {
        $this->assertSame(\Monolog\Formatter\JsonFormatter::class, config('logging.channels.stderr.formatter'));
    }

    public function test_valid_request_id_is_returned_and_added_to_log_context(): void
    {
        Log::shouldReceive('withContext')->once()->with(['correlation_id' => 'owner-test-123']);
        Log::shouldReceive('withoutContext')->once();
        Log::shouldReceive('info')->once()->with('api.request.completed', \Mockery::on(
            fn (array $context): bool => $context['method'] === 'GET'
                && $context['path'] === '/api/v1/health/live'
                && $context['status'] === 200
                && is_int($context['duration_ms'])
        ));

        $this->withHeader('X-Request-ID', 'owner-test-123')
            ->getJson('/api/v1/health/live')
            ->assertOk()
            ->assertHeader('X-Request-ID', 'owner-test-123');
    }

    public function test_unhandled_api_errors_also_return_the_correlation_id(): void
    {
        Route::get('/api/v1/testing/request-context-failure', static function () {
            throw new RuntimeException('sensitive internal detail');
        });

        $this->withHeader('X-Request-ID', 'failure-trace-42')
            ->getJson('/api/v1/testing/request-context-failure')
            ->assertStatus(500)
            ->assertHeader('X-Request-ID', 'failure-trace-42')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('error.code', 'INTERNAL_ERROR');
    }

    public function test_invalid_request_id_is_replaced_with_a_safe_generated_id(): void
    {
        Log::shouldReceive('withContext')->once()->with(\Mockery::on(
            fn (array $context): bool => isset($context['correlation_id'])
                && preg_match('/\A[0-9a-f-]{36}\z/i', $context['correlation_id']) === 1
        ));
        Log::shouldReceive('withoutContext')->once();
        Log::shouldReceive('info')->once();

        $response = $this->withHeader('X-Request-ID', "bad-id\nsecret=do-not-log")
            ->getJson('/api/v1/health/live')
            ->assertOk();

        $this->assertMatchesRegularExpression('/\A[0-9a-f-]{36}\z/i', (string) $response->headers->get('X-Request-ID'));
        $this->assertStringNotContainsString('secret', (string) $response->headers->get('X-Request-ID'));
    }
}
