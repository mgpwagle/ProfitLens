<?php

namespace Tests\\Feature;

use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Support\\Str;
use Tests\\TestCase;

class ProductProfitabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_profitability_endpoint_requires_entitlement_and_returns_not_enough_data_state(): void
    {
        $email = 'profitability-owner@example.com';
        $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'Profitability Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Profitability Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $business = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $business, 'workspace_id' => $workspace, 'business_code' => 'MAIN',
            'legal_name' => 'Profitability Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        $url = "/api/v1/workspace/businesses/{$business}/product-profitability?from=2026-12-01&to=2026-12-12";

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($url)->assertForbidden()->assertJsonPath('error.code', 'FEATURE_LOCKED');

        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'product_profitability_analysis', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($url)->assertOk()
            ->assertJsonPath('data.readiness', 'NOT_ENOUGH_DATA')
            ->assertJsonPath('data.products', [])
            ->assertJsonPath('data.period.from', '2026-12-01')
            ->assertJsonPath('data.period.to', '2026-12-12');
    }

    public function test_profitability_endpoint_rejects_periods_longer_than_one_year(): void
    {
        $email = 'profitability-period@example.com';
        $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'Period Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Period Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $business = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $business, 'workspace_id' => $workspace, 'business_code' => 'MAIN',
            'legal_name' => 'Period Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'product_profitability_analysis', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/product-profitability?from=2025-01-01&to=2026-12-31")
            ->assertUnprocessable();
    }
}
