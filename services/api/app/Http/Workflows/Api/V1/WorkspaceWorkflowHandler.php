<?php

namespace App\Http\Workflows\Api\V1;

use App\BusinessObjects\PlatformBusinessObject;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

final class WorkspaceWorkflowHandler
{
    public function store(Request $request, PlatformBusinessObject $businessObject, AuditLogger $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'base_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
        ]);

        $data['name'] = trim((string) $data['name']);
        $data['base_currency'] = strtoupper((string) $data['base_currency']);

        return response()->json([
            'data' => $businessObject->createWorkspace(
                (string) $request->user()->id,
                $data,
                $audit
            ),
        ], 201);
    }
}
