<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\SupplierPriceWorkflowHandler;
use Illuminate\Http\Request;

final class SupplierPriceIntelligenceController extends Controller
{
    public function __construct(private readonly SupplierPriceWorkflowHandler $workflow) {}

    public function dashboard(Request $request,string $businessId)
    {
        return $this->workflow->dashboard($request,$businessId);
    }

    public function action(Request $request,string $businessId)
    {
        return $this->workflow->action($request,$businessId);
    }
}
