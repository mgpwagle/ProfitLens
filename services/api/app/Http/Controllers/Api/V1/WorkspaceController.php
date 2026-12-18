<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\PlatformBusinessObject;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\WorkspaceWorkflowHandler;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class WorkspaceController extends Controller
{
    public function __construct(private readonly WorkspaceWorkflowHandler $handler) {}

    public function store(Request $request, PlatformBusinessObject $businessObject, AuditLogger $audit)
    {
        return $this->handler->store($request, $businessObject, $audit);
    }
}
