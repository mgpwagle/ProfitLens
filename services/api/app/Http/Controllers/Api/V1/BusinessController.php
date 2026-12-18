<?php

namespace App\Http\Controllers\Api\V1;

use App\BusinessObjects\PlatformBusinessObject;
use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\BusinessWorkflowHandler;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class BusinessController extends Controller
{
    public function __construct(private readonly BusinessWorkflowHandler $handler) {}

    public function store(Request $request, PlatformBusinessObject $bo, AuditLogger $audit)
    {
        return $this->handler->store($request, $bo, $audit);
    }

    public function index(Request $request, PlatformBusinessObject $bo)
    {
        return $this->handler->index($request, $bo);
    }
}
