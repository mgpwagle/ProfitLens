<?php

namespace App\Http\Middleware;

use App\Repositories\WorkspaceAccessRepository;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $workspaceId = $request->header('X-Workspace-ID');
        if (! is_string($workspaceId) || $workspaceId === '') {
            return response()->json(['error' => ['code' => 'WORKSPACE_REQUIRED', 'message' => 'Select a workspace.']], 400);
        }

        $repository = app(WorkspaceAccessRepository::class);
        if (! $repository->workspaceIsActive($workspaceId)) {
            return response()->json(['error' => ['code' => 'WORKSPACE_FORBIDDEN', 'message' => 'Workspace access denied.']], 403);
        }

        $membership = $repository->activeMembership($workspaceId, (string) $request->user()->id);
        if (! $membership) {
            return response()->json(['error' => ['code' => 'WORKSPACE_FORBIDDEN', 'message' => 'Workspace access denied.']], 403);
        }

        $request->attributes->set('workspace_id', $workspaceId);
        $request->attributes->set('workspace_membership', $membership);

        return $next($request);
    }
}
