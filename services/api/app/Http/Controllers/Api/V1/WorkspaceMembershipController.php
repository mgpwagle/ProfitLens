<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\WorkspaceMembershipBusinessObject;
use App\Services\AuditLogger;
use App\Mail\AccountSecurityMail;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;
use Illuminate\Validation\Rule;
use App\BusinessObjects\Features\WorkspaceMembershipWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class WorkspaceMembershipController extends Controller
{
    public function __construct(private readonly WorkspaceMembershipWorkflowBusinessObject $businessObject) {}

    public function members(Request $request,WorkspaceMembershipBusinessObject $bo)
    {
        return $this->businessObject->members($request, $bo);
    }

    public function invite(Request $request,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo)
    {
        return $this->businessObject->invite($request, $audit, $bo);
    }

    public function acceptInvitation(Request $request,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo)
    {
        return $this->businessObject->acceptInvitation($request, $audit, $bo);
    }

    public function changeRole(Request $request,string $userId,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo)
    {
        return $this->businessObject->changeRole($request, $userId, $audit, $bo);
    }

    public function revokeMember(Request $request,string $userId,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo)
    {
        return $this->businessObject->revokeMember($request, $userId, $audit, $bo);
    }

    public function revokeInvitation(Request $request,string $invitationId,AuditLogger $audit,WorkspaceMembershipBusinessObject $bo)
    {
        return $this->businessObject->revokeInvitation($request, $invitationId, $audit, $bo);
    }
}
