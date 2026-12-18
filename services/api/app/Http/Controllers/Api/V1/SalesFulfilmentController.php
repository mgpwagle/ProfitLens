<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\SalesFulfilmentBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

class SalesFulfilmentController extends Controller
{
    public function store(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit, SalesFulfilmentBusinessObject $bo) { return $bo->store($request, $businessId, $transactionId, $businessAccess, $audit); }

    public function reverse(Request $request, string $businessId, string $fulfilmentId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit, SalesFulfilmentBusinessObject $bo) { return $bo->reverse($request, $businessId, $fulfilmentId, $businessAccess, $audit); }
}
