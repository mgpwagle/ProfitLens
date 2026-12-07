<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkspaceController extends Controller
{
    public function store(Request $request, AuditLogger $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'base_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
        ]);

        $workspaceId = (string) Str::uuid();
        DB::transaction(function () use ($request, $data, $workspaceId, $audit): void {
            DB::table('workspaces')->insert([
                'id' => $workspaceId,
                'name' => trim($data['name']),
                'status' => 'ACTIVE',
                'base_currency' => $data['base_currency'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('workspace_memberships')->insert([
                'id' => (string) Str::uuid(),
                'workspace_id' => $workspaceId,
                'user_id' => $request->user()->id,
                'role_key' => 'OWNER',
                'status' => 'ACTIVE',
                'created_at' => now(),
            ]);

            $audit->record('WORKSPACE_CREATED', $workspaceId, $request->user()->id);
        });

        return response()->json(['data' => [
            'workspace_id' => $workspaceId,
            'name' => trim($data['name']),
            'base_currency' => $data['base_currency'],
            'role' => 'OWNER',
        ]], 201);
    }
}
