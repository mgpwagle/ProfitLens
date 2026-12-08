<?php

namespace App\Http\Middleware;

use App\Models\AuthSession;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plain = $request->bearerToken();
        if (! is_string($plain) || strlen($plain) < 40) {
            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication required.']], 401);
        }

        $session = AuthSession::query()->where('token_hash', hash('sha256', $plain))
            ->whereNull('revoked_at')->where('expires_at', '>', now())->first();

        if (! $session) {
            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication required.']], 401);
        }

        $idleDays = max(1, (int) config('identity.session_idle_timeout_days', 7));
        $lastUsedAt = $session->last_used_at ?? $session->created_at;
        if ($lastUsedAt === null || now()->greaterThanOrEqualTo(\Illuminate\Support\Carbon::parse($lastUsedAt)->addDays($idleDays))) {
            AuthSession::query()->whereKey($session->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);

            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication required.']], 401);
        }

        $touchInterval = max(1, (int) config('identity.session_last_used_write_interval_minutes', 5));
        if ($lastUsedAt === null || now()->diffInMinutes(\Illuminate\Support\Carbon::parse($lastUsedAt)) >= $touchInterval) {
            AuthSession::query()->whereKey($session->id)->whereNull('revoked_at')->update(['last_used_at' => now()]);
        }

        $user = User::query()->whereKey($session->user_id)->where('status', 'ACTIVE')->first();
        if (! $user) {
            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication required.']], 401);
        }

        $request->attributes->set('auth_session', $session);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
