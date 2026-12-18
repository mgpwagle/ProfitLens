<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\IdentityBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AccountRecoveryService;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request, IdentityBusinessObject $identity, AuditLogger $audit, AccountRecoveryService $recovery)
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'display_name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'min:12', 'max:200'],
        ]);

        $user = $identity->register($data, $audit);
        $recovery->sendVerification($user);

        return response()->json(['data' => ['user' => [
            'id' => $user->id,
            'email' => $user->emailAddress(),
            'display_name' => $user->display_name,
        ]]], 201);
    }

    public function login(Request $request, IdentityBusinessObject $identity, AuditLogger $audit)
    {
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $result = $identity->login($data, (string) $request->ip(), $audit);
        $user = $result['user'];

        return response()->json(['data' => [
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'expires_at' => $result['session']->expires_at,
            'user' => [
                'id' => $user->id,
                'email' => $user->emailAddress(),
                'display_name' => $user->display_name,
            ],
        ]]);
    }

    public function logout(Request $request, IdentityBusinessObject $identity, AuditLogger $audit)
    {
        $identity->logout($request->attributes->get('auth_session'), (string) $request->user()->id, $audit);

        return response()->json(['data' => ['revoked' => true]]);
    }

    public function sessions(Request $request, IdentityBusinessObject $identity)
    {
        return response()->json(['data' => $identity->sessions((string) $request->user()->id)]);
    }

    public function revokeSession(Request $request, string $sessionId, IdentityBusinessObject $identity, AuditLogger $audit)
    {
        $affected = $identity->revokeSession($sessionId, (string) $request->user()->id, $audit);

        return response()->json(['data' => ['revoked' => $affected]]);
    }

    public function revokeOtherSessions(Request $request, IdentityBusinessObject $identity, AuditLogger $audit)
    {
        $count = $identity->revokeOtherSessions(
            (string) $request->user()->id,
            $request->attributes->get('auth_session'),
            $audit
        );

        return response()->json(['data' => [
            'revoked_count' => $count,
            'current_session_preserved' => true,
        ]]);
    }

    public function me(Request $request)
    {
        $user = $request->user();

        return response()->json(['data' => [
            'id' => $user->id,
            'email' => $user->emailAddress(),
            'display_name' => $user->display_name,
        ]]);
    }

    public function workspaces(Request $request, IdentityBusinessObject $identity)
    {
        return response()->json(['data' => $identity->workspaces((string) $request->user()->id)]);
    }

    public function sendVerification(Request $request, AccountRecoveryService $recovery)
    {
        $recovery->sendVerification($request->user());

        return response()->json(['data' => [
            'message' => 'If verification is available, an email will be sent.',
        ]], 202);
    }

    public function verifyEmail(Request $request, AccountRecoveryService $recovery)
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64']]);

        if (! $recovery->verifyEmail($data['token'])) {
            throw ValidationException::withMessages([
                'token' => ['This verification link is invalid or has expired.'],
            ]);
        }

        return response()->json(['data' => ['verified' => true]]);
    }

    public function forgotPassword(Request $request, AccountRecoveryService $recovery)
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        $recovery->requestPasswordReset($data['email']);

        return response()->json(['data' => [
            'message' => 'If an account matches those details, password reset instructions will be sent.',
        ]], 202);
    }

    public function resetPassword(Request $request, AccountRecoveryService $recovery)
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:12', 'max:200'],
        ]);

        if (! $recovery->resetPassword($data['token'], $data['password'])) {
            throw ValidationException::withMessages([
                'token' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        return response()->json(['data' => ['password_reset' => true]]);
    }
}
