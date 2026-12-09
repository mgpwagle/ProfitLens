<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiSecurityHeadersTest extends TestCase
{
    public function test_api_responses_include_baseline_security_headers_and_are_not_cached(): void
    {
        $this->getJson('/api/v1/health/live')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}
