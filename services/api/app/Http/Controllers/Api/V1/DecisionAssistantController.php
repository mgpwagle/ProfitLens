<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\FeatureEntitlementService;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DecisionAssistantController extends Controller
{
    private const SOURCES = [
        'product_profitability_analysis' => [
            'label' => 'Product profitability',
            'table' => 'sales_fulfilments',
            'date_column' => 'fulfilled_date',
            'status_column' => 'status',
            'status_value' => 'POSTED',
            'id' => 'F6',
        ],
        'expense_leak_detector' => [
            'label' => 'Posted expenses',
            'table' => 'f7_expenses',
            'date_column' => 'expense_date',
            'status_column' => 'status',
            'status_value' => 'POSTED',
            'id' => 'F7',
        ],
        'customer_complaint_analysis' => [
            'label' => 'Customer complaints',
            'table' => 'f8_complaint_cases',
            'date_column' => 'occurred_at',
            'status_column' => null,
            'status_value' => null,
            'id' => 'F8',
        ],
    ];

    public function context(
        Request $request,
        string $businessId,
        WorkspaceBusinessAccess $access,
        FeatureEntitlementService $entitlements,
    ) {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows(
            $workspaceId,
            (string) $request->user()->id,
            (string) $membership->role_key,
            $businessId,
        ), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $to = $data['to'] ?? now()->toDateString();
        $from = $data['from'] ?? now()->subDays(29)->toDateString();
        abort_if(now()->parse($from)->diffInDays(now()->parse($to)) > 365, 422, 'The reporting period cannot exceed 366 days.');

        $sources = [];
        foreach (self::SOURCES as $featureKey => $source) {
            $enabled = $entitlements->allows($workspaceId, $featureKey);
            $tableExists = Schema::hasTable($source['table']);
            if (! $enabled) {
                $sources[] = [
                    'source' => $source['id'],
                    'key' => $featureKey,
                    'label' => $source['label'],
                    'status' => 'LOCKED',
                    'record_count' => null,
                    'period' => ['from' => $from, 'to' => $to],
                    'evidence' => [],
                ];
                continue;
            }

            if (! $tableExists) {
                $sources[] = [
                    'source' => $source['id'],
                    'key' => $featureKey,
                    'label' => $source['label'],
                    'status' => 'NEEDS_SETUP',
                    'record_count' => 0,
                    'period' => ['from' => $from, 'to' => $to],
                    'evidence' => [],
                ];
                continue;
            }

            $query = DB::table($source['table'])
                ->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)
                ->whereDate($source['date_column'], '>=', $from)
                ->whereDate($source['date_column'], '<=', $to);
            if ($source['status_column'] !== null) {
                $query->where($source['status_column'], $source['status_value']);
            }
            $count = (clone $query)->count();
            $evidence = [];
            if ($count > 0) {
                $evidence[] = [
                    'type' => 'AGGREGATE',
                    'source' => $source['id'],
                    'record_count' => $count,
                    'date_range' => ['from' => $from, 'to' => $to],
                    'reference' => $source['table'].':'.$businessId.':'.$from.':'.$to,
                ];
            }
            $sources[] = [
                'source' => $source['id'],
                'key' => $featureKey,
                'label' => $source['label'],
                'status' => $count > 0 ? 'AVAILABLE' : 'NOT_ENOUGH_DATA',
                'record_count' => $count,
                'period' => ['from' => $from, 'to' => $to],
                'evidence' => $evidence,
            ];
        }

        // F9 is intentionally excluded: it is parked and has not passed its acceptance gate.
        $sources[] = [
            'source' => 'F9',
            'key' => 'smart_purchasing_assistant',
            'label' => 'Smart purchasing',
            'status' => 'UNVERIFIED',
            'record_count' => null,
            'period' => ['from' => $from, 'to' => $to],
            'evidence' => [],
        ];

        $available = collect($sources)->where('status', 'AVAILABLE')->count();
        $ready = $available > 0;

        return response()->json(['data' => [
            'assistant' => 'AI Business Decision Assistant',
            'mode' => 'DETERMINISTIC_EVIDENCE_ONLY',
            'provider_generation' => 'DISABLED',
            'readiness' => $ready ? 'PARTIAL_DATA' : 'NEEDS_SETUP',
            'period' => ['from' => $from, 'to' => $to],
            'available_source_count' => $available,
            'sources' => $sources,
            'recommendations' => [],
            'limitations' => [
                'Only feature sources with active workspace entitlements are inspected.',
                'This endpoint returns evidence availability, not an AI-generated business recommendation.',
                'F9 is excluded until its independent acceptance gate passes.',
                'No business records are changed by this endpoint.',
            ],
        ]]);
    }
}
