<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkspaceScopeController extends Controller
{
    public function grantBusinessAccess(Request $request, string $userId, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $data = $request->validate([
            'business_id' => ['required', 'uuid', Rule::exists('businesses', 'id')->where('workspace_id', $workspaceId)],
        ]);
        $this->assertActiveMember($workspaceId, $userId);

        DB::transaction(function () use ($workspaceId, $userId, $data, $request, $audit): void {
            DB::table('workspace_business_access')->insertOrIgnore([
                'workspace_id' => $workspaceId,
                'user_id' => $userId,
                'business_id' => $data['business_id'],
                'created_at' => now(),
            ]);
            $audit->record('WORKSPACE_BUSINESS_ACCESS_GRANTED', $workspaceId, $request->user()->id, [
                'member_user_id' => $userId,
                'business_id' => $data['business_id'],
            ]);
        });

        return response()->json(['data' => ['user_id' => $userId, 'business_id' => $data['business_id'], 'granted' => true]], 201);
    }

    public function revokeBusinessAccess(Request $request, string $userId, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $data = $request->validate([
            'business_id' => ['required', 'uuid', Rule::exists('businesses', 'id')->where('workspace_id', $workspaceId)],
        ]);
        $this->assertActiveMember($workspaceId, $userId);

        DB::transaction(function () use ($workspaceId, $userId, $data, $request, $audit): void {
            DB::table('workspace_branch_access')->where('workspace_id', $workspaceId)
                ->where('user_id', $userId)->where('business_id', $data['business_id'])->delete();
            DB::table('workspace_business_access')->where('workspace_id', $workspaceId)
                ->where('user_id', $userId)->where('business_id', $data['business_id'])->delete();
            $audit->record('WORKSPACE_BUSINESS_ACCESS_REVOKED', $workspaceId, $request->user()->id, [
                'member_user_id' => $userId,
                'business_id' => $data['business_id'],
            ]);
        });

        return response()->noContent();
    }

    public function grantBranchAccess(Request $request, string $userId, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $data = $request->validate([
            'business_id' => ['required', 'uuid', Rule::exists('businesses', 'id')->where('workspace_id', $workspaceId)],
            'branch_id' => ['required', 'uuid', Rule::exists('branches', 'id')
                ->where('workspace_id', $workspaceId)->where('business_id', $request->input('business_id'))],
        ]);
        $this->assertActiveMember($workspaceId, $userId);

        DB::transaction(function () use ($workspaceId, $userId, $data, $request, $audit): void {
            DB::table('workspace_business_access')->insertOrIgnore([
                'workspace_id' => $workspaceId,
                'user_id' => $userId,
                'business_id' => $data['business_id'],
                'created_at' => now(),
            ]);
            DB::table('workspace_branch_access')->insertOrIgnore([
                'workspace_id' => $workspaceId,
                'user_id' => $userId,
                'business_id' => $data['business_id'],
                'branch_id' => $data['branch_id'],
                'created_at' => now(),
            ]);
            $audit->record('WORKSPACE_BRANCH_ACCESS_GRANTED', $workspaceId, $request->user()->id, [
                'member_user_id' => $userId,
                'business_id' => $data['business_id'],
                'branch_id' => $data['branch_id'],
            ]);
        });

        return response()->json(['data' => [
            'user_id' => $userId,
            'business_id' => $data['business_id'],
            'branch_id' => $data['branch_id'],
            'granted' => true,
        ]], 201);
    }

    public function revokeBranchAccess(Request $request, string $userId, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $data = $request->validate([
            'business_id' => ['required', 'uuid', Rule::exists('businesses', 'id')->where('workspace_id', $workspaceId)],
            'branch_id' => ['required', 'uuid', Rule::exists('branches', 'id')
                ->where('workspace_id', $workspaceId)->where('business_id', $request->input('business_id'))],
        ]);
        $this->assertActiveMember($workspaceId, $userId);

        DB::transaction(function () use ($workspaceId, $userId, $data, $request, $audit): void {
            DB::table('workspace_branch_access')->where('workspace_id', $workspaceId)
                ->where('user_id', $userId)->where('business_id', $data['business_id'])
                ->where('branch_id', $data['branch_id'])->delete();
            $audit->record('WORKSPACE_BRANCH_ACCESS_REVOKED', $workspaceId, $request->user()->id, [
                'member_user_id' => $userId,
                'business_id' => $data['business_id'],
                'branch_id' => $data['branch_id'],
            ]);
        });

        return response()->noContent();
    }

    private function assertActiveMember(string $workspaceId, string $userId): void
    {
        abort_unless(
            DB::table('workspace_memberships')->where('workspace_id', $workspaceId)
                ->where('user_id', $userId)->where('status', 'ACTIVE')->whereNull('revoked_at')->exists(),
            404,
        );
    }
}
