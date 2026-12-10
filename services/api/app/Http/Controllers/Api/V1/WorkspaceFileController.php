<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\FileSafetyScanner;
use App\Services\FileStorageGuard;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class WorkspaceFileController extends Controller
{

    public function index(Request $request)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $query = DB::table('workspace_files')
            ->where('workspace_id', $workspaceId)
            ->whereNull('deleted_at');

        if (! in_array(strtoupper((string) $membership->role_key), ['OWNER', 'ADMIN'], true)) {
            $businessIds = DB::table('workspace_business_access')
                ->where('workspace_id', $workspaceId)
                ->where('user_id', $request->user()->id)
                ->select('business_id');
            $query->whereIn('business_id', $businessIds);
        }

        $files = $query->orderByDesc('created_at')->orderBy('id')
            ->limit(100)
            ->get([
                'id', 'business_id', 'mime_type',
                'file_size_bytes', 'sha256', 'status', 'created_at',
                DB::raw('original_name as file_name'),
            ]);

        return response()->json(['data' => $files]);
    }

    public function csvPreview(Request $request, string $fileId, WorkspaceBusinessAccess $businessAccess)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $file = DB::table('workspace_files')
            ->where('workspace_id', $workspaceId)
            ->where('id', $fileId)
            ->whereNull('deleted_at')
            ->first();

        abort_if($file === null, 404);
        abort_unless(
            $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $file->business_id),
            404
        );
        abort_unless(strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)) === 'csv', 415, 'Only CSV files can be previewed by this parser.');
        abort_unless($file->status === 'AVAILABLE', 409, 'The source file is not available for preview.');

        $stream = Storage::disk($file->storage_disk)->readStream($file->storage_path);
        abort_unless(is_resource($stream), 422, 'The source file could not be read.');

        try {
            $header = fgetcsv($stream, null, ',', '"', '');
            abort_if($header === false || $header === [null], 422, 'The CSV file is empty.');
            if (isset($header[0]) && is_string($header[0])) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]) ?? $header[0];
            }
            $columns = array_map(static fn ($value): string => trim((string) $value), $header);
            abort_if(count($columns) > 100, 422, 'The CSV contains too many columns.');
            $normalizedColumns = array_map(static fn (string $value): string => mb_strtolower($value), $columns);
            abort_if(
                in_array('', $normalizedColumns, true) || count(array_unique($normalizedColumns)) !== count($normalizedColumns),
                422,
                'CSV headers must be non-empty and unique.'
            );

            $rows = [];
            $rowNumber = 1;
            $hasMore = false;
            while (($values = fgetcsv($stream, null, ',', '"', '')) !== false) {
                $rowNumber++;
                if ($values === [null] || (count($values) === 1 && trim((string) $values[0]) === '')) {
                    continue;
                }
                if (count($rows) >= 25) {
                    $hasMore = true;
                    break;
                }

                $errors = [];
                if (count($values) > count($columns)) {
                    $errors[] = 'ROW_HAS_MORE_VALUES_THAN_HEADERS';
                }
                $mapped = [];
                foreach ($columns as $index => $column) {
                    $mapped[$column] = array_key_exists($index, $values) ? trim((string) $values[$index]) : null;
                }
                $rows[] = [
                    'row_number' => $rowNumber,
                    'values' => $mapped,
                    'validation_state' => $errors === [] ? 'REVIEW_REQUIRED' : 'INVALID_ROW',
                    'errors' => $errors,
                ];
            }

            return response()->json(['data' => [
                'file_id' => $file->id,
                'file_name' => $file->original_name,
                'columns' => $columns,
                'rows' => $rows,
                'preview_row_count' => count($rows),
                'has_more' => $hasMore,
                'preview_only' => true,
                'posting_enabled' => false,
            ]]);
        } finally {
            fclose($stream);
        }
    }

    public function store(Request $request, AuditLogger $audit, WorkspaceBusinessAccess $businessAccess, FileSafetyScanner $scanner, FileStorageGuard $storageGuard)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,webp,csv,xls,xlsx'],
            'business_id' => [
                'nullable',
                'uuid',
                Rule::exists('businesses', 'id')->where('workspace_id', $workspaceId),
            ],
        ]);

        $membership = $request->attributes->get('workspace_membership');
        if (! $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $data['business_id'] ?? null)) {
            return response()->json(['error' => ['code' => 'BUSINESS_SCOPE_FORBIDDEN', 'message' => 'Business access is not permitted.']], 403);
        }

        $file = $data['file'];
        try {
            $scanResult = $scanner->scan($file->getRealPath());
        } catch (Throwable $scanException) {
            Log::warning('Workspace upload blocked because malware scanning was unavailable.', [
                'workspace_id' => $workspaceId,
                'scan_exception' => $scanException::class,
            ]);

            return response()->json(['error' => [
                'code' => 'FILE_SCAN_UNAVAILABLE',
                'message' => 'The file could not be safely processed. Please retry later.',
            ]], 503);
        }
        if (! in_array($scanResult, [FileSafetyScanner::CLEAN, FileSafetyScanner::INFECTED], true)) {
            return response()->json(['error' => ['code' => 'FILE_SCAN_UNAVAILABLE', 'message' => 'The file could not be safely processed. Please retry later.']], 503);
        }
        $infected = $scanResult === FileSafetyScanner::INFECTED;
        $extension = strtolower((string) $file->guessExtension());
        $fileId = (string) Str::uuid();
        $storageDisk = (string) config('filesystems.private_disk', 'private');
        try {
            $storageGuard->assertReady($storageDisk);
        } catch (Throwable $storageException) {
            Log::error('Workspace file storage is not configured safely.', [
                'workspace_id' => $workspaceId,
                'storage_exception' => $storageException::class,
            ]);

            return response()->json(['error' => ['code' => 'FILE_STORAGE_UNAVAILABLE', 'message' => 'Secure file storage is not configured.']], 503);
        }
        $directory = ($infected ? 'quarantine/workspaces/' : 'workspaces/').$workspaceId.'/files';
        $storagePath = $directory.'/'.$fileId.'.'.$extension;
        $stored = Storage::disk($storageDisk)->putFileAs(
            $directory,
            $file,
            $fileId.'.'.$extension,
        );

        if (! $stored) {
            return response()->json(['error' => [
                'code' => 'FILE_STORAGE_UNAVAILABLE',
                'message' => 'The file could not be stored. Please retry.',
            ]], 503);
        }

        $originalName = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));
        $originalName = mb_substr(trim($originalName) ?: 'uploaded-file', 0, 255);
        $mimeType = (string) ($file->getMimeType() ?: 'application/octet-stream');
        $size = (int) $file->getSize();
        $sha256 = hash_file('sha256', $file->getRealPath());

        try {
            DB::transaction(function () use (
                $audit,
                $data,
                $fileId,
                $workspaceId,
                $originalName,
                $mimeType,
                $size,
                $sha256,
                $storagePath,
                $request,
                $infected,
                $storageDisk,
            ): void {
                DB::table('workspace_files')->insert([
                    'id' => $fileId,
                    'workspace_id' => $workspaceId,
                    'business_id' => $data['business_id'] ?? null,
                    'created_by_user_id' => $request->user()->id,
                    'original_name' => $originalName,
                    'storage_disk' => $storageDisk,
                    'storage_path' => $storagePath,
                    'mime_type' => $mimeType,
                    'file_size_bytes' => $size,
                    'sha256' => $sha256,
                    'status' => $infected ? 'QUARANTINED' : 'AVAILABLE',
                    'created_at' => now(),
                ]);

                // The audit record and file metadata must commit or roll back together.
                $audit->record($infected ? 'WORKSPACE_FILE_QUARANTINED' : 'WORKSPACE_FILE_UPLOADED', $workspaceId, $request->user()->id, [
                    'file_id' => $fileId,
                    'file_size_bytes' => $size,
                    'mime_type' => $mimeType,
                ]);
            });
        } catch (Throwable $exception) {
            // Object storage is outside the SQL transaction; compensate if metadata/audit fails.
            try {
                Storage::disk($storageDisk)->delete($storagePath);
            } catch (Throwable $cleanupException) {
                Log::critical('Failed to clean up an uncommitted workspace upload.', [
                    'file_id' => $fileId,
                    'workspace_id' => $workspaceId,
                    'cleanup_exception' => $cleanupException::class,
                ]);
            }

            throw $exception;
        }

        if ($infected) {
            return response()->json(['error' => [
                'code' => 'FILE_QUARANTINED',
                'message' => 'The file was rejected by security scanning.',
            ]], 422);
        }

        return response()->json(['data' => [
            'id' => $fileId,
            'business_id' => $data['business_id'] ?? null,
            'file_name' => $originalName,
            'mime_type' => $mimeType,
            'file_size_bytes' => $size,
            'sha256' => $sha256,
            'created_at' => now()->toISOString(),
        ]], 201);
    }


    public function destroy(Request $request, string $fileId, AuditLogger $audit, WorkspaceBusinessAccess $businessAccess)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $record = DB::table('workspace_files')->where('workspace_id', $workspaceId)
            ->where('id', $fileId)->whereNull('deleted_at')->first();

        if (! $record || ! $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $record->business_id)) {
            return response()->json(['error' => ['code' => 'FILE_NOT_FOUND', 'message' => 'The requested file was not found.']], 404);
        }

        if (DB::table('supplier_product_prices')->where('workspace_id', $workspaceId)
            ->where('source_file_id', $fileId)->exists()) {
            return response()->json(['error' => [
                'code' => 'FILE_REFERENCED',
                'message' => 'This source file is linked to supplier price evidence and cannot be deleted while the record is retained.',
            ]], 409);
        }

        DB::transaction(function () use ($record, $workspaceId, $request, $audit): void {
            DB::table('workspace_files')->where('id', $record->id)->where('workspace_id', $workspaceId)
                ->whereNull('deleted_at')->update([
                    'status' => 'DELETION_PENDING',
                    'deleted_at' => now(),
                ]);
            $audit->record('WORKSPACE_FILE_DELETION_REQUESTED', $workspaceId, $request->user()->id, [
                'file_id' => $record->id,
            ]);
        });

        return response()->json(['data' => ['id' => $fileId, 'status' => 'DELETION_PENDING']], 202);
    }

    public function preview(Request $request, string $fileId, AuditLogger $audit, WorkspaceBusinessAccess $businessAccess, FileStorageGuard $storageGuard)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $record = DB::table('workspace_files')->where('workspace_id', $workspaceId)
            ->where('id', $fileId)->whereNull('deleted_at')->where('status', 'AVAILABLE')->first();
        $membership = $request->attributes->get('workspace_membership');
        if (! $record || ! $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $record->business_id)) {
            return response()->json(['error' => ['code' => 'FILE_NOT_FOUND', 'message' => 'The requested file was not found.']], 404);
        }

        abort_unless(in_array($record->mime_type, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true), 415, 'Only PDF and image files can be previewed inline.');
        try {
            $storageGuard->assertReady($record->storage_disk);
        } catch (Throwable $storageException) {
            Log::error('Workspace file storage is not configured safely.', [
                'workspace_id' => $workspaceId,
                'storage_exception' => $storageException::class,
            ]);

            return response()->json(['error' => ['code' => 'FILE_STORAGE_UNAVAILABLE', 'message' => 'Secure file storage is not configured.']], 503);
        }
        if (! Storage::disk($record->storage_disk)->exists($record->storage_path)) {
            return response()->json(['error' => ['code' => 'FILE_NOT_FOUND', 'message' => 'The requested file was not found.']], 404);
        }

        $audit->record('WORKSPACE_FILE_PREVIEWED', $workspaceId, $request->user()->id, ['file_id' => $fileId]);

        return Storage::disk($record->storage_disk)->response($record->storage_path, $record->original_name, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ], 'inline');
    }

    public function download(Request $request, string $fileId, AuditLogger $audit, WorkspaceBusinessAccess $businessAccess, FileStorageGuard $storageGuard)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $record = DB::table('workspace_files')
            ->where('workspace_id', $workspaceId)
            ->where('id', $fileId)
            ->whereNull('deleted_at')
            ->where('status', 'AVAILABLE')
            ->first();

        $membership = $request->attributes->get('workspace_membership');
        if (! $record || ! $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $record->business_id)) {
            return response()->json(['error' => ['code' => 'FILE_NOT_FOUND', 'message' => 'The requested file was not found.']], 404);
        }

        try {
            $storageGuard->assertReady($record->storage_disk);
        } catch (Throwable $storageException) {
            Log::error('Workspace file storage is not configured safely.', [
                'workspace_id' => $workspaceId,
                'storage_exception' => $storageException::class,
            ]);

            return response()->json(['error' => ['code' => 'FILE_STORAGE_UNAVAILABLE', 'message' => 'Secure file storage is not configured.']], 503);
        }

        if (! Storage::disk($record->storage_disk)->exists($record->storage_path)) {
            return response()->json(['error' => [
                'code' => 'FILE_NOT_FOUND',
                'message' => 'The requested file was not found.',
            ]], 404);
        }

        $audit->record('WORKSPACE_FILE_DOWNLOADED', $workspaceId, $request->user()->id, [
            'file_id' => $fileId,
        ]);

        return Storage::disk($record->storage_disk)->download($record->storage_path, $record->original_name, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
