<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DecisionAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_context_is_entitlement_gated_and_does_not_treat_parked_f9_as_trusted(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f10-context@example.com');
        $url = "/api/v1/workspace/businesses/{$business}/decision-assistant/context?from=2026-12-01&to=2026-12-13";

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($url)->assertForbidden()
            ->assertJsonPath('error.code', 'FEATURE_LOCKED');

        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'ai_business_decision_assistant', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson($url)->assertOk()
            ->assertJsonPath('data.mode', 'DETERMINISTIC_EVIDENCE_ONLY')
            ->assertJsonPath('data.provider_generation', 'DISABLED')
            ->assertJsonPath('data.sources.3.source', 'F9')
            ->assertJsonPath('data.sources.3.status', 'UNVERIFIED')
            ->assertJsonPath('data.sources.3.evidence', [])
            ->assertJsonPath('data.recommendations', []);
    }

    public function test_context_rejects_invalid_and_overlong_periods(): void
    {
        [$token, $workspace, $business] = $this->ownerAndBusiness('f10-period@example.com');
        DB::table('workspace_feature_entitlements')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspace,
            'feature_key' => 'ai_business_decision_assistant', 'enabled' => true,
            'valid_from' => null, 'valid_until' => null, 'source' => 'TEST',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/decision-assistant/context?from=2025-01-01&to=2026-12-13")
            ->assertUnprocessable();
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspace)
            ->getJson("/api/v1/workspace/businesses/{$business}/decision-assistant/context?from=2026-12-13&to=2026-12-01")
            ->assertUnprocessable();
    }

    /** @return array{string, string, string} */
    private function ownerAndBusiness(string $email): array
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'F10 Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspace = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'F10 Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $business = (string) Str::uuid();
        DB::table('businesses')->insert([
            'id' => $business, 'workspace_id' => $workspace, 'business_code' => 'MAIN',
            'legal_name' => 'F10 Business', 'timezone_name' => 'Asia/Kolkata',
            'status' => 'ACTIVE', 'created_at' => now(),
        ]);
        return [$token, $workspace, $business];
    }
}
