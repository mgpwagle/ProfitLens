<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UnitController extends Controller
{
    public function index(Request $request)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');

        return response()->json(['data' => DB::table('units')
            ->where('workspace_id', $workspaceId)
            ->orderBy('unit_code')
            ->get(['id', 'unit_code', 'display_name', 'dimension_key'])]);
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $request->merge([
            'unit_code' => strtoupper(trim((string) $request->input('unit_code'))),
            'display_name' => trim((string) $request->input('display_name')),
        ]);
        $data = $request->validate([
            'unit_code' => ['required', 'string', 'min:1', 'max:32', 'regex:/^[A-Z][A-Z0-9_-]*$/'],
            'display_name' => ['required', 'string', 'min:1', 'max:80'],
            'dimension_key' => ['required', 'string', 'in:COUNT,MASS,VOLUME,LENGTH,AREA,TIME,OTHER'],
        ]);

        $unitId = (string) Str::uuid();
        DB::transaction(function () use ($workspaceId, $unitId, $data, $request, $audit): void {
            $workspace = DB::table('workspaces')->where('id', $workspaceId)
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($workspace !== null, 403, 'Workspace access denied.');

            if (DB::table('units')->where('workspace_id', $workspaceId)->where('unit_code', $data['unit_code'])->exists()) {
                throw ValidationException::withMessages(['unit_code' => 'This unit code is already in use in this workspace.']);
            }

            DB::table('units')->insert([
                'id' => $unitId,
                'workspace_id' => $workspaceId,
                'unit_code' => $data['unit_code'],
                'display_name' => trim($data['display_name']),
                'dimension_key' => $data['dimension_key'],
                'created_by_user_id' => $request->user()->id,
                'created_at' => now(),
            ]);
            $audit->record('UNIT_CREATED', $workspaceId, $request->user()->id, [
                'unit_id' => $unitId,
                'unit_code' => $data['unit_code'],
                'dimension_key' => $data['dimension_key'],
            ]);
        });

        return response()->json(['data' => [
            'id' => $unitId,
            'unit_code' => $data['unit_code'],
            'display_name' => trim($data['display_name']),
            'dimension_key' => $data['dimension_key'],
        ]], 201);
    }
}
