<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\Features\F6ProductProfitabilityBusinessObject;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use App\Http\Workflows\Api\V1\ProductProfitabilityWorkflowHandler;
use App\Http\Controllers\Controller;

class ProductProfitabilityController extends Controller
{
    public function __construct(private readonly ProductProfitabilityWorkflowHandler $businessObject) {}

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access, F6ProductProfitabilityBusinessObject $bo)
    {
        return $this->businessObject->index($request, $businessId, $access, $bo);
    }
}
