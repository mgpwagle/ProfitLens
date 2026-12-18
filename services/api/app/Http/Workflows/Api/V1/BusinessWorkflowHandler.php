<?php

namespace App\Http\Workflows\Api\V1;

use App\BusinessObjects\PlatformBusinessObject;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

final class BusinessWorkflowHandler
{
    public function store(Request $request, PlatformBusinessObject $bo, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $data = $request->validate([
            'business_code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/'],
            'legal_name' => ['required', 'string', 'min:2', 'max:200'],
            'timezone_name' => ['required', 'string', 'timezone'],
        ]);
        $data['business_code'] = strtoupper(trim((string) $data['business_code']));

        return response()->json(['data' => $bo->createBusiness(
            $workspaceId,
            (string) $request->user()->id,
            $data,
            $audit
        )], 201);
    }

    public function index(Request $request, PlatformBusinessObject $bo)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $restricted = ! in_array(strtoupper((string) $membership->role_key), ['OWNER', 'ADMIN'], true);

        return response()->json(['data' => $bo->listBusinesses(
            $workspaceId,
            $restricted,
            (string) $request->user()->id
        )]);
    }
}
