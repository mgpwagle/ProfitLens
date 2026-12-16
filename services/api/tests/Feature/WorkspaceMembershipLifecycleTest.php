<?php

namespace Tests\Feature;

use App\Mail\AccountSecurityMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WorkspaceMembershipLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_invitation_can_be_accepted_once_only_by_the_invited_identity(): void
    {
        [$ownerToken, $workspaceId] = $this->createUserAndWorkspace('owner-b02@example.com');
        [$memberToken, $memberId] = $this->createUser('member-b02@example.com');
        [$otherToken] = $this->createUser('other-b02@example.com');

        $invitation = $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $workspaceId)
            ->postJson('/api/v1/workspace/invitations', [
                'email' => 'member-b02@example.com', 'role_key' => 'MANAGER',
            ])->assertCreated()->json('data');

        Mail::assertQueued(AccountSecurityMail::class, fn (AccountSecurityMail $mail): bool =>
            $mail->subjectLine === 'You are invited to join a ProfitLens workspace'
        );

        $this->withToken($otherToken)->postJson('/api/v1/auth/invitations/accept', [
            'invitation_token' => $invitation['invitation_token'],
        ])->assertUnprocessable();

        $this->withToken($memberToken)->postJson('/api/v1/auth/invitations/accept', [
            'invitation_token' => $invitation['invitation_token'],
        ])->assertUnprocessable()->assertJsonPath('error.details.invitation_token.0', 'Verify your email address before accepting a workspace invitation.');

        DB::table('users')->where('id', $memberId)->update(['email_verified_at' => now()]);
        $this->withToken($memberToken)->postJson('/api/v1/auth/invitations/accept', [
            'invitation_token' => $invitation['invitation_token'],
        ])->assertOk()->assertJsonPath('data.workspace_id', $workspaceId);

        $this->assertDatabaseHas('workspace_memberships', [
            'workspace_id' => $workspaceId, 'user_id' => $memberId, 'role_key' => 'MANAGER', 'status' => 'ACTIVE',
        ]);
        $this->withToken($memberToken)->postJson('/api/v1/auth/invitations/accept', [
            'invitation_token' => $invitation['invitation_token'],
        ])->assertUnprocessable();
    }

    public function test_revoking_member_removes_workspace_access_without_revoking_other_sessions(): void
    {
        [$ownerToken, $workspaceId] = $this->createUserAndWorkspace('owner-revoke@example.com');
        [$memberToken, $memberId] = $this->createUser('member-revoke@example.com');
        $this->withToken($memberToken)->postJson('/api/v1/workspaces', ['name' => 'Member Workspace', 'base_currency' => 'INR'])->assertCreated();
        DB::table('workspace_memberships')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'workspace_id' => $workspaceId,
            'user_id' => $memberId, 'role_key' => 'MANAGER', 'status' => 'ACTIVE', 'created_at' => now(),
        ]);

        $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $workspaceId)
            ->deleteJson('/api/v1/workspace/members/'.$memberId)->assertNoContent();

        $this->withToken($memberToken)->withHeader('X-Workspace-ID', $workspaceId)
            ->getJson('/api/v1/workspace/context')->assertForbidden();
        $this->withToken($memberToken)->getJson('/api/v1/me')->assertOk();
        $this->assertDatabaseHas('auth_sessions', ['user_id' => $memberId, 'revoked_at' => null]);
    }

    public function test_owner_cannot_be_removed_or_demoted_by_member_management(): void
    {
        [$ownerToken, $workspaceId, $ownerId] = $this->createUserAndWorkspace('owner-protect@example.com');
        $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $workspaceId)
            ->deleteJson('/api/v1/workspace/members/'.$ownerId)->assertStatus(409);
        $this->withToken($ownerToken)->withHeader('X-Workspace-ID', $workspaceId)
            ->putJson('/api/v1/workspace/members/'.$ownerId.'/role', ['role_key' => 'MANAGER'])->assertStatus(409);
    }

    private function createUser(string $email): array
    {
        $this->postJson('/api/v1/auth/register', ['email' => $email, 'display_name' => 'B02 User', 'password' => 'a-very-long-secret-password'])->assertCreated();
        $token = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'a-very-long-secret-password'])->assertOk()->json('data.token');
        $id = DB::table('auth_sessions')->where('token_hash', hash('sha256', $token))->value('user_id');
        return [$token, $id];
    }

    private function createUserAndWorkspace(string $email): array
    {
        [$token, $id] = $this->createUser($email);
        $workspaceId = $this->withToken($token)->postJson('/api/v1/workspaces', ['name' => 'B02 Workspace', 'base_currency' => 'INR'])->assertCreated()->json('data.workspace_id');
        return [$token, $workspaceId, $id];
    }
}
