<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireWorkspacePermission
{
    private const ROLE_GRANTS = [
        'OWNER' => ['*'],
        'ADMIN' => ['business.read', 'records.read', 'records.create', 'records.delete'],
        'MANAGER' => ['business.read', 'records.read', 'records.create'],
        'ACCOUNTANT' => ['business.read', 'records.read', 'records.create'],
        'INVENTORY_OPERATOR' => ['records.read', 'records.create'],
        'VIEWER' => ['business.read', 'records.read'],
    ];

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $membership = $request->attributes->get('workspace_membership');
        $role = strtoupper((string) ($membership?->role_key ?? ''));
        $grants = self::ROLE_GRANTS[$role] ?? [];

        if (! in_array('*', $grants, true) && ! in_array($permission, $grants, true)) {
            return response()->json([
                'error' => ['code' => 'FORBIDDEN', 'message' => 'This action is not permitted.'],
            ], 403);
        }

        return $next($request);
    }
}
