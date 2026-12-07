<?php

namespace App\Http\Middleware;

use App\Services\FeatureEntitlementService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireFeatureEntitlement
{
    public function handle(Request $request, Closure $next, string $featureKey): Response
    {
        $workspaceId = $request->attributes->get('workspace_id');

        if (! is_string($workspaceId) || ! app(FeatureEntitlementService::class)->allows($workspaceId, $featureKey)) {
            return response()->json([
                'error' => [
                    'code' => 'FEATURE_LOCKED',
                    'message' => 'This feature is not enabled for the selected workspace.',
                ],
            ], 403);
        }

        return $next($request);
    }
}
