<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\DocumentIntakeBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\CsvInvoiceParser;
use App\Services\DocumentExtractionService;
use App\Services\WorkspaceBusinessAccess;
use App\Services\XlsxInvoiceParser;
use Illuminate\Http\Request;

class DocumentIntakeController extends Controller
{
    public function __construct(private readonly DocumentIntakeBusinessObject $businessObject)
    {
    }

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        return $this->businessObject->index($request, $businessId, $access);
    }

    public function intake(Request $request, string $businessId, string $fileId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        return $this->businessObject->intake($request, $businessId, $fileId, $access, $audit);
    }

    public function extract(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access, DocumentExtractionService $extractor, CsvInvoiceParser $csvParser, XlsxInvoiceParser $xlsxParser, AuditLogger $audit)
    {
        return $this->businessObject->extract($request, $businessId, $documentId, $access, $extractor, $csvParser, $xlsxParser, $audit);
    }

    public function history(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access)
    {
        return $this->businessObject->history($request, $businessId, $documentId, $access);
    }

    public function show(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access)
    {
        return $this->businessObject->show($request, $businessId, $documentId, $access);
    }

    public function review(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        return $this->businessObject->review($request, $businessId, $documentId, $access, $audit);
    }

    public function approve(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        return $this->businessObject->approve($request, $businessId, $documentId, $access, $audit);
    }

    public function reject(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access, AuditLogger $audit)
    {
        return $this->businessObject->reject($request, $businessId, $documentId, $access, $audit);
    }

    public function transactions(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        return $this->businessObject->transactions($request, $businessId, $access);
    }

    public function revisions(Request $request, string $businessId, string $documentId, WorkspaceBusinessAccess $access)
    {
        return $this->businessObject->revisions($request, $businessId, $documentId, $access);
    }
}
