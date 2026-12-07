<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_login_with_hashed_password(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'Owner@Example.com',
            'display_name' => 'Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated()->assertJsonPath('data.user.email', 'owner@example.com');

        $this->assertDatabaseMissing('users', ['email_normalized' => 'owner@example.com', 'password_hash' => 'a-very-long-secret-password']);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'a-very-long-secret-password',
        ])->assertOk()->assertJsonStructure(['data' => ['token', 'token_type', 'expires_at', 'user' => ['id', 'email', 'display_name']]]);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable();
    }

    public function test_logout_revokes_token_and_prevents_reuse(): void
    {
        $user = $this->registerUser();
        $token = $this->loginUser();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    private function registerUser(): string
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'test@example.com', 'display_name' => 'Test', 'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        return 'test@example.com';
    }

    private function loginUser(): string
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'test@example.com', 'password' => 'a-very-long-secret-password',
        ])->assertOk();
        return $response->json('data.token');
    }
}
