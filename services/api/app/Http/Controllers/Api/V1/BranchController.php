<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\PlatformBusinessObject;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\BranchWorkflowHandler;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    public function __construct(private readonly BranchWorkflowHandler $handler) {}

    public function index(Request $request, PlatformBusinessObject $bo)
    {
        return $this->handler->index($request, $bo);
    }

    public function store(
        Request $request,
        PlatformBusinessObject $bo,
        WorkspaceBusinessAccess $access,
        AuditLogger $audit
    ) {
        return $this->handler->store($request, $bo, $access, $audit);
    }
}
