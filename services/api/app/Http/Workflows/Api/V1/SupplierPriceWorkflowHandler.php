<?php

namespace App\Http\Workflows\Api\V1;

use App\BusinessObjects\Features\SupplierPriceBusinessObject;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

final class SupplierPriceWorkflowHandler
{
    public function history(Request $request, string $businessId, string $productId, WorkspaceBusinessAccess $access, SupplierPriceBusinessObject $prices)
    {
        return $prices->history($request, $businessId, $productId, $access);
    }

    public function store(Request $request, string $businessId, string $productId, WorkspaceBusinessAccess $access, AuditLogger $audit, SupplierPriceBusinessObject $prices)
    {
        return $prices->store($request, $businessId, $productId, $access, $audit);
    }
}
