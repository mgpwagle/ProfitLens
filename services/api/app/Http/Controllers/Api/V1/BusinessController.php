<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\PlatformBusinessObject;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use App\BusinessObjects\Features\BusinessWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class BusinessController extends Controller
{
    public function __construct(private readonly BusinessWorkflowBusinessObject $businessObject) {}

    public function store(Request $request,PlatformBusinessObject $bo,AuditLogger $audit)
    {
        return $this->businessObject->store($request, $bo, $audit);
    }

    public function index(Request $request,PlatformBusinessObject $bo)
    {
        return $this->businessObject->index($request, $bo);
    }
}
