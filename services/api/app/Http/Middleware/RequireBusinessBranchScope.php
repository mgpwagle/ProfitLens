<?php

namespace App\Http\Middleware;

use App\Services\WorkspaceBusinessAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireBusinessBranchScope
{
    public function __construct(private readonly WorkspaceBusinessAccess $access)
    {
    }

    public function handle(Request $request, Closure $next, string $businessParameter = 'businessId', string $branchParameter = 'branchId'): Response
    {
        $membership = $request->attributes->get('workspace_membership');
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $businessId = (string) ($request->route($businessParameter) ?? $request->input('business_id') ?? '');
        $branchId = (string) ($request->route($branchParameter) ?? $request->input('branch_id') ?? '');

        if ($businessId === '' || $branchId === '' || ! $this->access->allowsBranch(
            $workspaceId,
            (string) $request->user()->id,
            (string) $membership->role_key,
            $businessId,
            $branchId,
        )) {
            return response()->json([
                'error' => ['code' => 'RESOURCE_NOT_FOUND', 'message' => 'The requested resource was not found.'],
            ], 404);
        }

        return $next($request);
    }
}
