<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiErrorEnvelopeTest extends TestCase
{
    public function test_validation_errors_use_the_standard_api_envelope(): void
    {
        $response = $this->postJson('/api/v1/auth/register', []);

        $response->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonPath('error.message', 'One or more fields need attention.')
            ->assertJsonStructure(['error' => ['code', 'message', 'details']]);
    }

    public function test_missing_api_routes_use_the_standard_not_found_envelope(): void
    {
        $response = $this->getJson('/api/v1/route-that-does-not-exist');

        $response->assertNotFound()
            ->assertJsonPath('error.code', 'NOT_FOUND')
            ->assertJsonStructure(['error' => ['code', 'message']]);
    }
}
