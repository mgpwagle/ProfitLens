<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class WorkspaceFileController extends Controller
{
    public function store(Request $request, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480', 'mimes:pdf,jpg,jpeg,png,webp,csv,xlsx'],
            'business_id' => [
                'nullable',
                'uuid',
                Rule::exists('businesses', 'id')->where('workspace_id', $workspaceId),
            ],
        ]);

        $file = $data['file'];
        $extension = strtolower((string) $file->guessExtension());
        $fileId = (string) Str::uuid();
        $storagePath = 'workspaces/'.$workspaceId.'/files/'.$fileId.'.'.$extension;
        $stored = Storage::disk('private')->putFileAs(
            'workspaces/'.$workspaceId.'/files',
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

        DB::table('workspace_files')->insert([
            'id' => $fileId,
            'workspace_id' => $workspaceId,
            'business_id' => $data['business_id'] ?? null,
            'created_by_user_id' => $request->user()->id,
            'original_name' => $originalName,
            'storage_disk' => 'private',
            'storage_path' => $storagePath,
            'mime_type' => $mimeType,
            'file_size_bytes' => $size,
            'sha256' => $sha256,
            'status' => 'AVAILABLE',
            'created_at' => now(),
        ]);

        $audit->record('WORKSPACE_FILE_UPLOADED', $workspaceId, $request->user()->id, [
            'file_id' => $fileId,
            'file_size_bytes' => $size,
            'mime_type' => $mimeType,
        ]);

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

    public function download(Request $request, string $fileId, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $record = DB::table('workspace_files')
            ->where('workspace_id', $workspaceId)
            ->where('id', $fileId)
            ->whereNull('deleted_at')
            ->where('status', 'AVAILABLE')
            ->first();

        if (! $record || ! Storage::disk('private')->exists($record->storage_path)) {
            return response()->json(['error' => [
                'code' => 'FILE_NOT_FOUND',
                'message' => 'The requested file was not found.',
            ]], 404);
        }

        $audit->record('WORKSPACE_FILE_DOWNLOADED', $workspaceId, $request->user()->id, [
            'file_id' => $fileId,
        ]);

        return Storage::disk('private')->download($record->storage_path, $record->original_name, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
