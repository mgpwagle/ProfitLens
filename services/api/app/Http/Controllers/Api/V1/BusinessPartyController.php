<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessPartyController extends Controller
{
    public function suppliers(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $this->assertBusinessAccess($request, $workspaceId, $businessId, $access);

        return response()->json(['data' => DB::table('suppliers')
            ->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)
            ->where('status', 'ACTIVE')
            ->orderBy('display_name')
            ->limit(500)
            ->get(['id', 'display_name', 'status', DB::raw('supplier_code as code')])]);
    }

    public function storeSupplier(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        return $this->storeParty($request, $businessId, $access, $audit, 'suppliers', 'supplier_code', 'SUPPLIER_CREATED');
    }

    public function customers(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $this->assertBusinessAccess($request, $workspaceId, $businessId, $access);

        return response()->json(['data' => DB::table('customers')
            ->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)
            ->where('status', 'ACTIVE')
            ->orderBy('display_name')
            ->limit(500)
            ->get(['id', 'display_name', 'status', DB::raw('customer_code as code')])]);
    }

    public function storeCustomer(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        return $this->storeParty($request, $businessId, $access, $audit, 'customers', 'customer_code', 'CUSTOMER_CREATED');
    }

    private function storeParty(
        Request $request,
        string $businessId,
        WorkspaceBusinessAccess $access,
        AuditLogger $audit,
        string $table,
        string $codeColumn,
        string $eventType
    ) {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $this->assertBusinessAccess($request, $workspaceId, $businessId, $access);
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
            'display_name' => trim((string) $request->input('display_name')),
        ]);
        $data = $request->validate([
            'code' => ['required', 'string', 'min:1', 'max:80', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/'],
            'display_name' => ['required', 'string', 'min:1', 'max:200'],
        ]);

        $partyId = (string) Str::uuid();
        DB::transaction(function () use ($workspaceId, $businessId, $partyId, $data, $request, $audit, $table, $codeColumn, $eventType): void {
            $workspace = DB::table('workspaces')->where('id', $workspaceId)
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($workspace !== null, 403, 'Workspace access denied.');
            $business = DB::table('businesses')->where('workspace_id', $workspaceId)
                ->where('id', $businessId)->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($business !== null, 404);

            if (DB::table($table)->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where($codeColumn, $data['code'])->exists()) {
                throw ValidationException::withMessages(['code' => 'This code is already in use in this business.']);
            }

            DB::table($table)->insert([
                'id' => $partyId,
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                $codeColumn => $data['code'],
                'display_name' => $data['display_name'],
                'status' => 'ACTIVE',
                'created_by_user_id' => $request->user()->id,
                'created_at' => now(),
            ]);
            $audit->record($eventType, $workspaceId, $request->user()->id, [
                'party_id' => $partyId,
                'business_id' => $businessId,
                'party_code' => $data['code'],
            ]);
        });

        return response()->json(['data' => [
            'id' => $partyId,
            'code' => $data['code'],
            'display_name' => $data['display_name'],
            'status' => 'ACTIVE',
        ]], 201);
    }

    private function assertBusinessAccess(
        Request $request,
        string $workspaceId,
        string $businessId,
        WorkspaceBusinessAccess $access
    ): void {
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(
            $access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId),
            404
        );
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
    }
}
