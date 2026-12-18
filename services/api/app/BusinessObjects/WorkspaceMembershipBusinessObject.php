<?php

namespace App\\BusinessObjects;

use App\\Repositories\\WorkspaceMembershipRepository;
use App\\Services\\AuditLogger;
use Illuminate\\Support\\Collection;
use Illuminate\\Support\\Facades\\Crypt;
use Illuminate\\Support\\Str;
use Illuminate\\Validation\\ValidationException;

final class WorkspaceMembershipBusinessObject
{
    public function __construct(private readonly WorkspaceMembershipRepository $repository)
    {
    }

    private function emailHash(string $email): string
    {
        $key = (string) config('identity.email_lookup_key');
        abort_if(strlen($key) < 32, 500, 'Identity lookup key is not configured.');

        return hash_hmac('sha256', mb_strtolower(trim($email)), $key);
    }

    public function members(string $workspaceId): Collection
    {
        return $this->repository->activeMembers($workspaceId);
    }

    public function invite(string $workspaceId, string $actorId, string $email, string $role, AuditLogger $audit): array
    {
        $email = mb_strtolower(trim($email));
        $hash = $this->emailHash($email);
        $token = Str::random(64);
        $id = (string) Str::uuid();
        $expires = now()->addDays(7);

        $this->repository->transaction(function () use ($workspaceId, $actorId, $email, $hash, $role, $token, $id, $expires, $audit): void {
            if ($this->repository->pendingInvitationExists($workspaceId, $hash)) {
                throw ValidationException::withMessages(['email' => 'A pending invitation already exists for this address.']);
            }

            $this->repository->createInvitation([
                'id' => $id,
                'workspace_id' => $workspaceId,
                'invited_by_user_id' => $actorId,
                'invited_email_lookup_hash' => $hash,
                'invited_email_ciphertext' => Crypt::encryptString($email),
                'role_key' => $role,
                'token_hash' => hash('sha256', $token),
                'status' => 'PENDING',
                'expires_at' => $expires,
                'created_at' => now(),
            ]);

            $audit->record('WORKSPACE_INVITATION_CREATED', $workspaceId, $actorId, [
                'invitation_id' => $id,
                'role_key' => $role,
            ]);
        });

        return [
            'invitation_id' => $id,
            'role_key' => $role,
            'expires_at' => $expires,
            'invitation_token' => $token,
            'email' => $email,
        ];
    }

    public function accept(string $token, string $userId, string $email, AuditLogger $audit): array
    {
        $hash = hash('sha256', $token);
        $invite = null;

        $this->repository->transaction(function () use ($hash, $userId, $email, $audit, &$invite): void {
            $invite = $this->repository->lockPendingInvitationByTokenHash($hash);

            if (! $invite || ! hash_equals($invite->invited_email_lookup_hash, $this->emailHash($email))) {
                throw ValidationException::withMessages([
                    'invitation_token' => 'This invitation is invalid, expired or belongs to another account.',
                ]);
            }

            $membership = $this->repository->findMembership($invite->workspace_id, $userId);
            if ($membership) {
                $this->repository->updateMembership($invite->workspace_id, $userId, [
                    'role_key' => $invite->role_key,
                    'status' => 'ACTIVE',
                    'revoked_at' => null,
                ]);
            } else {
                $this->repository->createMembership([
                    'id' => (string) Str::uuid(),
                    'workspace_id' => $invite->workspace_id,
                    'user_id' => $userId,
                    'role_key' => $invite->role_key,
                    'status' => 'ACTIVE',
                    'created_at' => now(),
                ]);
            }

            $changed = $this->repository->updatePendingInvitation($invite->workspace_id, $invite->id, [
                'status' => 'ACCEPTED',
                'accepted_by_user_id' => $userId,
                'accepted_at' => now(),
            ]);
            if ($changed !== 1) {
                throw ValidationException::withMessages([
                    'invitation_token' => 'This invitation has already been used.',
                ]);
            }

            $audit->record('WORKSPACE_INVITATION_ACCEPTED', $invite->workspace_id, $userId, [
                'invitation_id' => $invite->id,
            ]);
        });

        return ['workspace_id' => $invite->workspace_id, 'role_key' => $invite->role_key];
    }

    public function changeRole(string $workspaceId, string $targetId, string $role, string $actorId, AuditLogger $audit): void
    {
        $target = $this->repository->findActiveMembership($workspaceId, $targetId);
        abort_unless($target, 404);
        abort_if($target->role_key === 'OWNER', 409, 'Workspace ownership cannot be changed through member role management.');

        $this->repository->transaction(function () use ($workspaceId, $targetId, $role, $actorId, $audit): void {
            $this->repository->updateMembership($workspaceId, $targetId, ['role_key' => $role]);
            $audit->record('WORKSPACE_MEMBER_ROLE_CHANGED', $workspaceId, $actorId, [
                'member_user_id' => $targetId,
                'role_key' => $role,
            ]);
        });
    }

    public function revokeMember(string $workspaceId, string $targetId, string $actorId, AuditLogger $audit): void
    {
        $target = $this->repository->findActiveMembership($workspaceId, $targetId);
        abort_unless($target, 404);
        abort_if($target->role_key === 'OWNER', 409, 'Workspace owner must transfer ownership before leaving.');

        $this->repository->transaction(function () use ($workspaceId, $targetId, $actorId, $audit): void {
            $this->repository->updateMembership($workspaceId, $targetId, [
                'status' => 'REVOKED',
                'revoked_at' => now(),
            ]);
            $this->repository->deleteBusinessAndBranchAccess($workspaceId, $targetId);
            $audit->record('WORKSPACE_MEMBER_REVOKED', $workspaceId, $actorId, [
                'member_user_id' => $targetId,
            ]);
        });
    }

    public function revokeInvitation(string $workspaceId, string $invitationId, string $actorId, AuditLogger $audit): bool
    {
        $changed = $this->repository->updatePendingInvitation($workspaceId, $invitationId, [
            'status' => 'REVOKED',
            'revoked_at' => now(),
        ]);

        if ($changed) {
            $audit->record('WORKSPACE_INVITATION_REVOKED', $workspaceId, $actorId, [
                'invitation_id' => $invitationId,
            ]);
        }

        return (bool) $changed;
    }
}
