<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F6ProductProfitabilityBusinessObject;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use App\BusinessObjects\Features\ProductProfitabilityWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class ProductProfitabilityController extends Controller
{
    public function __construct(private readonly ProductProfitabilityWorkflowBusinessObject $businessObject) {}

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access, F6ProductProfitabilityBusinessObject $bo)
    {
        return $this->businessObject->index($request, $businessId, $access, $bo);
    }
}
