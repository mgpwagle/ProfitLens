<?php

namespace App\\BusinessObjects;

use App\\Services\\AuditLogger;
use Illuminate\\Support\\Collection;
use Illuminate\\Support\\Str;

final class WorkspaceFileBusinessObject
{
    public function __construct(private readonly TableBusinessObjectRegistry $tables) {}

    public function listForUser(string $workspaceId, string $userId, string $role): Collection
    {
        $files = $this->tables->get('workspace_files')->query(
            ['workspace_id' => $workspaceId],
            [['deleted_at', '=', null]],
            [['created_at', 'desc'], ['id', 'asc']],
            100
        );
        if (in_array(strtoupper($role), ['OWNER', 'ADMIN'], true)) {
            return $files->map(fn ($f) => $this->publicFile($f))->values();
        }
        $allowed = $this->tables->get('workspace_business_access')
            ->query(['workspace_id' => $workspaceId, 'user_id' => $userId], [], [], 2000)
            ->pluck('business_id')->flip();
        return $files->filter(fn ($f) => $f->business_id !== null && $allowed->has($f->business_id))
            ->map(fn ($f) => $this->publicFile($f))->values();
    }

    private function publicFile(object $file): object
    {
        return (object) [
            'id' => $file->id, 'business_id' => $file->business_id,
            'mime_type' => $file->mime_type, 'file_size_bytes' => $file->file_size_bytes,
            'sha256' => $file->sha256, 'status' => $file->status,
            'created_at' => $file->created_at, 'file_name' => $file->original_name,
        ];
    }

    public function findAccessible(string $workspaceId, string $fileId, string $userId, string $role, bool $availableOnly = false): ?object
    {
        $filters = [['deleted_at', '=', null]];
        if ($availableOnly) $filters[] = ['status', '=', 'AVAILABLE'];
        $file = $this->tables->get('workspace_files')->query(
            ['workspace_id' => $workspaceId, 'id' => $fileId], $filters, [], 1
        )->first();
        if (!$file) return null;
        if ($file->business_id !== null && !in_array(strtoupper($role), ['OWNER', 'ADMIN'], true)) {
            $access = $this->tables->get('workspace_business_access')->find(
                ['workspace_id' => $workspaceId, 'user_id' => $userId],
                ['business_id' => $file->business_id]
            );
            if (!$access) return null;
        }
        return $file;
    }

    public function assertBusinessAccess(string $workspaceId, string $userId, string $role, ?string $businessId): bool
    {
        if ($businessId === null || in_array(strtoupper($role), ['OWNER', 'ADMIN'], true)) return true;
        return $this->tables->get('workspace_business_access')->find(
            ['workspace_id' => $workspaceId, 'user_id' => $userId],
            ['business_id' => $businessId]
        ) !== null;
    }

    public function businessExists(string $workspaceId, string $businessId): bool
    {
        return $this->tables->get('businesses')->find(['workspace_id' => $workspaceId], ['id' => $businessId]) !== null;
    }

    public function storeMetadata(array $data, AuditLogger $audit): void
    {
        $files = $this->tables->get('workspace_files');
        $files->transaction(function () use ($files, $data, $audit): void {
            $files->create($data['attributes']);
            $audit->record($data['event'], $data['workspace_id'], $data['user_id'], $data['audit_context']);
        });
    }

    public function requestDeletion(string $workspaceId, string $fileId, string $userId, AuditLogger $audit): bool
    {
        $files = $this->tables->get('workspace_files');
        $record = $files->find(['workspace_id' => $workspaceId], ['id' => $fileId]);
        if (!$record || $record->deleted_at !== null) return false;
        $referenced = $this->tables->get('supplier_product_prices')->query(
            ['workspace_id' => $workspaceId, 'source_file_id' => $fileId], [], [], 1
        )->isNotEmpty();
        if ($referenced) return false;
        $files->transaction(function () use ($files, $workspaceId, $fileId, $userId, $audit): void {
            $files->update(['workspace_id' => $workspaceId], ['id' => $fileId, 'deleted_at' => null], [
                'status' => 'DELETION_PENDING', 'deleted_at' => now(),
            ]);
            $audit->record('WORKSPACE_FILE_DELETION_REQUESTED', $workspaceId, $userId, ['file_id' => $fileId]);
        });
        return true;
    }

    public function recordAccess(string $event, string $workspaceId, string $userId, string $fileId, AuditLogger $audit): void
    {
        $audit->record($event, $workspaceId, $userId, ['file_id' => $fileId]);
    }
}
