<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\SalesReturnBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

class SalesReturnController extends Controller
{
    public function store(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit, SalesReturnBusinessObject $bo) { return $bo->store($request, $businessId, $transactionId, $businessAccess, $audit); }

    public function reverse(Request $request, string $businessId, string $returnId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit, SalesReturnBusinessObject $bo) { return $bo->reverse($request, $businessId, $returnId, $businessAccess, $audit); }

    public function index(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $businessAccess, SalesReturnBusinessObject $bo) { return $bo->index($request, $businessId, $transactionId, $businessAccess); }
}
