<?php

namespace App\Services;

use App\Mail\AccountSecurityMail;
use App\Models\AuthSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;

class AccountRecoveryService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function sendVerification(User $user): void
    {
        if ($user->email_verified_at !== null) {
            return;
        }

        $token = $this->issue($user, 'EMAIL_VERIFICATION', (int) config('identity.email_verification_ttl_minutes', 60));
        $url = rtrim((string) config('app.url'), '/').'/verify-email?token='.$token;
        try {
            $this->deliver($user, 'Verify your ProfitLens email', "Hello {$user->display_name},\n\nVerify your email address using this link (valid for '.(int) config('identity.email_verification_ttl_minutes', 60).' minutes):\n{$url}\n\nIf you did not request this, you can ignore this message.");
        } catch (\Throwable $exception) {
            Log::warning('Account verification email delivery failed.', ['purpose' => 'EMAIL_VERIFICATION', 'exception' => class_basename($exception)]);
        }
    }

    public function requestPasswordReset(string $email): void
    {
        $user = User::query()->where('email_lookup_hash', $this->emailLookupHash(mb_strtolower(trim($email))))->first();
        if (! $user || $user->status !== 'ACTIVE') {
            return;
        }

        $token = $this->issue($user, 'PASSWORD_RESET', (int) config('identity.password_reset_ttl_minutes', 30));
        $url = rtrim((string) config('app.url'), '/').'/reset-password?token='.$token;
        try {
            $this->deliver($user, 'Reset your ProfitLens password', "Hello {$user->display_name},\n\nReset your password using this link (valid for '.(int) config('identity.password_reset_ttl_minutes', 30).' minutes):\n{$url}\n\nIf you did not request this, you can ignore this message.");
        } catch (\Throwable $exception) {
            Log::warning('Account recovery email delivery failed.', ['purpose' => 'PASSWORD_RESET', 'exception' => class_basename($exception)]);
        }
    }

    public function verifyEmail(string $token): bool
    {
        return DB::transaction(function () use ($token): bool {
            $challenge = $this->lockChallenge($token, 'EMAIL_VERIFICATION');
            if (! $challenge) {
                return false;
            }

            $user = User::query()->whereKey($challenge->user_id)->lockForUpdate()->first();
            if (! $user || $user->status !== 'ACTIVE') {
                return false;
            }

            $user->forceFill(['email_verified_at' => now()])->save();
            DB::table('account_security_challenges')->where('user_id', $user->id)
                ->where('purpose', 'EMAIL_VERIFICATION')->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);
            $this->audit->record('IDENTITY_EMAIL_VERIFIED', null, $user->id);

            return true;
        });
    }

    public function resetPassword(string $token, string $password): bool
    {
        return DB::transaction(function () use ($token, $password): bool {
            $challenge = $this->lockChallenge($token, 'PASSWORD_RESET');
            if (! $challenge) {
                return false;
            }

            $user = User::query()->whereKey($challenge->user_id)->lockForUpdate()->first();
            if (! $user || $user->status !== 'ACTIVE') {
                return false;
            }

            $user->forceFill(['password_hash' => Hash::make($password)])->save();
            AuthSession::query()->where('user_id', $user->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
            DB::table('account_security_challenges')->where('user_id', $user->id)
                ->where('purpose', 'PASSWORD_RESET')->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);
            $this->audit->record('IDENTITY_PASSWORD_RESET', null, $user->id);

            return true;
        });
    }

    private function issue(User $user, string $purpose, int $minutes): string
    {
        $token = Str::random(64);
        DB::transaction(function () use ($user, $purpose, $minutes, $token): void {
            DB::table('account_security_challenges')->where('user_id', $user->id)
                ->where('purpose', $purpose)->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);
            DB::table('account_security_challenges')->insert([
                'id' => (string) Str::uuid(),
                'user_id' => $user->id,
                'purpose' => $purpose,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addMinutes($minutes),
                'consumed_at' => null,
                'attempts' => 0,
                'created_at' => now(),
            ]);
        });

        return $token;
    }

    private function lockChallenge(string $token, string $purpose): ?object
    {
        $challenge = DB::table('account_security_challenges')
            ->where('token_hash', hash('sha256', $token))
            ->where('purpose', $purpose)->lockForUpdate()->first();

        if (! $challenge || $challenge->consumed_at !== null || now()->greaterThanOrEqualTo($challenge->expires_at) || (int) $challenge->attempts >= (int) config('identity.challenge_max_attempts', 5)) {
            if ($challenge) {
                DB::table('account_security_challenges')->where('id', $challenge->id)
                    ->increment('attempts');
            }

            return null;
        }

        DB::table('account_security_challenges')->where('id', $challenge->id)->increment('attempts');

        return $challenge;
    }

    private function deliver(User $user, string $subject, string $body): void
    {
        $key = (string) config('identity.email_lookup_key');
        if (strlen($key) < 32) {
            throw new RuntimeException('EMAIL_LOOKUP_KEY must be configured.');
        }

        Mail::to($user->emailAddress())->queue(new AccountSecurityMail($subject, $body));
    }

    private function emailLookupHash(string $email): string
    {
        $key = (string) config('identity.email_lookup_key');
        if (strlen($key) < 32) {
            throw new RuntimeException('EMAIL_LOOKUP_KEY must be configured.');
        }

        return hash_hmac('sha256', $email, $key);
    }
}
