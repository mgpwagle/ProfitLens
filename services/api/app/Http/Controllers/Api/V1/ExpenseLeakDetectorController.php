<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F7ExpenseLeakWorkflowBusinessObject;
use App\Http\Controllers\Controller;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use App\BusinessObjects\Features\F7ExpenseLeakBusinessObject;

class ExpenseLeakDetectorController extends Controller
{
    public function __construct(private readonly F7ExpenseLeakWorkflowBusinessObject $businessObject)
    {
    }

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access, F7ExpenseLeakBusinessObject $bo)
    {
        return $this->businessObject->index($request, $businessId, $access, $bo);
    }

    public function store(Request $request, string $businessId, WorkspaceBusinessAccess $access, F7ExpenseLeakBusinessObject $bo)
    {
        return $this->businessObject->store($request, $businessId, $access, $bo);
    }

    public function importCsv(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        return $this->businessObject->importCsv($request, $businessId, $access, $audit, $bo);
    }

    public function dashboard(Request $request, string $businessId, WorkspaceBusinessAccess $access, F7ExpenseLeakBusinessObject $bo)
    {
        return $this->businessObject->dashboard($request, $businessId, $access, $bo);
    }

    public function alertAction(Request $request, string $businessId, string $alertKey, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        return $this->businessObject->alertAction($request, $businessId, $alertKey, $access, $audit, $bo);
    }

    public function post(Request $request, string $businessId, string $expenseId, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        return $this->businessObject->post($request, $businessId, $expenseId, $access, $audit, $bo);
    }

    public function reverse(Request $request, string $businessId, string $expenseId, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        return $this->businessObject->reverse($request, $businessId, $expenseId, $access, $audit, $bo);
    }

    public function correct(Request $request, string $businessId, string $expenseId, WorkspaceBusinessAccess $access, AuditLogger $audit, F7ExpenseLeakBusinessObject $bo)
    {
        return $this->businessObject->correct($request, $businessId, $expenseId, $access, $audit, $bo);
    }
}
