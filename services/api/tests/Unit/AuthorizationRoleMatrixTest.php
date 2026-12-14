<?php

namespace Tests\Unit;

use App\Http\Middleware\RequireWorkspacePermission;
use Illuminate\Http\Request;
use Tests\TestCase;

class AuthorizationRoleMatrixTest extends TestCase
{
    public function test_support_has_no_standing_workspace_permissions(): void
    {
        $grants = config('authorization.roles.SUPPORT', []);
        $this->assertSame([], $grants);
        $this->assertSame('DENY', config('authorization.default_effect'));
    }

    public function test_generic_staff_is_read_only(): void
    {
        $grants = config('authorization.roles.STAFF', []);
        $this->assertContains('workspace.read', $grants);
        $this->assertContains('business.read', $grants);
        $this->assertContains('records.read', $grants);
        $this->assertNotContains('business.manage', $grants);
        $this->assertNotContains('records.create', $grants);
    }

    public function test_support_permission_middleware_denies_business_data_access(): void
    {
        $request = Request::create('/api/v1/workspace/businesses', 'GET');
        $request->attributes->set('workspace_membership', (object) ['role_key' => 'SUPPORT']);

        $response = app(RequireWorkspacePermission::class)->handle(
            $request,
            static fn () => response()->noContent(),
            'records.read',
        );

        $this->assertSame(403, $response->getStatusCode());
    }

    public function test_staff_permission_middleware_allows_read_but_denies_mutation(): void
    {
        $middleware = app(RequireWorkspacePermission::class);
        $request = Request::create('/api/v1/workspace/businesses', 'GET');
        $request->attributes->set('workspace_membership', (object) ['role_key' => 'STAFF']);

        $read = $middleware->handle($request, static fn () => response()->noContent(), 'business.read');
        $this->assertSame(204, $read->getStatusCode());

        $write = $middleware->handle($request, static fn () => response()->noContent(), 'records.create');
        $this->assertSame(403, $write->getStatusCode());
    }
}
