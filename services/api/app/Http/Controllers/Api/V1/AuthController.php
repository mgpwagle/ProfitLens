<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\IdentityBusinessObject;
use App\Services\AuditLogger;
use App\Services\AccountRecoveryService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use App\BusinessObjects\Features\AuthWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class AuthController extends Controller
{
    public function __construct(private readonly AuthWorkflowBusinessObject $businessObject) {}

    public function register(Request $request, IdentityBusinessObject $identity, AuditLogger $audit, AccountRecoveryService $recovery)
    {
        return $this->businessObject->register($request, $identity, $audit, $recovery);
    }

    public function login(Request $request, IdentityBusinessObject $identity, AuditLogger $audit)
    {
        return $this->businessObject->login($request, $identity, $audit);
    }

    public function logout(Request $request, IdentityBusinessObject $identity, AuditLogger $audit)
    {
        return $this->businessObject->logout($request, $identity, $audit);
    }

    public function sessions(Request $request, IdentityBusinessObject $identity)
    {
        return $this->businessObject->sessions($request, $identity);
    }

    public function revokeSession(Request $request, string $sessionId, IdentityBusinessObject $identity, AuditLogger $audit)
    {
        return $this->businessObject->revokeSession($request, $sessionId, $identity, $audit);
    }

    public function revokeOtherSessions(Request $request, IdentityBusinessObject $identity, AuditLogger $audit)
    {
        return $this->businessObject->revokeOtherSessions($request, $identity, $audit);
    }

    public function me(Request $request)
    {
        return $this->businessObject->me($request);
    }

    public function workspaces(Request $request, IdentityBusinessObject $identity)
    {
        return $this->businessObject->workspaces($request, $identity);
    }

    public function sendVerification(Request $request, AccountRecoveryService $recovery)
    {
        return $this->businessObject->sendVerification($request, $recovery);
    }

    public function verifyEmail(Request $request, AccountRecoveryService $recovery)
    {
        return $this->businessObject->verifyEmail($request, $recovery);
    }

    public function forgotPassword(Request $request, AccountRecoveryService $recovery)
    {
        return $this->businessObject->forgotPassword($request, $recovery);
    }

    public function resetPassword(Request $request, AccountRecoveryService $recovery)
    {
        return $this->businessObject->resetPassword($request, $recovery);
    }
}
