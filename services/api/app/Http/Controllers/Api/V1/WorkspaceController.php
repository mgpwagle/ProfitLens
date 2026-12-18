<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\PlatformBusinessObject;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use App\BusinessObjects\Features\WorkspaceWorkflowBusinessObject;
use App\Http\Controllers\Controller;

class WorkspaceController extends Controller
{
    public function __construct(private readonly WorkspaceWorkflowBusinessObject $businessObject) {}

    public function store(Request $request,PlatformBusinessObject $bo,AuditLogger $audit)
    {
        return $this->businessObject->store($request, $bo, $audit);
    }
}
