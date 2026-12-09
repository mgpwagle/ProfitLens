<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BusinessOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_owner_can_create_and_list_a_business_profile(): void
    {
        [$token, $workspaceId] = $this->createWorkspace('business-owner@example.com');

        $response = $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->postJson('/api/v1/workspace/businesses', [
                'business_code' => 'STORE-001',
                'legal_name' => 'Wagle Retail Store',
                'timezone_name' => 'Asia/Kolkata',
            ])->assertCreated()
            ->assertJsonPath('data.business_code', 'STORE-001')
            ->assertJsonPath('data.legal_name', 'Wagle Retail Store')
            ->assertJsonPath('data.status', 'ACTIVE');

        $businessId = $response->json('data.id');
        $this->assertDatabaseHas('businesses', [
            'id' => $businessId,
            'workspace_id' => $workspaceId,
            'business_code' => 'STORE-001',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'workspace_id' => $workspaceId,
            'event_type' => 'BUSINESS_CREATED',
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/businesses')
            ->assertOk()
            ->assertJsonPath('data.0.id', $businessId);
    }

    public function test_business_code_is_unique_within_workspace_and_invalid_timezone_is_rejected(): void
    {
        [$token, $workspaceId] = $this->createWorkspace('business-duplicate@example.com');
        $headers = ['X-Workspace-ID' => $workspaceId];

        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN',
            'legal_name' => 'Main Store',
            'timezone_name' => 'Asia/Kolkata',
        ])->assertCreated();

        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'MAIN',
            'legal_name' => 'Duplicate Store',
            'timezone_name' => 'Asia/Kolkata',
        ])->assertUnprocessable();

        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/businesses', [
            'business_code' => 'INVALID-TZ',
            'legal_name' => 'Invalid Timezone Store',
            'timezone_name' => 'Mars/Olympus',
        ])->assertUnprocessable();

        $this->assertSame(1, DB::table('businesses')->where('workspace_id', $workspaceId)->count());
    }

    private function createWorkspace(string $email): array
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'display_name' => 'Business Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email,
            'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspaceId = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Business Workspace',
            'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');

        return [$token, $workspaceId];
    }
}
