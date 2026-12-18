<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\GoodsReceiptBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

class GoodsReceiptController extends Controller
{
    public function store(Request $request, string $businessId, string $transactionId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit, GoodsReceiptBusinessObject $bo)
    {
        return $bo->store($request, $businessId, $transactionId, $businessAccess, $audit);
    }

    public function reverse(Request $request, string $businessId, string $receiptId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit, GoodsReceiptBusinessObject $bo)
    {
        return $bo->reverse($request, $businessId, $receiptId, $businessAccess, $audit);
    }

    public function movements(Request $request, string $businessId, WorkspaceBusinessAccess $businessAccess, GoodsReceiptBusinessObject $bo)
    {
        return $bo->movements($request, $businessId, $businessAccess);
    }

    public function stock(Request $request, string $businessId, WorkspaceBusinessAccess $businessAccess, GoodsReceiptBusinessObject $bo)
    {
        return $bo->stock($request, $businessId, $businessAccess);
    }
}
