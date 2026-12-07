<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_context_requires_an_active_membership(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'member@example.com',
            'display_name' => 'Member',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'member@example.com',
            'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');

        $workspaceId = (string) Str::uuid();
        DB::table('workspaces')->insert([
            'id' => $workspaceId, 'name' => 'Member workspace', 'status' => 'ACTIVE',
            'base_currency' => 'INR', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->withToken($token)->getJson('/api/v1/workspace/context')
            ->assertBadRequest();

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/context')->assertForbidden();
        $this->withToken($token)->getJson('/api/v1/workspaces')->assertOk()->assertJsonCount(0, 'data');
        $this->withToken($token)->getJson('/api/v1/workspaces')->assertOk()->assertJsonCount(0, 'data');

        DB::table('workspace_memberships')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId,
            'user_id' => DB::table('users')->where('email_lookup_hash', hash_hmac('sha256', 'member@example.com', (string) config('identity.email_lookup_key')))->value('id'),
            'role_key' => 'OWNER', 'status' => 'ACTIVE', 'created_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/context')
            ->assertOk()->assertJsonPath('data.workspace_id', $workspaceId)
            ->assertJsonPath('data.role', 'OWNER');

        DB::table('workspaces')->where('id', $workspaceId)->update(['status' => 'SUSPENDED']);
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/context')->assertForbidden();
    }

    public function test_revoked_membership_loses_workspace_access(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'revoked@example.com', 'display_name' => 'Revoked',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'revoked@example.com', 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');

        $workspaceId = (string) Str::uuid();
        DB::table('workspaces')->insert([
            'id' => $workspaceId, 'name' => 'Revoked workspace', 'status' => 'ACTIVE',
            'base_currency' => 'INR', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $userId = DB::table('users')->where('email_lookup_hash', hash_hmac('sha256', 'revoked@example.com', (string) config('identity.email_lookup_key')))->value('id');
        DB::table('workspace_memberships')->insert([
            'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId, 'user_id' => $userId,
            'role_key' => 'OWNER', 'status' => 'REVOKED', 'created_at' => now(), 'revoked_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/context')->assertForbidden();
    }
}
