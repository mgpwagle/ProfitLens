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
    public function test_every_registered_api_controller_action_exists_and_feature_routes_are_entitlement_gated(): void
    {
        $featureByController = [
            'App\\Http\\Controllers\\Api\\V1\\ProductProfitabilityController' => 'product_profitability_analysis',
            'App\\Http\\Controllers\\Api\\V1\\ProfitLeakageController' => 'profit_leakage_detector',
            'App\\Http\\Controllers\\Api\\V1\\SupplierPriceIntelligenceController' => 'supplier_price_intelligence',
            'App\\Http\\Controllers\\Api\\V1\\ComplaintAnalysisController' => 'customer_complaint_analysis',
            'App\\Http\\Controllers\\Api\\V1\\ExpenseLeakDetectorController' => 'expense_leak_detector',
            'App\\Http\\Controllers\\Api\\V1\\DecisionAssistantController' => 'ai_business_decision_assistant',
            'App\\Http\\Controllers\\Api\\V1\\SmartPurchasingController' => 'smart_purchasing_assistant',
        ];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            $action = $route->getAction();
            if (! isset($action['controller'])) {
                continue;
            }

            [$controller, $method] = explode('@', $action['controller'], 2);
            $this->assertTrue(class_exists($controller), 'API route '.$route->uri().' references missing controller '.$controller.'.');
            $this->assertTrue(method_exists($controller, $method), 'API route '.$route->uri().' references missing action '.$controller.'@'.$method.'.');

            $requiredFeature = $featureByController[$controller] ?? null;
            if ($controller === 'App\\Http\\Controllers\\Api\\V1\\SupplierPriceController' && $method === 'history') {
                $requiredFeature = 'supplier_price_intelligence';
            }
            if ($requiredFeature !== null) {
                $hasEntitlement = collect($route->gatherMiddleware())->contains(
                    static fn ($entry) => is_string($entry) && $entry === 'feature:'.$requiredFeature,
                );
                $this->assertTrue(
                    $hasEntitlement,
                    'Feature endpoint '.$route->uri().' must enforce feature:'.$requiredFeature.'.',
                );
            }
        }
    }

    public function test_generated_api_route_matrix_requires_authentication_or_an_explicit_public_exception(): void
    {
        $publicRoutes = [
            'GET api/v1/health/live',
            'HEAD api/v1/health/live',
            'GET api/v1/health/ready',
            'HEAD api/v1/health/ready',
            'POST api/v1/auth/register',
            'POST api/v1/auth/login',
            'POST api/v1/auth/password/forgot',
            'POST api/v1/auth/password/reset',
            'POST api/v1/auth/email/verify',
        ];

        $matrix = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                $key = $method.' '.$route->uri();
                $middleware = $route->gatherMiddleware();
                $isPublic = in_array($key, $publicRoutes, true);

                if (! $isPublic) {
                    $this->assertContains(
                        AuthenticateApiToken::class,
                        $middleware,
                        'API route '.$key.' must be authenticated or explicitly added to the reviewed public allow-list.',
                    );
                }

                $permission = collect($middleware)->first(
                    static fn ($entry) => is_string($entry) && str_starts_with($entry, 'workspace.permission:'),
                );
                $branchScope = collect($middleware)->first(
                    static fn ($entry) => is_string($entry) && str_starts_with($entry, 'business.branch.scope'),
                );
                $matrix[$key] = [
                    'public_exception' => $isPublic,
                    'workspace_permission' => $permission,
                    'branch_scope' => $branchScope,
                ];
            }
        }

        $this->assertNotEmpty($matrix);
        $this->assertArrayHasKey('GET api/v1/workspace/files/{fileId}', $matrix);
        $this->assertArrayHasKey('POST api/v1/workspace/files', $matrix);

        // No export or asynchronous execution endpoints are currently registered.
        $exposedExportOrJobRoutes = array_filter(
            array_keys($matrix),
            static fn ($key) => preg_match('/(export|queue|job|report)/i', $key) === 1,
        );
        $this->assertSame([], array_values($exposedExportOrJobRoutes));
    }

}
