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

    public function test_business_queries_are_scoped_to_the_selected_workspace(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'email' => 'tenant-a@example.com', 'display_name' => 'Tenant A',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $tokenA = $this->postJson('/api/v1/auth/login', [
            'email' => 'tenant-a@example.com', 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspaceA = $this->withToken($tokenA)->postJson('/api/v1/workspaces', [
            'name' => 'Tenant A Workspace', 'base_currency' => 'INR',
        ])->assertCreated()->json('data.workspace_id');

        $this->postJson('/api/v1/auth/register', [
            'email' => 'tenant-b@example.com', 'display_name' => 'Tenant B',
            'password' => 'a-very-long-secret-password',
        ])->assertCreated();
        $tokenB = $this->postJson('/api/v1/auth/login', [
            'email' => 'tenant-b@example.com', 'password' => 'a-very-long-secret-password',
        ])->assertOk()->json('data.token');
        $workspaceB = $this->withToken($tokenB)->postJson('/api/v1/workspaces', [
            'name' => 'Tenant B Workspace', 'base_currency' => 'USD',
        ])->assertCreated()->json('data.workspace_id');

        $businessA = (string) Str::uuid();
        $businessB = (string) Str::uuid();
        DB::table('businesses')->insert([
            ['id' => $businessA, 'workspace_id' => $workspaceA, 'business_code' => 'A-01',
                'legal_name' => 'Tenant A Store', 'timezone_name' => 'Asia/Kolkata',
                'status' => 'ACTIVE', 'created_at' => now()],
            ['id' => $businessB, 'workspace_id' => $workspaceB, 'business_code' => 'B-01',
                'legal_name' => 'Tenant B Store', 'timezone_name' => 'America/New_York',
                'status' => 'ACTIVE', 'created_at' => now()],
        ]);

        $this->withToken($tokenA)->withHeader('X-Workspace-ID', $workspaceA)
            ->getJson('/api/v1/workspace/businesses')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $businessA);

        $this->withToken($tokenA)->withHeader('X-Workspace-ID', $workspaceB)
            ->getJson('/api/v1/workspace/businesses')->assertForbidden();

        // A valid workspace-A session must not gain access by substituting a
        // business ID owned by workspace B in the resource URL.
        $crossBusinessResponse = $this->withToken($tokenA)->withHeader('X-Workspace-ID', $workspaceA)
            ->getJson('/api/v1/workspace/businesses/'.$businessB.'/products');
        $this->assertContains($crossBusinessResponse->status(), [403, 404],
            'A cross-workspace business identifier must never return protected resource data.');

        $this->withToken($tokenB)->withHeader('X-Workspace-ID', $workspaceB)
            ->getJson('/api/v1/workspace/businesses')
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $businessB);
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
        $membershipId = (string) Str::uuid();
        DB::table('workspace_memberships')->insert([
            'id' => $membershipId, 'workspace_id' => $workspaceId, 'user_id' => $userId,
            'role_key' => 'OWNER', 'status' => 'ACTIVE', 'created_at' => now(),
        ]);

        // Membership revocation must take effect immediately for an already
        // authenticated session, not only for memberships revoked at login.
        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/context')->assertOk()
            ->assertJsonPath('data.workspace_id', $workspaceId);

        DB::table('workspace_memberships')->where('id', $membershipId)->update([
            'status' => 'REVOKED', 'revoked_at' => now(),
        ]);

        $this->withToken($token)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/context')->assertForbidden();
    }
}
