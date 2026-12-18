<?php

namespace App\BusinessObjects\Features;

use App\BusinessObjects\WorkspaceFileBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\FileSafetyScanner;
use App\Services\FileStorageGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class WorkspaceFileWorkflowBusinessObject extends Controller
{
    public function index(Request $request, WorkspaceFileBusinessObject $files)
    {
        $membership = $request->attributes->get('workspace_membership');
        return response()->json(['data' => $files->listForUser(
            (string) $request->attributes->get('workspace_id'),
            (string) $request->user()->id,
            (string) $membership->role_key
        )]);
    }

    public function csvPreview(Request $request, string $fileId, WorkspaceFileBusinessObject $files)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $file = $files->findAccessible($workspaceId, $fileId, (string) $request->user()->id, (string) $membership->role_key);
        abort_if($file === null, 404);
        abort_unless(strtolower(pathinfo($file->original_name, PATHINFO_EXTENSION)) === 'csv', 415, 'Only CSV files can be previewed by this parser.');
        abort_unless($file->status === 'AVAILABLE', 409, 'The source file is not available for preview.');
        $stream = Storage::disk($file->storage_disk)->readStream($file->storage_path);
        abort_unless(is_resource($stream), 422, 'The source file could not be read.');
        try {
            $header = fgetcsv($stream, null, ',', '"', '');
            abort_if($header === false || $header === [null], 422, 'The CSV file is empty.');
            if (isset($header[0]) && is_string($header[0])) $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]) ?? $header[0];
            $columns = array_map(static fn ($value): string => trim((string) $value), $header);
            abort_if(count($columns) > 100, 422, 'The CSV contains too many columns.');
            $normalized = array_map(static fn (string $value): string => mb_strtolower($value), $columns);
            abort_if(in_array('', $normalized, true) || count(array_unique($normalized)) !== count($normalized), 422, 'CSV headers must be non-empty and unique.');
            $rows = []; $rowNumber = 1; $hasMore = false;
            while (($values = fgetcsv($stream, null, ',', '"', '')) !== false) {
                $rowNumber++;
                if ($values === [null] || (count($values) === 1 && trim((string) $values[0]) === '')) continue;
                if (count($rows) >= 25) { $hasMore = true; break; }
                $errors = count($values) > count($columns) ? ['ROW_HAS_MORE_VALUES_THAN_HEADERS'] : [];
                $mapped = [];
                foreach ($columns as $i => $column) $mapped[$column] = array_key_exists($i, $values) ? trim((string) $values[$i]) : null;
                $rows[] = ['row_number' => $rowNumber, 'values' => $mapped, 'validation_state' => $errors === [] ? 'REVIEW_REQUIRED' : 'INVALID_ROW', 'errors' => $errors];
            }
            return response()->json(['data' => ['file_id' => $file->id, 'file_name' => $file->original_name, 'columns' => $columns, 'rows' => $rows, 'preview_row_count' => count($rows), 'has_more' => $hasMore, 'preview_only' => true, 'posting_enabled' => false]]);
        } finally { fclose($stream); }
    }

    public function store(Request $request, WorkspaceFileBusinessObject $files, AuditLogger $audit, FileSafetyScanner $scanner, FileStorageGuard $storageGuard)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $data = $request->validate(['file' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,webp,csv,xls,xlsx'], 'business_id' => ['nullable', 'uuid']]);
        $businessId = $data['business_id'] ?? null;
        if ($businessId !== null && !$files->businessExists($workspaceId, $businessId)) {
            throw ValidationException::withMessages(['business_id' => 'The selected business is unavailable.']);
        }
        if ($businessId !== null && !$files->assertBusinessAccess($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId)) {
            abort(403, 'You do not have access to the selected business.');
        }
        $file = $data['file'];
        try { $scanResult = $scanner->scan($file->getRealPath()); }
        catch (Throwable $e) {
            Log::warning('Workspace upload blocked because malware scanning was unavailable.', ['workspace_id' => $workspaceId, 'scan_exception' => $e::class]);
            return response()->json(['error' => ['code' => 'FILE_SCAN_UNAVAILABLE', 'message' => 'The file could not be safely processed. Please retry later.']], 503);
        }
        if (!in_array($scanResult, [FileSafetyScanner::CLEAN, FileSafetyScanner::INFECTED], true)) return response()->json(['error' => ['code' => 'FILE_SCAN_UNAVAILABLE', 'message' => 'The file could not be safely processed. Please retry later.']], 503);
        $infected = $scanResult === FileSafetyScanner::INFECTED;
        $extension = strtolower((string) $file->guessExtension());
        $fileId = (string) Str::uuid();
        $disk = (string) config('filesystems.private_disk', 'private');
        try { $storageGuard->assertReady($disk); }
        catch (Throwable $e) {
            Log::error('Workspace file storage is not configured safely.', ['workspace_id' => $workspaceId, 'storage_exception' => $e::class]);
            return response()->json(['error' => ['code' => 'FILE_STORAGE_UNAVAILABLE', 'message' => 'Secure file storage is not configured.']], 503);
        }
        $directory = ($infected ? 'quarantine/workspaces/' : 'workspaces/').$workspaceId.'/files';
        $path = $directory.'/'.$fileId.'.'.$extension;
        if (!Storage::disk($disk)->putFileAs($directory, $file, $fileId.'.'.$extension)) return response()->json(['error' => ['code' => 'FILE_STORAGE_UNAVAILABLE', 'message' => 'The file could not be stored. Please retry.']], 503);
        $name = mb_substr(trim(basename(str_replace('\\', '/', (string) $file->getClientOriginalName()))) ?: 'uploaded-file', 0, 255);
        $mime = (string) ($file->getMimeType() ?: 'application/octet-stream');
        $size = (int) $file->getSize();
        $hash = hash_file('sha256', $file->getRealPath());
        try {
            $files->storeMetadata([
                'workspace_id' => $workspaceId, 'user_id' => (string) $request->user()->id,
                'event' => $infected ? 'WORKSPACE_FILE_QUARANTINED' : 'WORKSPACE_FILE_UPLOADED',
                'audit_context' => ['file_id' => $fileId, 'file_size_bytes' => $size, 'mime_type' => $mime],
                'attributes' => ['id' => $fileId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                    'created_by_user_id' => $request->user()->id, 'original_name' => $name, 'storage_disk' => $disk,
                    'storage_path' => $path, 'mime_type' => $mime, 'file_size_bytes' => $size, 'sha256' => $hash,
                    'status' => $infected ? 'QUARANTINED' : 'AVAILABLE', 'created_at' => now()],
            ], $audit);
        } catch (Throwable $e) {
            try { Storage::disk($disk)->delete($path); }
            catch (Throwable $cleanup) { Log::critical('Failed to clean up an uncommitted workspace upload.', ['file_id' => $fileId, 'workspace_id' => $workspaceId, 'cleanup_exception' => $cleanup::class]); }
            throw $e;
        }
        if ($infected) return response()->json(['error' => ['code' => 'FILE_QUARANTINED', 'message' => 'The file was rejected by security scanning.']], 422);
        return response()->json(['data' => ['id' => $fileId, 'business_id' => $businessId, 'file_name' => $name, 'mime_type' => $mime, 'file_size_bytes' => $size, 'sha256' => $hash, 'created_at' => now()->toISOString()]], 201);
    }

    public function destroy(Request $request, string $fileId, WorkspaceFileBusinessObject $files, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $record = $files->findAccessible($workspaceId, $fileId, (string) $request->user()->id, (string) $membership->role_key);
        if (!$record) return response()->json(['error' => ['code' => 'FILE_NOT_FOUND', 'message' => 'The requested file was not found.']], 404);
        if (!$files->requestDeletion($workspaceId, $fileId, (string) $request->user()->id, $audit)) {
            return response()->json(['error' => ['code' => 'FILE_REFERENCED', 'message' => 'This source file is linked to supplier price evidence and cannot be deleted while the record is retained.']], 409);
        }
        return response()->json(['data' => ['id' => $fileId, 'status' => 'DELETION_PENDING']], 202);
    }

    public function preview(Request $request, string $fileId, WorkspaceFileBusinessObject $files, AuditLogger $audit, FileStorageGuard $storageGuard)
    {
        return $this->serve($request, $fileId, $files, $audit, $storageGuard, true);
    }

    public function download(Request $request, string $fileId, WorkspaceFileBusinessObject $files, AuditLogger $audit, FileStorageGuard $storageGuard)
    {
        return $this->serve($request, $fileId, $files, $audit, $storageGuard, false);
    }

    private function serve(Request $request, string $fileId, WorkspaceFileBusinessObject $files, AuditLogger $audit, FileStorageGuard $storageGuard, bool $inline)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $record = $files->findAccessible($workspaceId, $fileId, (string) $request->user()->id, (string) $membership->role_key, true);
        if (!$record) return response()->json(['error' => ['code' => 'FILE_NOT_FOUND', 'message' => 'The requested file was not found.']], 404);
        if ($inline && !in_array($record->mime_type, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) abort(415, 'Only PDF and image files can be previewed inline.');
        try { $storageGuard->assertReady($record->storage_disk); }
        catch (Throwable $e) {
            Log::error('Workspace file storage is not configured safely.', ['workspace_id' => $workspaceId, 'storage_exception' => $e::class]);
            return response()->json(['error' => ['code' => 'FILE_STORAGE_UNAVAILABLE', 'message' => 'Secure file storage is not configured.']], 503);
        }
        $disk = Storage::disk($record->storage_disk);
        if (!$disk->exists($record->storage_path)) return response()->json(['error' => ['code' => 'FILE_NOT_FOUND', 'message' => 'The requested file was not found.']], 404);
        $files->recordAccess($inline ? 'WORKSPACE_FILE_PREVIEWED' : 'WORKSPACE_FILE_DOWNLOADED', $workspaceId, (string) $request->user()->id, $fileId, $audit);
        $headers = ['Content-Type' => $record->mime_type, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];
        if ($inline) { $headers['Content-Security-Policy'] = "sandbox; default-src 'none'"; return $disk->response($record->storage_path, $record->original_name, $headers, 'inline'); }
        return $disk->download($record->storage_path, $record->original_name, $headers);
    }
}
