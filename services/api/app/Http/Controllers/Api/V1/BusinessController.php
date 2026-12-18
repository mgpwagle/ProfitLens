<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Workflows\Api\V1\BusinessWorkflowHandler;
use Illuminate\Http\Request;

class BusinessController extends Controller
{
    public function __construct(private readonly BusinessWorkflowHandler $handler) {}

    public function store(Request $request)
    {
        return $this->handler->store($request);
    }

    public function index(Request $request)
    {
        return $this->handler->index($request);
    }
}
