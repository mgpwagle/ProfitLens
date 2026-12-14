<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BranchController extends Controller
{
    public function index(Request $request)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $query = DB::table('branches')->where('workspace_id', $workspaceId)->where('status', 'ACTIVE');

        if (! in_array(strtoupper((string) $membership->role_key), ['OWNER', 'ADMIN'], true)) {
            $query->whereExists(function ($subquery) use ($workspaceId, $request): void {
                $subquery->selectRaw('1')->from('workspace_branch_access')
                    ->whereColumn('workspace_branch_access.branch_id', 'branches.id')
                    ->where('workspace_branch_access.workspace_id', $workspaceId)
                    ->where('workspace_branch_access.user_id', $request->user()->id);
            });
        }

        if ($request->filled('business_id')) {
            $query->where('business_id', $request->string('business_id')->toString());
        }

        return response()->json(['data' => $query->orderBy('name')
            ->get(['id', 'business_id', 'branch_code', 'name', 'status'])]);
    }

    public function store(Request $request, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $data = $request->validate([
            'business_id' => ['required', 'uuid', Rule::exists('businesses', 'id')->where('workspace_id', $workspaceId)],
            'branch_code' => ['required', 'string', 'min:2', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]*$/'],
            'name' => ['required', 'string', 'min:2', 'max:160'],
        ]);

        $role = strtoupper((string) $membership->role_key);
        if (! in_array($role, ['OWNER', 'ADMIN'], true)
            && ! $access->allows($workspaceId, (string) $request->user()->id, $role, $data['business_id'])) {
            abort(404, 'Business not found.');
        }

        $branchId = (string) Str::uuid();
        $code = strtoupper(trim($data['branch_code']));
        DB::transaction(function () use ($workspaceId, $branchId, $code, $data, $request, $audit): void {
            $business = DB::table('businesses')->where('workspace_id', $workspaceId)
                ->where('id', $data['business_id'])->lockForUpdate()->first();
            abort_unless($business !== null, 404, 'Business not found.');

            if (DB::table('branches')->where('business_id', $data['business_id'])
                ->where('branch_code', $code)->exists()) {
                throw ValidationException::withMessages(['branch_code' => 'This branch code is already in use for this business.']);
            }

            DB::table('branches')->insert([
                'id' => $branchId, 'workspace_id' => $workspaceId, 'business_id' => $data['business_id'],
                'branch_code' => $code, 'name' => trim($data['name']), 'status' => 'ACTIVE', 'created_at' => now(),
            ]);

            DB::table('workspace_business_access')->insertOrIgnore([
                'workspace_id' => $workspaceId, 'user_id' => $request->user()->id,
                'business_id' => $data['business_id'], 'created_at' => now(),
            ]);
            DB::table('workspace_branch_access')->insertOrIgnore([
                'workspace_id' => $workspaceId, 'user_id' => $request->user()->id,
                'business_id' => $data['business_id'], 'branch_id' => $branchId, 'created_at' => now(),
            ]);

            $audit->record('BRANCH_CREATED', $workspaceId, $request->user()->id, [
                'business_id' => $data['business_id'], 'branch_id' => $branchId, 'branch_code' => $code,
            ]);
        });

        return response()->json(['data' => [
            'id' => $branchId, 'business_id' => $data['business_id'], 'branch_code' => $code,
            'name' => trim($data['name']), 'status' => 'ACTIVE',
        ]], 201);
    }
}
