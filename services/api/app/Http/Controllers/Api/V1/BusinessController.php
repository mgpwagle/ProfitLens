<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BusinessController extends Controller
{

    public function store(Request $request, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $request->merge(['business_code' => strtoupper(trim((string) $request->input('business_code')))]);
        $data = $request->validate([
            'business_code' => [
                'required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/',
                Rule::unique('businesses', 'business_code')->where('workspace_id', $workspaceId),
            ],
            'legal_name' => ['required', 'string', 'min:2', 'max:200'],
            'timezone_name' => ['required', 'string', 'timezone'],
        ]);

        $businessId = (string) Str::uuid();
        $businessCode = strtoupper(trim($data['business_code']));
        $legalName = trim($data['legal_name']);
        DB::transaction(function () use ($workspaceId, $businessId, $businessCode, $legalName, $data, $request, $audit): void {
            $workspace = DB::table('workspaces')->where('id', $workspaceId)
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($workspace !== null, 403, 'Workspace access denied.');

            if (DB::table('businesses')->where('workspace_id', $workspaceId)->where('business_code', $businessCode)->exists()) {
                throw ValidationException::withMessages(['business_code' => 'This business code is already in use in this workspace.']);
            }

            DB::table('businesses')->insert([
                'id' => $businessId,
                'workspace_id' => $workspaceId,
                'business_code' => $businessCode,
                'legal_name' => $legalName,
                'timezone_name' => $data['timezone_name'],
                'status' => 'ACTIVE',
                'created_at' => now(),
            ]);
            $audit->record('BUSINESS_CREATED', $workspaceId, $request->user()->id, [
                'business_id' => $businessId,
                'business_code' => $businessCode,
            ]);
        });

        return response()->json(['data' => [
            'id' => $businessId,
            'business_code' => $businessCode,
            'legal_name' => $legalName,
            'timezone_name' => $data['timezone_name'],
            'status' => 'ACTIVE',
        ]], 201);
    }

    public function index(Request $request)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $query = DB::table('businesses')->where('workspace_id', $workspaceId);

        if (! in_array(strtoupper((string) $membership->role_key), ['OWNER', 'ADMIN'], true)) {
            $query->whereExists(function ($subquery) use ($workspaceId, $request): void {
                $subquery->selectRaw('1')->from('workspace_business_access')
                    ->whereColumn('workspace_business_access.business_id', 'businesses.id')
                    ->where('workspace_business_access.workspace_id', $workspaceId)
                    ->where('workspace_business_access.user_id', $request->user()->id);
            });
        }

        $businesses = $query->orderBy('legal_name')
            ->get(['id', 'business_code', 'legal_name', 'timezone_name', 'status']);

        return response()->json(['data' => $businesses]);
    }
}
