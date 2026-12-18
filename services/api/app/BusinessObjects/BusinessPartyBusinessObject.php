<?php

namespace App\BusinessObjects;

use App\Domain\Exceptions\BusinessPartyRuleViolation;
use App\Repositories\BusinessPartyRepository;
use App\Services\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class BusinessPartyBusinessObject
{
    public function __construct(private readonly BusinessPartyRepository $repository) {}

    public function list(string $kind, string $workspaceId, string $businessId): Collection
    {
        $this->assertKind($kind);
        if (! $this->repository->activeBusinessExists($workspaceId, $businessId)) {
            throw new BusinessPartyRuleViolation('business_id', 'The selected business is not available in this workspace.');
        }

        return $this->repository->list($kind, $workspaceId, $businessId);
    }

    public function create(string $kind, string $workspaceId, string $businessId, string $userId, array $data, AuditLogger $audit): array
    {
        $this->assertKind($kind);
        $this->assertBusiness($workspaceId, $businessId);

        $id = (string) Str::uuid();
        $value = strtoupper(trim((string) $data['code']));
        $name = trim((string) $data['display_name']);
        $column = $kind === 'supplier' ? 'supplier_code' : 'customer_code';
        $event = $kind === 'supplier' ? 'SUPPLIER_CREATED' : 'CUSTOMER_CREATED';

        $this->repository->transaction(function () use ($kind, $workspaceId, $businessId, $userId, $id, $value, $name, $column, $event, $audit): void {
            $this->assertBusiness($workspaceId, $businessId);
            if ($this->repository->codeExists($kind, $workspaceId, $businessId, $value)) {
                throw new BusinessPartyRuleViolation('code', 'This code is already in use in this business.');
            }

            $this->repository->create($kind, [
                'id' => $id,
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                $column => $value,
                'display_name' => $name,
                'status' => 'ACTIVE',
                'created_by_user_id' => $userId,
                'created_at' => now(),
            ]);
            $audit->record($event, $workspaceId, $userId, [
                'party_id' => $id,
                'business_id' => $businessId,
                'party_code' => $value,
            ]);
        });

        return ['id' => $id, 'code' => $value, 'display_name' => $name, 'status' => 'ACTIVE'];
    }

    private function assertBusiness(string $workspaceId, string $businessId): void
    {
        if (! $this->repository->activeBusinessExists($workspaceId, $businessId)) {
            throw new BusinessPartyRuleViolation('business_id', 'The selected business is not available in this workspace.');
        }
    }

    private function assertKind(string $kind): void
    {
        if (! in_array($kind, ['supplier', 'customer'], true)) {
            throw new BusinessPartyRuleViolation('kind', 'Unsupported business party type.');
        }
    }
}
