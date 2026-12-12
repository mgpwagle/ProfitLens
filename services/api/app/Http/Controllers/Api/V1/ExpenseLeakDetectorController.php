<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ExpenseLeakDetectorController extends Controller
{
    private const CATEGORIES = [
        'RENT_PREMISES', 'UTILITIES', 'PAYROLL_STAFF', 'TRANSPORT_DELIVERY',
        'REPAIRS_MAINTENANCE', 'MARKETING_ADVERTISING', 'SOFTWARE_SUBSCRIPTIONS',
        'PROFESSIONAL_FEES', 'BANK_PAYMENT_CHARGES', 'OFFICE_ADMINISTRATION',
        'PACKAGING_CONSUMABLES', 'INSURANCE_LICENCES', 'TAXES_STATUTORY_FEES', 'OTHER',
    ];

    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'category' => ['nullable', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'vendor' => ['nullable', 'string', 'max:200'],
        ]);
        $query = DB::table('f7_expenses')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('status', 'POSTED');
        if (! empty($data['from'])) $query->whereDate('expense_date', '>=', $data['from']);
        if (! empty($data['to'])) $query->whereDate('expense_date', '<=', $data['to']);
        if (! empty($data['category'])) $query->where('category', $data['category']);
        if (! empty($data['vendor'])) $query->where('vendor_normalized', mb_strtolower(trim($data['vendor'])));
        $expenses = $query->orderByDesc('expense_date')->orderByDesc('created_at')->limit(500)->get();

        return response()->json(['data' => [
            'expenses' => $expenses,
            'count' => $expenses->count(),
            'total' => number_format((float) $expenses->sum('amount'), 2, '.', ''),
            'categories' => self::CATEGORIES,
            'currency' => $expenses->pluck('currency')->unique()->count() === 1 ? $expenses->first()->currency : null,
            'readiness' => $expenses->isEmpty() ? 'NOT_ENOUGH_DATA' : 'AVAILABLE',
        ]]);
    }

    public function store(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'vendor_name' => ['nullable', 'string', 'max:200'],
            'category' => ['required', 'string', 'in:'.implode(',', self::CATEGORIES)],
            'description' => ['nullable', 'string', 'max:500'],
            'expense_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'currency' => ['required', 'string', 'size:3'],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $id = (string) Str::uuid();
        DB::table('f7_expenses')->insert([
            'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
            'vendor_name' => filled($data['vendor_name'] ?? null) ? trim($data['vendor_name']) : null,
            'vendor_normalized' => filled($data['vendor_name'] ?? null) ? mb_strtolower(trim($data['vendor_name'])) : null,
            'category' => $data['category'], 'description' => $data['description'] ?? null,
            'expense_date' => $data['expense_date'], 'amount' => $data['amount'],
            'currency' => strtoupper($data['currency']), 'reference' => $data['reference'] ?? null,
            'status' => 'POSTED', 'source_type' => 'MANUAL', 'created_by_user_id' => $userId,
            'created_at' => now(),
        ]);

        return response()->json(['data' => DB::table('f7_expenses')->where('id', $id)->first()], 201);
    }

    private function scope(Request $request, string $businessId, WorkspaceBusinessAccess $access): array
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        $userId = (string) $request->user()->id;
        abort_unless($access->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        return [$workspaceId, $userId];
    }
}
