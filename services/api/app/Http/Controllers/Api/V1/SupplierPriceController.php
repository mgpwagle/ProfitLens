<?php
namespace App\Http\Controllers\Api\V1;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\SupplierPriceWorkflowHandler;
use App\Services\WorkspaceBusinessAccess;
use App\BusinessObjects\Features\SupplierPriceBusinessObject;
use Illuminate\Http\Request;
final class SupplierPriceController extends Controller
{
    public function __construct(private readonly SupplierPriceWorkflowHandler $workflow) {}
    public function history(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,SupplierPriceBusinessObject $prices)
    { return $this->workflow->history($request,$businessId,$productId,$access,$prices); }
    public function store(Request $request,string $businessId,string $productId,WorkspaceBusinessAccess $access,SupplierPriceBusinessObject $prices)
    { return $this->workflow->store($request,$businessId,$productId,$access,$prices); }
}
