<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\BusinessObjects\Features\F6ProductProfitabilityBusinessObject;
use App\Services\WorkspaceBusinessAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;

class ProductProfitabilityController extends Controller
{
    public function index(Request $request, string $businessId, WorkspaceBusinessAccess $access, F6ProductProfitabilityBusinessObject $bo)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows($workspaceId, (string) $request->user()->id, (string) $membership->role_key, $businessId), 404);
        abort_unless($bo->activeBusiness($workspaceId, $businessId), 404);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'coverage_threshold' => ['nullable', 'numeric', 'min:0.01', 'max:1'],
        ]);
        $to = $data['to'] ?? now()->toDateString();
        $from = $data['from'] ?? now()->subDays(29)->toDateString();
        abort_if($to < $from, 422, 'The reporting end date must be on or after the start date.');
        abort_if(now()->parse($from)->diffInDays(now()->parse($to)) > 365, 422, 'The reporting period cannot exceed 366 days.');
        $threshold = BigDecimal::of((string) ($data['coverage_threshold'] ?? '0.95'));

        return response()->json(['data' => $bo->report($workspaceId, $businessId, $from, $to, $threshold)]);
    }
}
