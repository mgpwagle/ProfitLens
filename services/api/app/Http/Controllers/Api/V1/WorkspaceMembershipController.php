<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Mail\AccountSecurityMail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkspaceMembershipController extends Controller
{
    private function emailHash(string $email): string
    {
        $key = (string) config('identity.email_lookup_key');
        abort_if(strlen($key) < 32, 500, 'Identity lookup key is not configured.');

        return hash_hmac('sha256', mb_strtolower(trim($email)), $key);
    }

    public function members(Request $request)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $members = DB::table('workspace_memberships')
            ->join('users', 'users.id', '=', 'workspace_memberships.user_id')
            ->where('workspace_memberships.workspace_id', $workspaceId)
            ->where('workspace_memberships.status', 'ACTIVE')
            ->whereNull('workspace_memberships.revoked_at')
            ->orderBy('users.display_name')
            ->get([
                'workspace_memberships.user_id',
                'workspace_memberships.role_key',
                'workspace_memberships.status',
                'workspace_memberships.created_at',
                'users.display_name',
            ]);

        return response()->json(['data' => $members]);
    }

    public function invite(Request $request, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'role_key' => ['required', Rule::in(['ADMIN', 'MANAGER', 'ACCOUNTANT', 'INVENTORY_OPERATOR', 'VIEWER'])],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $emailHash = $this->emailHash($email);
        $token = Str::random(64);
        $inviteId = (string) Str::uuid();

        DB::transaction(function () use ($workspaceId, $request, $audit, $email, $emailHash, $data, $token, $inviteId): void {
            $existing = DB::table('workspace_invitations')->where('workspace_id', $workspaceId)
                ->where('invited_email_lookup_hash', $emailHash)->where('status', 'PENDING')
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($existing) {
                throw ValidationException::withMessages(['email' => 'A pending invitation already exists for this address.']);
            }

            DB::table('workspace_invitations')->insert([
                'id' => $inviteId,
                'workspace_id' => $workspaceId,
                'invited_by_user_id' => $request->user()->id,
                'invited_email_lookup_hash' => $emailHash,
                'invited_email_ciphertext' => Crypt::encryptString($email),
                'role_key' => $data['role_key'],
                'token_hash' => hash('sha256', $token),
                'status' => 'PENDING',
                'expires_at' => now()->addDays(7),
                'created_at' => now(),
            ]);
            $audit->record('WORKSPACE_INVITATION_CREATED', $workspaceId, $request->user()->id, [
                'invitation_id' => $inviteId,
                'role_key' => $data['role_key'],
            ]);
        });

        // Deliver the one-time invitation link to the invited address. The
        // mailable is encrypted in the queue; the database stores only token hash.
        $url = rtrim((string) config('app.url'), '/').'/invitations/accept?token='.$token;
        try {
            Mail::to($email)->queue(new AccountSecurityMail(
                'You are invited to join a ProfitLens workspace',
                "You have been invited to join a ProfitLens workspace as {$data['role_key']}.\n\nAccept this invitation within 7 days:\n{$url}\n\nIf you were not expecting this invitation, you can ignore this email."
            ));
        } catch (Throwable $exception) {
            Log::warning('Workspace invitation email delivery failed.', [
                'invitation_id' => $inviteId,
                'exception' => class_basename($exception),
            ]);
        }

        // Preserve the one-time token response for existing authorized inviter
        // workflows while email delivery is being validated.
        return response()->json(['data' => [
            'invitation_id' => $inviteId,
            'role_key' => $data['role_key'],
            'expires_at' => now()->addDays(7),
            'invitation_token' => $token,
        ]], 201);
    }

    public function acceptInvitation(Request $request, AuditLogger $audit)
    {
        $data = $request->validate(['invitation_token' => ['required', 'string', 'size:64']]);
        $user = $request->user();

        $accepted = DB::transaction(function () use ($data, $user, $audit) {
            $invite = DB::table('workspace_invitations')
                ->where('token_hash', hash('sha256', $data['invitation_token']))
                ->where('status', 'PENDING')->whereNull('revoked_at')
                ->where('expires_at', '>', now())->lockForUpdate()->first();

            if (! $invite || ! hash_equals($invite->invited_email_lookup_hash, $this->emailHash($user->emailAddress()))) {
                throw ValidationException::withMessages(['invitation_token' => 'This invitation is invalid, expired or belongs to another account.']);
            }
            if ($user->email_verified_at === null) {
                throw ValidationException::withMessages(['invitation_token' => 'Verify your email address before accepting a workspace invitation.']);
            }

            $membership = DB::table('workspace_memberships')->where('workspace_id', $invite->workspace_id)
                ->where('user_id', $user->id)->lockForUpdate()->first();
            if ($membership) {
                DB::table('workspace_memberships')->where('id', $membership->id)->update([
                    'role_key' => $invite->role_key, 'status' => 'ACTIVE', 'revoked_at' => null,
                ]);
            } else {
                DB::table('workspace_memberships')->insert([
                    'id' => (string) Str::uuid(), 'workspace_id' => $invite->workspace_id,
                    'user_id' => $user->id, 'role_key' => $invite->role_key, 'status' => 'ACTIVE',
                    'created_at' => now(),
                ]);
            }
            $changed = DB::table('workspace_invitations')->where('id', $invite->id)
                ->where('status', 'PENDING')->update([
                    'status' => 'ACCEPTED', 'accepted_by_user_id' => $user->id, 'accepted_at' => now(),
                ]);
            if ($changed !== 1) {
                throw ValidationException::withMessages(['invitation_token' => 'This invitation has already been used.']);
            }
            $audit->record('WORKSPACE_INVITATION_ACCEPTED', $invite->workspace_id, $user->id, [
                'invitation_id' => $invite->id,
            ]);

            return ['workspace_id' => $invite->workspace_id, 'role_key' => $invite->role_key];
        });

        return response()->json(['data' => ['accepted' => true] + $accepted]);
    }

    public function changeRole(Request $request, string $userId, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $data = $request->validate(['role_key' => ['required', Rule::in(['ADMIN', 'MANAGER', 'ACCOUNTANT', 'INVENTORY_OPERATOR', 'VIEWER'])]]);
        $target = DB::table('workspace_memberships')->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)->where('status', 'ACTIVE')->whereNull('revoked_at')->first();
        abort_unless($target, 404);
        abort_if($target->role_key === 'OWNER', 409, 'Workspace ownership cannot be changed through member role management.');

        DB::transaction(function () use ($workspaceId, $userId, $data, $request, $audit): void {
            DB::table('workspace_memberships')->where('workspace_id', $workspaceId)->where('user_id', $userId)
                ->update(['role_key' => $data['role_key']]);
            $audit->record('WORKSPACE_MEMBER_ROLE_CHANGED', $workspaceId, $request->user()->id, [
                'member_user_id' => $userId, 'role_key' => $data['role_key'],
            ]);
        });

        return response()->json(['data' => ['user_id' => $userId, 'role_key' => $data['role_key']]]);
    }

    public function revokeMember(Request $request, string $userId, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $target = DB::table('workspace_memberships')->where('workspace_id', $workspaceId)
            ->where('user_id', $userId)->where('status', 'ACTIVE')->whereNull('revoked_at')->first();
        abort_unless($target, 404);
        abort_if($target->role_key === 'OWNER', 409, 'Workspace owner must transfer ownership before leaving.');

        DB::transaction(function () use ($workspaceId, $userId, $request, $audit): void {
            DB::table('workspace_memberships')->where('workspace_id', $workspaceId)->where('user_id', $userId)
                ->update(['status' => 'REVOKED', 'revoked_at' => now()]);
            DB::table('workspace_business_access')->where('workspace_id', $workspaceId)->where('user_id', $userId)->delete();
            DB::table('workspace_branch_access')->where('workspace_id', $workspaceId)->where('user_id', $userId)->delete();
            $audit->record('WORKSPACE_MEMBER_REVOKED', $workspaceId, $request->user()->id, ['member_user_id' => $userId]);
        });

        return response()->noContent();
    }

    public function revokeInvitation(Request $request, string $invitationId, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $changed = DB::table('workspace_invitations')->where('workspace_id', $workspaceId)
            ->where('id', $invitationId)->where('status', 'PENDING')
            ->update(['status' => 'REVOKED', 'revoked_at' => now()]);
        if ($changed) {
            $audit->record('WORKSPACE_INVITATION_REVOKED', $workspaceId, $request->user()->id, ['invitation_id' => $invitationId]);
        }

        return response()->json(['data' => ['revoked' => (bool) $changed]]);
    }
}
