<?php

namespace App\Http\Workflows\Api\V1;

use App\BusinessObjects\PlatformBusinessObject;
use App\Domain\Exceptions\PlatformBusinessRuleViolation;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class BranchWorkflowHandler
{
    public function index(Request $request, PlatformBusinessObject $bo)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $businessId = $request->filled('business_id')
            ? $request->string('business_id')->toString()
            : null;

        return response()->json(['data' => $bo->listBranches(
            $workspaceId,
            (string) $request->user()->id,
            $businessId
        )]);
    }

    public function store(Request $request, PlatformBusinessObject $bo, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $data = $request->validate([
            'business_id' => ['required', 'uuid'],
            'branch_code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/'],
            'name' => ['required', 'string', 'min:2', 'max:160'],
        ]);
        $role = strtoupper((string) $membership->role_key);
        if (! in_array($role, ['OWNER', 'ADMIN'], true)
            && ! $access->allows($workspaceId, (string) $request->user()->id, $role, $data['business_id'])) {
            abort(404, 'Business not found.');
        }

        try {
            $result = $bo->createBranch($workspaceId, (string) $request->user()->id, $data, $audit);
        } catch (PlatformBusinessRuleViolation $exception) {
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
}
