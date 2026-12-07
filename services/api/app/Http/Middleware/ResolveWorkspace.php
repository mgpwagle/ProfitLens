<?php

namespace App\Http\Middleware;

use App\Models\WorkspaceMembership;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ResolveWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $workspaceId = $request->header('X-Workspace-ID');
        if (! is_string($workspaceId) || $workspaceId === '') {
            return response()->json(['error' => ['code' => 'WORKSPACE_REQUIRED', 'message' => 'Select a workspace.']], 400);
        }

        $workspaceIsActive = DB::table('workspaces')->where('id', $workspaceId)->where('status', 'ACTIVE')->exists();
        if (! $workspaceIsActive) {
            return response()->json(['error' => ['code' => 'WORKSPACE_FORBIDDEN', 'message' => 'Workspace access denied.']], 403);
        }

        $membership = WorkspaceMembership::query()
            ->where('workspace_id', $workspaceId)
            ->where('user_id', $request->user()->id)
            ->where('status', 'ACTIVE')
            ->whereNull('revoked_at')
            ->first();

        if (! $membership) {
            return response()->json(['error' => ['code' => 'WORKSPACE_FORBIDDEN', 'message' => 'Workspace access denied.']], 403);
        }

        $request->attributes->set('workspace_id', $workspaceId);
        $request->attributes->set('workspace_membership', $membership);

        return $next($request);
    }
}
