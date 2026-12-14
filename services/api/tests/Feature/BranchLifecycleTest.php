<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BranchLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_owner_can_create_and_list_branches_for_a_business(): void
    {
        [$token, $workspaceId, $businessId] = $this->createBusiness();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->postJson('/api/v1/workspace/branches', [
                'business_id' => $businessId,
                'branch_code' => 'MAIN',
                'name' => 'Main Branch',
            ])->assertCreated()
            ->assertJsonPath('data.business_id', $businessId)
            ->assertJsonPath('data.branch_code', 'MAIN');

        // A branch without an explicit assignment must remain invisible,
        // even to the workspace owner.
        DB::table('branches')->insert([
            'id' => (string) Str::uuid(),
            'workspace_id' => $workspaceId,
            'business_id' => $businessId,
            'branch_code' => 'UNASSIGNED',
            'name' => 'Unassigned Branch',
            'status' => 'ACTIVE',
            'created_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/branches?business_id='.$businessId)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Main Branch');
    }

    public function test_branch_code_is_unique_per_business_and_business_must_belong_to_workspace(): void
    {
        [$token, $workspaceId, $businessId] = $this->createBusiness();

        $headers = ['X-Workspace-ID' => $workspaceId];
        $payload = ['business_id' => $businessId, 'branch_code' => 'MAIN', 'name' => 'Main Branch'];
        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/branches', $payload)->assertCreated();
        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/branches', [
            ...$payload, 'name' => 'Duplicate Main',
        ])->assertUnprocessable();

        $this->withToken($token)->withHeaders($headers)->postJson('/api/v1/workspace/branches', [
            'business_id' => '00000000-0000-4000-8000-000000000001',
            'branch_code' => 'OTHER', 'name' => 'Other Branch',
        ])->assertUnprocessable();
    }

    private function createBusiness(): array
    {
        $email = 'branch-owner@example.com';
        $this->postJson('/api/v1/auth/register', [
            'email' => $email, 'display_name' => 'Branch Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => $email, 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspaceId = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Branch Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');
        $businessId = $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->postJson('/api/v1/workspace/businesses', [
                'business_code' => 'STORE-01', 'legal_name' => 'Branch Store',
                'timezone_name' => 'Asia/Kolkata',
            ])->assertCreated()->json('data.id');

        return [$token, $workspaceId, $businessId];
    }
}
