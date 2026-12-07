<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkspaceCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_owner_can_create_workspace_and_use_it(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'workspace-owner@example.com',
            'display_name' => 'Workspace Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'workspace-owner@example.com',
            'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');

        $response = $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'My Retail Business',
            'base_currency' => 'INR',
        ])->assertCreated()->assertJsonPath('data.role', 'OWNER');

        $workspaceId = $response->json('data.workspace_id');
        $this->assertDatabaseHas('workspace_memberships', [
            'workspace_id' => $workspaceId,
            'role_key' => 'OWNER',
            'status' => 'ACTIVE',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'workspace_id' => $workspaceId,
            'event_type' => 'WORKSPACE_CREATED',
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/context')
            ->assertOk()->assertJsonPath('data.workspace_id', $workspaceId);
    }

    public function test_workspace_creation_rejects_invalid_currency(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'currency-owner@example.com',
            'display_name' => 'Currency Owner',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();

        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'currency-owner@example.com',
            'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');

        $this->withToken($token)->postJson('/api/v1/workspaces', [
            'name' => 'Invalid Currency', 'base_currency' => 'INR1',
        ])->assertUnprocessable();

        $this->assertSame(0, DB::table('workspaces')->count());
    }
}
