<?php

namespace Tests\Feature;

use App\Http\Middleware\RequireFeatureEntitlement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class RequireFeatureEntitlementTest extends TestCase
{
    use RefreshDatabase;

    public function test_locked_feature_is_denied_by_server_middleware(): void
    {
        $request = Request::create('/api/v1/protected-feature', 'GET');
        $request->attributes->set('workspace_id', 'workspace-with-no-entitlements');

        $response = app(RequireFeatureEntitlement::class)->handle(
            $request,
            fn () => response()->json(['data' => ['secret' => 'should-not-be-visible']]),
            'profit_leakage_detector',
        );

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('FEATURE_LOCKED', $response->getData(true)['error']['code']);
    }
}
