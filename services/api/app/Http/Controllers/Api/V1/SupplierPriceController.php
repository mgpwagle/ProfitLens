<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\SupplierPriceBusinessObject;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use App\BusinessObjects\Features\SupplierPriceWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class SupplierPriceController extends Controller
{
    public function __construct(private readonly SupplierPriceWorkflowBusinessObject $businessObject) {}

    public function history(Request $request, string $businessId, string $productId, WorkspaceBusinessAccess $access, SupplierPriceBusinessObject $prices)
    {
        return $this->businessObject->history($request, $businessId, $productId, $access, $prices);
    }

    public function store(Request $request, string $businessId, string $productId, WorkspaceBusinessAccess $access, AuditLogger $audit, SupplierPriceBusinessObject $prices)
    {
        return $this->businessObject->store($request, $businessId, $productId, $access, $audit, $prices);
    }
}
