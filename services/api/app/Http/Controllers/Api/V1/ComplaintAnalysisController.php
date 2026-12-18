<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\ComplaintAnalysisWorkflowHandler;
use App\BusinessObjects\Features\F8ComplaintAnalysisBusinessObject;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
final class ComplaintAnalysisController extends Controller
{
    public function __construct(private readonly ComplaintAnalysisWorkflowHandler $handler) {}
    public function index(Request $r,string $businessId,F8ComplaintAnalysisBusinessObject $bo){return $this->handler->index($r,$businessId,$bo);}
    public function store(Request $r,string $businessId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit){return $this->handler->store($r,$businessId,$bo,$audit);}
    public function show(Request $r,string $businessId,string $caseId,F8ComplaintAnalysisBusinessObject $bo){return $this->handler->show($r,$businessId,$caseId,$bo);}
    public function update(Request $r,string $businessId,string $caseId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit){return $this->handler->update($r,$businessId,$caseId,$bo,$audit);}
    public function action(Request $r,string $businessId,string $caseId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit){return $this->handler->action($r,$businessId,$caseId,$bo,$audit);}
    public function dashboard(Request $r,string $businessId,F8ComplaintAnalysisBusinessObject $bo){return $this->handler->dashboard($r,$businessId,$bo);}
    public function importCsv(Request $r,string $businessId,F8ComplaintAnalysisBusinessObject $bo,AuditLogger $audit){return $this->handler->importCsv($r,$businessId,$bo,$audit);}
}
