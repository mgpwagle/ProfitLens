<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $businessAccess)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(
            $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId),
            404
        );

        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $products = DB::table('products')
            ->join('units', function ($join): void {
                $join->on('units.id', '=', 'products.base_unit_id')
                    ->on('units.workspace_id', '=', 'products.workspace_id');
            })
            ->where('products.workspace_id', $workspaceId)
            ->where('products.business_id', $businessId)
            ->orderBy('products.name')
            ->limit(500)
            ->get([
                'products.id', 'products.sku', 'products.name', 'products.normalized_name',
                'products.status', 'products.base_unit_id', 'units.unit_code as base_unit_code',
            ]);

        return response()->json(['data' => $products]);
    }

    public function store(Request $request, string $businessId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(
            $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId),
            404
        );

        $request->merge([
            'sku' => $request->filled('sku') ? strtoupper(trim((string) $request->input('sku'))) : null,
            'name' => trim((string) $request->input('name')),
        ]);
        $data = $request->validate([
            'sku' => [
                'nullable', 'string', 'max:80', 'regex:/^[A-Z0-9][A-Z0-9._-]*$/',
                Rule::unique('products', 'sku')->where('workspace_id', $workspaceId)->where('business_id', $businessId),
            ],
            'name' => ['required', 'string', 'min:1', 'max:200'],
            'base_unit_id' => [
                'required', 'string', 'size:36',
                Rule::exists('units', 'id')->where('workspace_id', $workspaceId),
            ],
        ]);

        $productId = (string) Str::uuid();
        $normalizedName = mb_strtolower(preg_replace('/\s+/u', ' ', trim($data['name'])) ?? trim($data['name']));
        DB::transaction(function () use ($workspaceId, $businessId, $productId, $normalizedName, $data, $request, $audit): void {
            $workspace = DB::table('workspaces')->where('id', $workspaceId)
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($workspace !== null, 403, 'Workspace access denied.');

            $business = DB::table('businesses')->where('workspace_id', $workspaceId)
                ->where('id', $businessId)->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($business !== null, 404);

            $unitExists = DB::table('units')->where('workspace_id', $workspaceId)
                ->where('id', $data['base_unit_id'])->exists();
            abort_unless($unitExists, 422, 'The base unit is not available in this workspace.');

            if ($data['sku'] !== null && DB::table('products')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('sku', $data['sku'])->exists()) {
                throw ValidationException::withMessages(['sku' => 'This SKU is already in use in this business.']);
            }

            DB::table('products')->insert([
                'id' => $productId,
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                'sku' => $data['sku'],
                'name' => trim($data['name']),
                'normalized_name' => $normalizedName,
                'base_unit_id' => $data['base_unit_id'],
                'status' => 'ACTIVE',
                'created_by_user_id' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $audit->record('PRODUCT_CREATED', $workspaceId, $request->user()->id, [
                'product_id' => $productId,
                'business_id' => $businessId,
                'sku' => $data['sku'],
            ]);
        });

        return response()->json(['data' => [
            'id' => $productId,
            'sku' => $data['sku'],
            'name' => trim($data['name']),
            'normalized_name' => $normalizedName,
            'base_unit_id' => $data['base_unit_id'],
            'status' => 'ACTIVE',
        ]], 201);
    }

    public function addAlias(Request $request, string $businessId, string $productId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(
            $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId),
            404
        );

        $request->merge(['alias' => trim((string) $request->input('alias'))]);
        $data = $request->validate(['alias' => ['required', 'string', 'min:1', 'max:200']]);
        $alias = trim($data['alias']);
        $normalizedAlias = mb_strtolower(preg_replace('/\s+/u', ' ', $alias) ?? $alias);
        $aliasId = (string) Str::uuid();

        DB::transaction(function () use ($workspaceId, $businessId, $productId, $aliasId, $alias, $normalizedAlias, $request, $audit): void {
            $workspace = DB::table('workspaces')->where('id', $workspaceId)
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($workspace !== null, 403, 'Workspace access denied.');

            $business = DB::table('businesses')->where('workspace_id', $workspaceId)
                ->where('id', $businessId)->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($business !== null, 404);
            $productExists = DB::table('products')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $productId)->exists();
            abort_unless($productExists, 404);

            if (DB::table('product_aliases')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('normalized_alias', $normalizedAlias)->exists()) {
                throw ValidationException::withMessages(['alias' => 'This alias is already mapped in this business.']);
            }

            DB::table('product_aliases')->insert([
                'id' => $aliasId,
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                'product_id' => $productId,
                'alias' => $alias,
                'normalized_alias' => $normalizedAlias,
                'source_type' => 'MANUAL',
                'created_by_user_id' => $request->user()->id,
                'created_at' => now(),
            ]);
            $audit->record('PRODUCT_ALIAS_CREATED', $workspaceId, $request->user()->id, [
                'alias_id' => $aliasId,
                'product_id' => $productId,
                'business_id' => $businessId,
            ]);
        });

        return response()->json(['data' => [
            'id' => $aliasId,
            'product_id' => $productId,
            'alias' => $alias,
            'normalized_alias' => $normalizedAlias,
        ]], 201);
    }
}
