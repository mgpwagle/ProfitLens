<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F1ProfitLeakageWorkflowBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\BusinessObjects\Features\F1ProfitLeakageBusinessObject;
use Illuminate\Http\Request;

class ProfitLeakageController extends Controller
{
    public function __construct(private readonly F1ProfitLeakageWorkflowBusinessObject $businessObject)
    {
    }

    public function index(Request $request, string $businessId, F1ProfitLeakageBusinessObject $bo)
    {
        return $this->businessObject->index($request, $businessId, $bo);
    }

    public function store(Request $request, string $businessId, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        return $this->businessObject->store($request, $businessId, $audit, $bo);
    }

    public function importCsv(Request $request, string $businessId, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        return $this->businessObject->importCsv($request, $businessId, $audit, $bo);
    }

    public function importXlsx(Request $request, string $businessId, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        return $this->businessObject->importXlsx($request, $businessId, $audit, $bo);
    }

    public function settings(Request $request, string $businessId, F1ProfitLeakageBusinessObject $bo)
    {
        return $this->businessObject->settings($request, $businessId, $bo);
    }

    public function updateSettings(Request $request, string $businessId, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        return $this->businessObject->updateSettings($request, $businessId, $audit, $bo);
    }

    public function dashboard(Request $request, string $businessId, F1ProfitLeakageBusinessObject $bo)
    {
        return $this->businessObject->dashboard($request, $businessId, $bo);
    }

    public function history(Request $request, string $businessId, string $alertKey, F1ProfitLeakageBusinessObject $bo)
    {
        return $this->businessObject->history($request, $businessId, $alertKey, $bo);
    }

    public function action(Request $request, string $businessId, string $alertKey, AuditLogger $audit, F1ProfitLeakageBusinessObject $bo)
    {
        return $this->businessObject->action($request, $businessId, $alertKey, $audit, $bo);
    }
}
