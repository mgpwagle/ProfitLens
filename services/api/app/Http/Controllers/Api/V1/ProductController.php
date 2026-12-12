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
                'products.status', 'products.base_unit_id', 'products.category_id', 'units.unit_code as base_unit_code',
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

    public function categories(Request $request, string $businessId, WorkspaceBusinessAccess $businessAccess)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        return response()->json(['data' => DB::table('product_categories')
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->orderBy('name')->get(['id', 'name'])]);
    }

    public function storeCategory(Request $request, string $businessId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
        $data = $request->validate(['name' => ['required', 'string', 'min:1', 'max:120']]);
        $name = trim($data['name']);
        $normalized = mb_strtolower(preg_replace('/\\s+/u', ' ', $name) ?? $name);
        $id = (string) Str::uuid();
        try {
            DB::table('product_categories')->insert([
                'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'name' => $name, 'normalized_name' => $normalized, 'created_by_user_id' => $userId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $exception) {
            if ($exception->getCode() === '23000' || str_contains(strtolower($exception->getMessage()), 'duplicate') || str_contains(strtolower($exception->getMessage()), 'unique constraint')) {
                throw ValidationException::withMessages(['name' => 'A category with this name already exists.']);
            }
            throw $exception;
        }
        $audit->record('PRODUCT_CATEGORY_CREATED', $workspaceId, $userId, ['business_id' => $businessId, 'category_id' => $id]);
        return response()->json(['data' => ['id' => $id, 'name' => $name]], 201);
    }

    public function assignCategory(Request $request, string $businessId, string $productId, WorkspaceBusinessAccess $businessAccess, AuditLogger $audit)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($businessAccess->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
        $data = $request->validate([
            'category_id' => ['nullable', 'uuid', Rule::exists('product_categories', 'id')->where('workspace_id', $workspaceId)->where('business_id', $businessId)],
        ]);
        $product = DB::table('products')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $productId)->first();
        abort_if($product === null, 404);
        DB::table('products')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('id', $productId)->update(['category_id' => $data['category_id'] ?? null, 'updated_at' => now()]);
        $audit->record('PRODUCT_CATEGORY_ASSIGNED', $workspaceId, $userId, [
            'business_id' => $businessId, 'product_id' => $productId, 'category_id' => $data['category_id'] ?? null,
        ]);
        return response()->json(['data' => ['product_id' => $productId, 'category_id' => $data['category_id'] ?? null]]);
    }

    public function unitConversions(Request $request, string $businessId, string $productId, WorkspaceBusinessAccess $businessAccess)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(
            $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId),
            404
        );
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
        abort_unless(DB::table('products')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $productId)->exists(), 404);

        return response()->json(['data' => DB::table('product_unit_conversions')
            ->join('units as from_units', function ($join): void {
                $join->on('from_units.id', '=', 'product_unit_conversions.from_unit_id')
                    ->on('from_units.workspace_id', '=', 'product_unit_conversions.workspace_id');
            })
            ->join('units as to_units', function ($join): void {
                $join->on('to_units.id', '=', 'product_unit_conversions.to_unit_id')
                    ->on('to_units.workspace_id', '=', 'product_unit_conversions.workspace_id');
            })
            ->where('product_unit_conversions.workspace_id', $workspaceId)
            ->where('product_unit_conversions.business_id', $businessId)
            ->where('product_unit_conversions.product_id', $productId)
            ->where('product_unit_conversions.status', 'CONFIRMED')
            ->orderBy('product_unit_conversions.created_at')
            ->get([
                'product_unit_conversions.id',
                'product_unit_conversions.from_unit_id',
                'product_unit_conversions.to_unit_id',
                'product_unit_conversions.conversion_factor',
                'from_units.unit_code as from_unit_code',
                'to_units.unit_code as to_unit_code',
                'product_unit_conversions.confirmed_at',
            ])]);
    }

    public function storeUnitConversion(
        Request $request,
        string $businessId,
        string $productId,
        WorkspaceBusinessAccess $businessAccess,
        AuditLogger $audit
    ) {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(
            $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId),
            404
        );
        $data = $request->validate([
            'from_unit_id' => ['required', 'string', 'size:36', Rule::exists('units', 'id')->where('workspace_id', $workspaceId)],
            'to_unit_id' => ['required', 'string', 'size:36', Rule::exists('units', 'id')->where('workspace_id', $workspaceId)],
            'conversion_factor' => ['required', 'string', 'numeric', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\\.[0-9]{1,8})?$/', 'gt:0'],
        ]);
        abort_if($data['from_unit_id'] === $data['to_unit_id'], 422, 'A unit cannot be converted to itself.');

        $conversionId = (string) Str::uuid();
        DB::transaction(function () use ($workspaceId, $businessId, $productId, $conversionId, $data, $request, $audit): void {
            $workspace = DB::table('workspaces')->where('id', $workspaceId)
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($workspace !== null, 403, 'Workspace access denied.');
            $business = DB::table('businesses')->where('workspace_id', $workspaceId)
                ->where('id', $businessId)->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($business !== null, 404);
            abort_unless(DB::table('products')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $productId)->exists(), 404);

            $units = DB::table('units')->where('workspace_id', $workspaceId)
                ->whereIn('id', [$data['from_unit_id'], $data['to_unit_id']])->get(['id', 'dimension_key'])->keyBy('id');
            abort_unless($units->count() === 2, 422, 'Both units must belong to this workspace.');
            abort_unless(
                $units[$data['from_unit_id']]->dimension_key === $units[$data['to_unit_id']]->dimension_key,
                422,
                'Units must have the same measurement dimension.'
            );

            if (DB::table('product_unit_conversions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('product_id', $productId)
                ->where('from_unit_id', $data['from_unit_id'])->where('to_unit_id', $data['to_unit_id'])
                ->where('status', 'CONFIRMED')->exists()) {
                throw ValidationException::withMessages(['conversion_factor' => 'A confirmed conversion already exists. Revoke it before adding a replacement.']);
            }

            DB::table('product_unit_conversions')->insert([
                'id' => $conversionId,
                'workspace_id' => $workspaceId,
                'business_id' => $businessId,
                'product_id' => $productId,
                'from_unit_id' => $data['from_unit_id'],
                'to_unit_id' => $data['to_unit_id'],
                'conversion_factor' => (string) $data['conversion_factor'],
                'status' => 'CONFIRMED',
                'confirmed_by_user_id' => $request->user()->id,
                'confirmed_at' => now(),
                'created_at' => now(),
            ]);
            $audit->record('PRODUCT_UNIT_CONVERSION_CONFIRMED', $workspaceId, $request->user()->id, [
                'conversion_id' => $conversionId,
                'product_id' => $productId,
                'business_id' => $businessId,
            ]);
        });

        return response()->json(['data' => [
            'id' => $conversionId,
            'from_unit_id' => $data['from_unit_id'],
            'to_unit_id' => $data['to_unit_id'],
            'conversion_factor' => (string) $data['conversion_factor'],
            'status' => 'CONFIRMED',
        ]], 201);
    }

    public function revokeUnitConversion(
        Request $request,
        string $businessId,
        string $productId,
        string $conversionId,
        WorkspaceBusinessAccess $businessAccess,
        AuditLogger $audit
    ) {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(
            $businessAccess->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId),
            404
        );

        DB::transaction(function () use ($workspaceId, $businessId, $productId, $conversionId, $request, $audit): void {
            $workspace = DB::table('workspaces')->where('id', $workspaceId)
                ->where('status', 'ACTIVE')->lockForUpdate()->first();
            abort_unless($workspace !== null, 403, 'Workspace access denied.');
            abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
                ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
            $conversion = DB::table('product_unit_conversions')
                ->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)
                ->where('product_id', $productId)
                ->where('id', $conversionId)
                ->where('status', 'CONFIRMED')
                ->lockForUpdate()
                ->first();
            abort_unless($conversion !== null, 404);

            DB::table('product_unit_conversions')->where('workspace_id', $workspaceId)
                ->where('id', $conversionId)->where('status', 'CONFIRMED')->update([
                    'status' => 'REVOKED',
                    'revoked_by_user_id' => $request->user()->id,
                    'revoked_at' => now(),
                ]);
            $audit->record('PRODUCT_UNIT_CONVERSION_REVOKED', $workspaceId, $request->user()->id, [
                'conversion_id' => $conversionId,
                'product_id' => $productId,
                'business_id' => $businessId,
            ]);
        });

        return response()->json(['data' => ['id' => $conversionId, 'status' => 'REVOKED']]);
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
