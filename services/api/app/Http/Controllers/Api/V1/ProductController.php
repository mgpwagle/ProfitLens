<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\ProductBusinessObject;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\BusinessObjects\Features\ProductWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class ProductController extends Controller
{
    public function __construct(private readonly ProductWorkflowBusinessObject $businessObject) {}

    public function index(Request $request,string $businessId,WorkspaceBusinessAccess $access,ProductBusinessObject $bo)
    {
        return $this->businessObject->index($request, $businessId, $access, $bo);
    }

    public function store(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo)
    {
        return $this->businessObject->store($request, $businessId, $access, $audit, $bo);
    }

    public function categories(Request $request,string $businessId,WorkspaceBusinessAccess $access,ProductBusinessObject $bo)
    {
        return $this->businessObject->categories($request, $businessId, $access, $bo);
    }

    public function storeCategory(Request $request,string $businessId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo)
    {
        return $this->businessObject->storeCategory($request, $businessId, $access, $audit, $bo);
    }

    public function assignCategory(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo)
    {
        return $this->businessObject->assignCategory($request, $businessId, $productId, $access, $audit, $bo);
    }

    public function unitConversions(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,ProductBusinessObject $bo)
    {
        return $this->businessObject->unitConversions($request, $businessId, $productId, $access, $bo);
    }

    public function storeUnitConversion(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo)
    {
        return $this->businessObject->storeUnitConversion($request, $businessId, $productId, $access, $audit, $bo);
    }

    public function revokeUnitConversion(Request $request,string $businessId,string $productId,string $conversionId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo)
    {
        return $this->businessObject->revokeUnitConversion($request, $businessId, $productId, $conversionId, $access, $audit, $bo);
    }

    public function addAlias(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,AuditLogger $audit,ProductBusinessObject $bo)
    {
        return $this->businessObject->addAlias($request, $businessId, $productId, $access, $audit, $bo);
    }
}
