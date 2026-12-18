<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\PlatformBusinessObject;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use App\BusinessObjects\Features\BranchWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class BranchController extends Controller
{
    public function __construct(private readonly BranchWorkflowBusinessObject $businessObject) {}

    public function index(Request $request,PlatformBusinessObject $bo)
    {
        return $this->businessObject->index($request, $bo);
    }

    public function store(Request $request,PlatformBusinessObject $bo,WorkspaceBusinessAccess $access,AuditLogger $audit)
    {
        return $this->businessObject->store($request, $bo, $access, $audit);
    }
}
