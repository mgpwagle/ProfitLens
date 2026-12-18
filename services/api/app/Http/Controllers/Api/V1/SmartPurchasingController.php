<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F9SmartPurchasingWorkflowBusinessObject;
use App\Http\Controllers\Controller;

use App\BusinessObjects\Features\F9SmartPurchasingBusinessObject;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SmartPurchasingController extends Controller
{
    public function __construct(private readonly F9SmartPurchasingWorkflowBusinessObject $businessObject) {}

    public function settings(Request $request,string $businessId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->settings($request, $businessId, $access, $bo);
    }

    public function updateSettings(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->updateSettings($request, $businessId, $access, $audit, $bo);
    }

    public function index(Request $request,string $businessId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->index($request, $businessId, $access, $bo);
    }

    public function storeItem(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->storeItem($request, $businessId, $access, $audit, $bo);
    }

    public function storeDemand(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->storeDemand($request, $businessId, $itemId, $access, $audit, $bo);
    }

    public function storeStock(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->storeStock($request, $businessId, $itemId, $access, $audit, $bo);
    }

    public function storeInbound(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->storeInbound($request, $businessId, $itemId, $access, $audit, $bo);
    }

    public function storeSupplierConstraint(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->storeSupplierConstraint($request, $businessId, $itemId, $access, $audit, $bo);
    }

    public function importCsv(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->importCsv($request, $businessId, $access, $audit, $bo);
    }

    public function recommendation(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->recommendation($request, $businessId, $itemId, $access, $bo);
    }

    public function generateRecommendation(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->generateRecommendation($request, $businessId, $itemId, $access, $bo);
    }

    public function recommendationHistory(Request $request,string $businessId,string $itemId,WorkspaceBusinessAccess $access,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->recommendationHistory($request, $businessId, $itemId, $access, $bo);
    }

    public function recordDecision(Request $request,string $businessId,string $itemId,string $snapshotId,WorkspaceBusinessAccess $access,AuditLogger $audit,F9SmartPurchasingBusinessObject $bo)
    {
        return $this->businessObject->recordDecision($request, $businessId, $itemId, $snapshotId, $access, $audit, $bo);
    }
}
