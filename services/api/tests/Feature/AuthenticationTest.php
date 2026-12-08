<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_login_with_encrypted_email_and_hashed_password(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'Owner@Example.com',
            'display_name' => 'Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated()->assertJsonPath('data.user.email', 'owner@example.com');

        $stored = DB::table('users')->first();
        $this->assertNotSame('owner@example.com', $stored->email_ciphertext);
        $this->assertSame('owner@example.com', Crypt::decryptString($stored->email_ciphertext));
        $this->assertNotSame('a-very-long-secret-password', $stored->password_hash);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'a-very-long-secret-password',
        ])->assertOk()->assertJsonStructure(['data' => ['token', 'token_type', 'expires_at', 'user' => ['id', 'email', 'display_name']]]);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'IDENTITY_REGISTERED']);
        $this->assertDatabaseHas('audit_events', ['event_type' => 'IDENTITY_LOGIN']);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
            ->assertUnprocessable();
    }

    public function test_logout_revokes_token_and_prevents_reuse(): void
    {
        $this->registerUser();
        $token = $this->loginUser();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseHas('audit_events', ['event_type' => 'IDENTITY_LOGOUT']);
    }

    public function test_user_can_list_and_revoke_only_their_own_sessions(): void
    {
        $this->registerUser();
        $token = $this->loginUser();
        $this->withToken($token)->getJson('/api/v1/auth/sessions')->assertOk()->assertJsonCount(1, 'data');
        $sessionId = DB::table('auth_sessions')->value('id');
        $this->withToken($token)->deleteJson('/api/v1/auth/sessions/'.$sessionId)->assertOk()
            ->assertJsonPath('data.revoked', true);
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_idle_session_is_revoked_and_cannot_access_protected_routes(): void
    {
        $this->registerUser();
        $token = $this->loginUser();
        DB::table('auth_sessions')->where('token_hash', hash('sha256', $token))
            ->update(['last_used_at' => now()->subDays(8)]);

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseMissing('auth_sessions', [
            'token_hash' => hash('sha256', $token),
            'revoked_at' => null,
        ]);
    }

    public function test_user_can_revoke_other_sessions_without_revoking_current_session(): void
    {
        $this->registerUser();
        $currentToken = $this->loginUser();
        $otherToken = $this->loginUser();

        $this->withToken($currentToken)->postJson('/api/v1/auth/sessions/revoke-others')
            ->assertOk()->assertJsonPath('data.revoked_count', 1)
            ->assertJsonPath('data.current_session_preserved', true);

        $this->withToken($currentToken)->getJson('/api/v1/me')->assertOk();
        $this->withToken($otherToken)->getJson('/api/v1/me')->assertUnauthorized();
        $this->assertDatabaseHas('audit_events', ['event_type' => 'IDENTITY_OTHER_SESSIONS_REVOKED']);
    }

    public function test_expired_session_cannot_access_protected_routes(): void
    {
        $this->registerUser();
        $token = $this->loginUser();
        DB::table('auth_sessions')->where('token_hash', hash('sha256', $token))
            ->update(['expires_at' => now()->subMinute()]);
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    private function registerUser(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'test@example.com', 'display_name' => 'Test', 'password' => 'a-very-long-secret-password',
        ])->assertCreated();
    }

    private function loginUser(): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => 'test@example.com', 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
    }
}
