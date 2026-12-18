<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\BusinessPaymentBusinessObject;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

class BusinessPaymentController extends Controller
{
    public function store(Request $request, string $businessId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPaymentBusinessObject $bo)
    {
        return $bo->store($request, $businessId, $access, $audit);
    }

    public function allocate(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPaymentBusinessObject $bo)
    {
        return $bo->allocate($request, $businessId, $paymentId, $access, $audit);
    }

    public function applyCreditNote(Request $request, string $businessId, string $returnId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPaymentBusinessObject $bo)
    {
        return $bo->applyCreditNote($request, $businessId, $returnId, $access, $audit);
    }

    public function reverseCreditNoteApplication(Request $request, string $businessId, string $allocationId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPaymentBusinessObject $bo)
    {
        return $bo->reverseCreditNoteApplication($request, $businessId, $allocationId, $access, $audit);
    }

    public function reconcile(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPaymentBusinessObject $bo)
    {
        return $bo->reconcile($request, $businessId, $paymentId, $access, $audit);
    }

    public function unreconcile(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPaymentBusinessObject $bo)
    {
        return $bo->unreconcile($request, $businessId, $paymentId, $access, $audit);
    }

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access, BusinessPaymentBusinessObject $bo)
    {
        return $bo->index($request, $businessId, $access);
    }

    public function balances(Request $request, string $businessId, WorkspaceBusinessAccess $access, BusinessPaymentBusinessObject $bo)
    {
        return $bo->balances($request, $businessId, $access);
    }

    public function reverse(Request $request, string $businessId, string $paymentId, WorkspaceBusinessAccess $access, AuditLogger $audit, BusinessPaymentBusinessObject $bo)
    {
        return $bo->reverse($request, $businessId, $paymentId, $access, $audit);
    }
}
