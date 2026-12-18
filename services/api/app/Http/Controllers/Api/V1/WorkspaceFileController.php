<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\WorkspaceFileWorkflowBusinessObject;
use App\Http\Controllers\Controller;

use App\BusinessObjects\WorkspaceFileBusinessObject;
use App\Services\AuditLogger;
use App\Services\FileSafetyScanner;
use App\Services\FileStorageGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class WorkspaceFileController extends Controller
{
    public function __construct(private readonly WorkspaceFileWorkflowBusinessObject $businessObject) {}

    public function index(Request $request, WorkspaceFileBusinessObject $files)
    {
        return $this->businessObject->index($request, $files);
    }

    public function csvPreview(Request $request, string $fileId, WorkspaceFileBusinessObject $files)
    {
        return $this->businessObject->csvPreview($request, $fileId, $files);
    }

    public function store(Request $request, WorkspaceFileBusinessObject $files, AuditLogger $audit, FileSafetyScanner $scanner, FileStorageGuard $storageGuard)
    {
        return $this->businessObject->store($request, $files, $audit, $scanner, $storageGuard);
    }

    public function destroy(Request $request, string $fileId, WorkspaceFileBusinessObject $files, AuditLogger $audit)
    {
        return $this->businessObject->destroy($request, $fileId, $files, $audit);
    }

    public function preview(Request $request, string $fileId, WorkspaceFileBusinessObject $files, AuditLogger $audit, FileStorageGuard $storageGuard)
    {
        return $this->businessObject->preview($request, $fileId, $files, $audit, $storageGuard);
    }

    public function download(Request $request, string $fileId, WorkspaceFileBusinessObject $files, AuditLogger $audit, FileStorageGuard $storageGuard)
    {
        return $this->businessObject->download($request, $fileId, $files, $audit, $storageGuard);
    }
}
