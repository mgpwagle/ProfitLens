<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\BusinessPartyBusinessObject;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\BusinessPartyWorkflowHandler;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class BusinessPartyController extends Controller
{
    public function __construct(private readonly BusinessPartyWorkflowHandler $handler) {}

    public function suppliers(Request $request, string $businessId, WorkspaceBusinessAccess $access, BusinessPartyBusinessObject $bo)
    {
        return $this->handler->suppliers($request, $businessId, $access, $bo);
    }

    public function storeSupplier(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPartyBusinessObject $bo)
    {
        return $this->handler->storeSupplier($request, $businessId, $access, $audit, $bo);
    }

    public function customers(Request $request, string $businessId, WorkspaceBusinessAccess $access, BusinessPartyBusinessObject $bo)
    {
        return $this->handler->customers($request, $businessId, $access, $bo);
    }

    public function storeCustomer(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPartyBusinessObject $bo)
    {
        return $this->handler->storeCustomer($request, $businessId, $access, $audit, $bo);
    }
}
