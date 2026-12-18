<?php

namespace App\Http\Workflows\Api\V1;

use App\BusinessObjects\BusinessPartyBusinessObject;
use App\Domain\Exceptions\BusinessPartyRuleViolation;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class BusinessPartyWorkflowHandler
{
    public function suppliers(Request $request, string $businessId, WorkspaceBusinessAccess $access, BusinessPartyBusinessObject $bo)
    {
        return $this->list($request, $businessId, $access, $bo, 'supplier');
    }

    public function customers(Request $request, string $businessId, WorkspaceBusinessAccess $access, BusinessPartyBusinessObject $bo)
    {
        return $this->list($request, $businessId, $access, $bo, 'customer');
    }

    public function storeSupplier(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPartyBusinessObject $bo)
    {
        return $this->store($request, $businessId, $access, $audit, $bo, 'supplier');
    }

    public function storeCustomer(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPartyBusinessObject $bo)
    {
        return $this->store($request, $businessId, $access, $audit, $bo, 'customer');
    }

    private function list(Request $request, string $businessId, WorkspaceBusinessAccess $access, BusinessPartyBusinessObject $bo, string $kind)
    {
        $workspaceId = $this->authorizeBusiness($request, $businessId, $access);
        try {
            $data = $bo->list($kind, $workspaceId, $businessId);
        } catch (BusinessPartyRuleViolation $exception) {
            abort(404, 'Business not found.');
        }

        return response()->json(['data' => $data]);
    }

    private function store(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPartyBusinessObject $bo, string $kind)
    {
        $workspaceId = $this->authorizeBusiness($request, $businessId, $access);
        $data = $request->validate([
            'code' => ['required', 'string', 'min:1', 'max:80', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'],
            'display_name' => ['required', 'string', 'min:1', 'max:200'],
        ]);
        $data['code'] = strtoupper(trim((string) $data['code']));
        $data['display_name'] = trim((string) $data['display_name']);

        try {
            $result = $bo->create($kind, $workspaceId, $businessId, (string) $request->user()->id, $data, $audit);
        } catch (BusinessPartyRuleViolation $exception) {
            return response()->json([
                'error' => [
                    'code' => 'VALIDATION_FAILED',
                    'message' => 'One or more fields need attention.',
                    'details' => [$exception->field => [$exception->getMessage()]],
                ],
            ], 422);
        }

        return response()->json(['data' => $result], 201);
    }

    private function authorizeBusiness(Request $request, string $businessId, WorkspaceBusinessAccess $access): string
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows(
            $workspaceId,
            (string) $request->user()->id,
            (string) $membership->role_key,
            $businessId
        ), 404, 'Business not found.');

        return $workspaceId;
    }
}
