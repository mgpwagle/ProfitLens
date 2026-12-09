<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\ResolveWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class WorkspaceRoutePolicyCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_workspace_route_has_an_explicit_permission_or_business_branch_scope(): void
    {
        $workspaceRoutes = array_filter(
            Route::getRoutes()->getRoutes(),
            static fn ($route): bool => str_starts_with($route->uri(), 'api/v1/workspace/'),
        );

        $this->assertNotEmpty($workspaceRoutes);
        foreach ($workspaceRoutes as $route) {
            $middleware = $route->gatherMiddleware();
            $this->assertContains(AuthenticateApiToken::class, $middleware, 'Workspace route '.$route->uri().' must require an authenticated session.');
            $this->assertContains(ResolveWorkspace::class, $middleware, 'Workspace route '.$route->uri().' must resolve and authorize the selected workspace.');

            $hasExplicitPolicy = array_filter($middleware, static function ($entry): bool {
                return is_string($entry)
                    && (str_starts_with($entry, 'workspace.permission:') || str_starts_with($entry, 'business.branch.scope'));
            });

            $this->assertNotEmpty(
                $hasExplicitPolicy,
                'Workspace route '.$route->uri().' must declare an explicit authorization middleware.',
            );

            if (str_contains($route->uri(), '{branchId}') || str_contains($route->uri(), '/branches/')) {
                $hasBranchScope = array_filter($middleware, static fn ($entry): bool => is_string($entry) && str_starts_with($entry, 'business.branch.scope'));
                $this->assertNotEmpty($hasBranchScope, 'Branch route '.$route->uri().' must enforce explicit branch allow-list scope.');
            }
        }
    }
}
