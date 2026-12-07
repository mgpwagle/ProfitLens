<?php

namespace App\Http\Middleware;

use App\Models\AuthSession;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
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

        $user = User::query()->whereKey($session->user_id)->where('status', 'ACTIVE')->first();
        if (! $user) {
            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication required.']], 401);
        }

        $request->attributes->set('auth_session', $session);
        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
