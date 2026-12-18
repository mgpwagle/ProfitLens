<?php

namespace App\BusinessObjects;

use App\Domain\Exceptions\PlatformAccessDenied;
use App\Domain\Exceptions\PlatformBusinessRuleViolation;
use App\Repositories\PlatformRepository;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class PlatformBusinessObject
{
    public function __construct(private readonly PlatformRepository $repository) {}

    public function createWorkspace(string $userId, array $data, AuditLogger $audit): array
    {
        $id = (string) Str::uuid();
        $name = trim((string) $data['name']);
        $currency = strtoupper((string) $data['base_currency']);

        $this->repository->transaction(function () use ($id, $userId, $name, $currency, $audit): void {
            $this->repository->createWorkspace([
                'id' => $id,
                'name' => $name,
                'status' => 'ACTIVE',
                'base_currency' => $currency,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->repository->createWorkspaceMembership([
                'id' => (string) Str::uuid(),
                'workspace_id' => $id,
                'user_id' => $userId,
                'role_key' => 'OWNER',
                'status' => 'ACTIVE',
                'created_at' => now(),
            ]);
            $audit->record('WORKSPACE_CREATED', $id, $userId);
        });

        return ['workspace_id' => $id, 'name' => $name, 'base_currency' => $currency, 'role' => 'OWNER'];
    }

    public function createBusiness(string $workspaceId, string $userId, array $data, AuditLogger $audit): array
    {
        $id = (string) Str::uuid();
        $code = strtoupper(trim((string) $data['business_code']));
        $name = trim((string) $data['legal_name']);
        $timezone = (string) $data['timezone_name'];

        $this->repository->transaction(function () use ($workspaceId, $userId, $data, $audit, $id, $code, $name, $timezone): void {
            if (! $this->repository->workspaceIsActive($workspaceId)) {
                throw new PlatformAccessDenied('Workspace access denied.');
            }
            if ($this->repository->businessCodeExists($workspaceId, $code)) {
                throw new PlatformBusinessRuleViolation('business_code', 'This business code is already in use in this workspace.');
            }

            $this->repository->createBusiness([
                'id' => $id,
                'workspace_id' => $workspaceId,
                'business_code' => $code,
                'legal_name' => $name,
                'timezone_name' => $timezone,
                'status' => 'ACTIVE',
                'created_at' => now(),
            ]);
            $audit->record('BUSINESS_CREATED', $workspaceId, $userId, [
                'business_id' => $id,
                'business_code' => $code,
            ]);
        });

        return [
            'id' => $id,
            'business_code' => $code,
            'legal_name' => $name,
            'timezone_name' => $timezone,
            'status' => 'ACTIVE',
        ];
    }

    public function listBusinesses(string $workspaceId, bool $restricted, string $userId): Collection
    {
        $businesses = $this->repository->businessesForWorkspace($workspaceId);
        if ($restricted) {
            $allowed = $this->repository->accessibleBusinessIds($workspaceId, $userId);
            $businesses = $businesses->whereIn('id', $allowed);
        }

        return $businesses->map(fn ($row) => (object) array_intersect_key(
            (array) $row,
            array_flip(['id', 'business_code', 'legal_name', 'timezone_name', 'status'])
        ))->values();
    }

    public function listBranches(string $workspaceId, string $userId, ?string $businessId = null): Collection
    {
        $allowed = $this->repository->accessibleBranchIds($workspaceId, $userId);
        return $this->repository->branchesForWorkspace($workspaceId, $businessId)
            ->whereIn('id', $allowed)
            ->map(fn ($row) => (object) array_intersect_key(
                (array) $row,
                array_flip(['id', 'business_id', 'branch_code', 'name', 'status'])
            ))->values();
    }

    public function createBranch(string $workspaceId, string $userId, array $data, AuditLogger $audit): array
    {
        $id = (string) Str::uuid();
        $businessId = (string) $data['business_id'];
        $code = strtoupper(trim((string) $data['branch_code']));
        $name = trim((string) $data['name']);

        $this->repository->transaction(function () use ($workspaceId, $userId, $businessId, $code, $name, $audit, $id): void {
            if (! $this->repository->activeBusinessExists($workspaceId, $businessId)) {
                throw new PlatformBusinessRuleViolation('business_id', 'The selected business is not available in this workspace.');
            }
            if ($this->repository->branchCodeExists($workspaceId, $businessId, $code)) {
                throw new PlatformBusinessRuleViolation('branch_code', 'This branch code is already in use for this business.');
            }

            $this->repository->createBranch([
                'id' => $id,
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                'branch_code' => $code,
                'name' => $name,
                'status' => 'ACTIVE',
                'created_at' => now(),
            ]);
            $this->repository->grantBusinessAccess($workspaceId, $userId, $businessId);
            $this->repository->grantBranchAccess($workspaceId, $userId, $businessId, $id);
            $audit->record('BRANCH_CREATED', $workspaceId, $userId, [
                'business_id' => $businessId,
                'branch_id' => $id,
                'branch_code' => $code,
            ]);
        });

        return [
            'id' => $id,
            'business_id' => $businessId,
            'branch_code' => $code,
            'name' => $name,
            'status' => 'ACTIVE',
        ];
    }

    public function listUnits(string $workspaceId): Collection
    {
        return $this->repository->unitsForWorkspace($workspaceId)
            ->map(fn ($row) => (object) array_intersect_key(
                (array) $row,
                array_flip(['id', 'unit_code', 'display_name', 'dimension_key'])
            ))->values();
    }

    public function createUnit(string $workspaceId, string $userId, array $data, AuditLogger $audit): array
    {
        $id = (string) Str::uuid();
        $code = strtoupper(trim((string) $data['unit_code']));
        $name = trim((string) $data['display_name']);
        $dimension = (string) $data['dimension_key'];

        $this->repository->transaction(function () use ($workspaceId, $userId, $audit, $id, $code, $name, $dimension): void {
            if (! $this->repository->workspaceIsActive($workspaceId)) {
                throw new PlatformAccessDenied('Workspace access denied.');
            }
            if ($this->repository->unitCodeExists($workspaceId, $code)) {
                throw new PlatformBusinessRuleViolation('unit_code', 'This unit code is already in use in this workspace.');
            }
            $this->repository->createUnit([
                'id' => $id,
                'workspace_id' => $workspaceId,
                'unit_code' => $code,
                'display_name' => $name,
                'dimension_key' => $dimension,
                'created_by_user_id' => $userId,
                'created_at' => now(),
            ]);
            $audit->record('UNIT_CREATED', $workspaceId, $userId, [
                'unit_id' => $id,
                'unit_code' => $code,
                'dimension_key' => $dimension,
            ]);
        });

        return ['id' => $id, 'unit_code' => $code, 'display_name' => $name, 'dimension_key' => $dimension];
    }
}
