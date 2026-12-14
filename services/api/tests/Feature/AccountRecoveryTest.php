<?php

namespace Tests\Feature;

use App\Mail\AccountSecurityMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class AccountRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    public function test_password_reset_uses_single_use_hashed_challenge_and_revokes_all_sessions(): void
    {
        $this->registerUser();
        $token = $this->loginUser('original-password-123');
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'owner@example.com'])
            ->assertAccepted()
            ->assertJsonPath('data.message', 'If an account matches those details, password reset instructions will be sent.');

        $resetToken = $this->tokenFromSentMail('Reset your ProfitLens password');
        $this->assertDatabaseHas('account_security_challenges', [
            'purpose' => 'PASSWORD_RESET',
            'token_hash' => hash('sha256', $resetToken),
            'consumed_at' => null,
        ]);

        $this->postJson('/api/v1/auth/password/reset', [
            'token' => $resetToken,
            'password' => 'replacement-password-456',
        ])->assertOk()->assertJsonPath('data.password_reset', true);

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/password/reset', [
            'token' => $resetToken,
            'password' => 'another-password-789',
        ])->assertUnprocessable();

        $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => 'replacement-password-456',
        ])->assertOk();

        $this->assertDatabaseHas('audit_events', ['event_type' => 'IDENTITY_PASSWORD_RESET']);
    }

    public function test_password_reset_request_does_not_disclose_unknown_accounts(): void
    {
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'missing@example.com'])
            ->assertAccepted()
            ->assertJsonPath('data.message', 'If an account matches those details, password reset instructions will be sent.');

        Mail::assertNothingOutgoing();
        $this->assertDatabaseCount('account_security_challenges', 0);
    }

    public function test_email_verification_challenge_is_single_use_and_stored_as_hash(): void
    {
        $this->registerUser();
        $token = $this->loginUser('original-password-123');

        $verificationToken = $this->tokenFromSentMail('Verify your ProfitLens email');
        $this->assertDatabaseHas('account_security_challenges', [
            'purpose' => 'EMAIL_VERIFICATION',
            'token_hash' => hash('sha256', $verificationToken),
            'consumed_at' => null,
        ]);

        $this->postJson('/api/v1/auth/email/verify', ['token' => $verificationToken])
            ->assertOk()->assertJsonPath('data.verified', true);
        $this->postJson('/api/v1/auth/email/verify', ['token' => $verificationToken])
            ->assertUnprocessable();

        $this->assertNotNull(DB::table('users')->value('email_verified_at'));
        $this->assertDatabaseHas('audit_events', ['event_type' => 'IDENTITY_EMAIL_VERIFIED']);
    }

    private function registerUser(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'owner@example.com',
            'display_name' => 'Owner',
            'password' => 'original-password-123',
        ])->assertCreated();
    }

    private function loginUser(string $password): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => 'owner@example.com',
            'password' => $password,
        ])->assertOk()->json('data.token');
    }

    private function tokenFromSentMail(string $expectedSubject): string
    {
        $token = null;
        Mail::assertQueued(AccountSecurityMail::class, function (AccountSecurityMail $mail) use (&$token, $expectedSubject): bool {
            if ($mail->subjectLine !== $expectedSubject || preg_match('/token=([A-Za-z0-9]{64})/', $mail->bodyText, $matches) !== 1) {
                return false;
            }

            $token = $matches[1];

            return true;
        });

        $this->assertNotNull($token);

        return (string) $token;
    }
}
