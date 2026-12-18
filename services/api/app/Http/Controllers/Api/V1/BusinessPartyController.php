<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\BusinessPartyBusinessObject;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use App\BusinessObjects\Features\BusinessPartyWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class BusinessPartyController extends Controller
{
    public function __construct(private readonly BusinessPartyWorkflowBusinessObject $businessObject) {}

    public function suppliers(Request $request,string $businessId,WorkspaceBusinessAccess $access,BusinessPartyBusinessObject $bo)
    {
        return $this->businessObject->suppliers($request, $businessId, $access, $bo);
    }

    public function storeSupplier(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,BusinessPartyBusinessObject $bo)
    {
        return $this->businessObject->storeSupplier($request, $businessId, $access, $audit, $bo);
    }

    public function customers(Request $request,string $businessId,WorkspaceBusinessAccess $access,BusinessPartyBusinessObject $bo)
    {
        return $this->businessObject->customers($request, $businessId, $access, $bo);
    }

    public function storeCustomer(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,BusinessPartyBusinessObject $bo)
    {
        return $this->businessObject->storeCustomer($request, $businessId, $access, $audit, $bo);
    }
}
