<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F8ComplaintAnalysisBusinessObject;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use App\BusinessObjects\Features\ComplaintAnalysisWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class ComplaintAnalysisController extends Controller
{
    public function __construct(private readonly ComplaintAnalysisWorkflowBusinessObject $businessObject) {}

    public function index(Request $request,string $businessId,F8ComplaintAnalysisBusinessObject $bo)
    {
        return $this->businessObject->index($request, $businessId, $bo);
    }

    public function store(Request $request,string $businessId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit)
    {
        return $this->businessObject->store($request, $businessId, $bo, $audit);
    }

    public function show(Request $request,string $businessId,string $caseId,F8ComplaintAnalysisBusinessObject $bo)
    {
        return $this->businessObject->show($request, $businessId, $caseId, $bo);
    }

    public function update(Request $request,string $businessId,string $caseId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit)
    {
        return $this->businessObject->update($request, $businessId, $caseId, $bo, $audit);
    }

    public function action(Request $request,string $businessId,string $caseId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit)
    {
        return $this->businessObject->action($request, $businessId, $caseId, $bo, $audit);
    }

    public function dashboard(Request $request,string $businessId,F8ComplaintAnalysisBusinessObject $bo)
    {
        return $this->businessObject->dashboard($request, $businessId, $bo);
    }

    public function importCsv(Request $request,string $businessId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit)
    {
        return $this->businessObject->importCsv($request, $businessId, $bo, $audit);
    }
}
