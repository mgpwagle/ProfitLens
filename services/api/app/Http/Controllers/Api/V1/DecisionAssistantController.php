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

    public function ask(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:1000'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'conversation_id' => ['nullable', 'uuid'],
        ]);
        $from = $data['from'] ?? now()->subDays(29)->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        abort_if(now()->parse($from)->diffInDays(now()->parse($to)) > 365, 422, 'The reporting period cannot exceed 366 days.');

        $quotaState = DB::transaction(function () use ($workspaceId, $businessId, $userId): array {
            $entitlement = DB::table('workspace_feature_entitlements')->where('workspace_id', $workspaceId)
                ->where('feature_key', 'ai_business_decision_assistant')->where('enabled', true)
                ->where(fn ($q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', now()))
                ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', now()))
                ->lockForUpdate()->first();
            abort_unless($entitlement, 403, 'The AI Business Decision Assistant feature is not enabled.');
            $tier = strtoupper((string) ($entitlement->plan_tier ?? ''));
            abort_unless(in_array($tier, ['GROWTH', 'PRO'], true), 403, 'An active Growth or Pro F10 plan assignment is required.');
            abort_unless($entitlement->monthly_quota !== null && (int) $entitlement->monthly_quota > 0, 403, 'The Growth/Pro monthly F10 quota has not been configured for this workspace.');
            $quota = (int) $entitlement->monthly_quota;
            $used = (int) DB::table('f10_usage_events')->where('workspace_id', $workspaceId)
                ->where('feature_key', 'ai_business_decision_assistant')->where('created_at', '>=', now()->startOfMonth())->sum('units');
            abort_if($used >= $quota, 429, 'The monthly F10 question quota has been reached.');
            DB::table('f10_usage_events')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(), 'workspace_id' => $workspaceId,
                'business_id' => $businessId, 'user_id' => $userId,
                'feature_key' => 'ai_business_decision_assistant', 'event_type' => 'QUESTION',
                'units' => 1, 'created_at' => now(),
            ]);
            return ['tier' => $tier, 'quota' => $quota, 'used' => $used + 1];
        });

        $conversationId = $data['conversation_id'] ?? (string) \Illuminate\Support\Str::uuid();
        $question = trim($data['question']);
        if (isset($data['conversation_id'])) {
            $conversation = DB::table('f10_conversations')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $conversationId)->first();
            abort_if(! $conversation, 404);
        } else {
            DB::table('f10_conversations')->insert([
                'id' => $conversationId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'user_id' => $userId, 'title' => mb_substr($question, 0, 150), 'status' => 'OPEN',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $normalized = mb_strtolower($question);
        $answer = $this->answerDeterministically($normalized, $workspaceId, $businessId, $from, $to, $quotaState['tier']);
        $userMessageId = (string) \Illuminate\Support\Str::uuid();
        $assistantMessageId = (string) \Illuminate\Support\Str::uuid();
        DB::transaction(function () use ($workspaceId, $businessId, $userId, $conversationId, $question, $answer, $userMessageId, $assistantMessageId): void {
            DB::table('f10_messages')->insert([
                'id' => $userMessageId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'conversation_id' => $conversationId, 'user_id' => $userId, 'role' => 'USER',
                'content' => $question, 'created_at' => now(),
            ]);
            DB::table('f10_messages')->insert([
                'id' => $assistantMessageId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'conversation_id' => $conversationId, 'user_id' => null, 'role' => 'ASSISTANT',
                'content' => $answer['answer'], 'answer_status' => $answer['status'],
                'confidence' => $answer['confidence'], 'answer_payload' => json_encode($answer),
                'created_at' => now(),
            ]);
            foreach (($answer['suggested_actions'] ?? []) as $suggestion) {
                DB::table('f10_action_proposals')->insert([
                    'id' => (string) \Illuminate\Support\Str::uuid(), 'workspace_id' => $workspaceId,
                    'business_id' => $businessId, 'conversation_id' => $conversationId,
                    'message_id' => $assistantMessageId, 'user_id' => $userId,
                    'action_key' => $suggestion['action_key'], 'description' => $suggestion['description'],
                    'status' => 'PENDING', 'created_at' => now(),
                ]);
            }
            DB::table('f10_conversations')->where('id', $conversationId)->update(['updated_at' => now()]);
        });

        return response()->json(['data' => [
            'conversation_id' => $conversationId, 'message_id' => $assistantMessageId,
            'answer' => $answer, 'proposals' => DB::table('f10_action_proposals')->where('workspace_id', $workspaceId)->where('business_id', $businessId)->where('conversation_id', $conversationId)->where('message_id', $assistantMessageId)->get(), 'usage' => ['used' => $quotaState['used'], 'limit' => $quotaState['quota'], 'tier' => $quotaState['tier']],
        ]], 201);
    }

    private function answerDeterministically(string $question, string $workspaceId, string $businessId, string $from, string $to, string $tier): array
    {
        if (preg_match('/\\b(expense|expenses|spend|spending|costs)\\b/', $question)) {
            if (! app(FeatureEntitlementService::class)->allows($workspaceId, 'expense_leak_detector') || ! Schema::hasTable('f7_expenses')) {
                return $this->abstain('Expense records are unavailable or the Expense Leak Detector feature is not enabled.', $from, $to);
            }
            $rows = DB::table('f7_expenses')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                ->where('status', 'POSTED')->whereBetween('expense_date', [$from, $to])
                ->selectRaw('currency, COUNT(*) as record_count, SUM(amount) as total_amount')
                ->groupBy('currency')->get();
            if ($rows->isEmpty()) return $this->abstain('There are no posted expense records in the selected period.', $from, $to);
            if ($rows->count() > 1) return $this->abstain('Expenses use multiple currencies. I will not combine different currencies into one total.', $from, $to);
            $row = $rows->first();
            $amount = (string) \Brick\Math\BigDecimal::of((string) $row->total_amount)->toScale(2, \Brick\Math\RoundingMode::HALF_UP);
            $reference = 'f7_expenses:'.$businessId.':'.$from.':'.$to;
            return [
                'status' => 'ANSWERED', 'confidence' => 0.99,
                'answer' => 'Posted expenses total '.$row->currency.' '.$amount.' across '.$row->record_count.' records from '.$from.' to '.$to.'. This is a recorded-period total, not a cash-flow statement.',
                'facts' => [['name' => 'posted_expense_total', 'value' => $amount, 'currency' => $row->currency, 'record_count' => (int) $row->record_count]],
                'calculations' => [['name' => 'expense_total', 'formula' => 'SUM(f7_expenses.amount) grouped by currency where status=POSTED and expense_date is within the selected period', 'version' => 'f10-expense-sum-v1']],
                'citations' => [['source' => 'F7', 'table' => 'f7_expenses', 'reference' => $reference, 'business_id' => $businessId, 'period' => ['from' => $from, 'to' => $to], 'freshness' => 'CURRENT_AT_QUERY_TIME']],
                'confidence_reason' => 'Exact decimal database aggregation over posted, tenant-scoped records; no currency conversion.',
                'limitations' => ['Only posted expenses are included.', 'This does not establish whether expenses were paid.'],
                'suggested_actions' => [['action_key' => 'REVIEW_EXPENSES', 'description' => 'Review the posted expense records and category breakdown before making a cost decision.']],
            ];
        }

        if (preg_match('/\\b(complaint|complaints|customer issue|customer issues)\\b/', $question)) {
            if ($tier !== 'PRO') return $this->abstain('Complaint analytics is part of the Pro F10 allowance. Growth currently includes posted-expense questions.', $from, $to);
            if (! app(FeatureEntitlementService::class)->allows($workspaceId, 'customer_complaint_analysis') || ! Schema::hasTable('f8_complaint_cases')) {
                return $this->abstain('Complaint records are unavailable or the Customer Complaint Analysis feature is not enabled.', $from, $to);
            }
            $rows = DB::table('f8_complaint_cases')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                ->whereDate('occurred_at', '>=', $from)->whereDate('occurred_at', '<=', $to)
                ->selectRaw('status, COUNT(*) as record_count')->groupBy('status')->get();
            $count = (int) $rows->sum('record_count');
            if ($count === 0) return $this->abstain('There are no complaint records in the selected period.', $from, $to);
            $breakdown = $rows->map(fn ($row) => ['status' => $row->status, 'count' => (int) $row->record_count])->values()->all();
            return [
                'status' => 'ANSWERED', 'confidence' => 0.99,
                'answer' => 'There are '.$count.' recorded customer complaints from '.$from.' to '.$to.'. The status breakdown is included with the evidence.',
                'facts' => [['name' => 'complaint_count', 'value' => $count], ['name' => 'status_breakdown', 'value' => $breakdown]],
                'calculations' => [['name' => 'complaint_count', 'formula' => 'COUNT(f8_complaint_cases.id) grouped by status for occurred_at within the selected period', 'version' => 'f10-complaint-count-v1']],
                'citations' => [['source' => 'F8', 'table' => 'f8_complaint_cases', 'reference' => 'f8_complaint_cases:'.$businessId.':'.$from.':'.$to, 'business_id' => $businessId, 'period' => ['from' => $from, 'to' => $to], 'freshness' => 'CURRENT_AT_QUERY_TIME']],
                'confidence_reason' => 'Exact database count grouped by status over tenant-scoped complaint records.',
                'limitations' => ['This counts records; it does not infer customer sentiment or root cause.'],
                'suggested_actions' => [['action_key' => 'REVIEW_OPEN_COMPLAINTS', 'description' => 'Review open and high-severity complaint cases in the Customer Complaint Analysis workspace.']],
            ];
        }

        return $this->abstain('I can currently answer posted-expense totals and complaint counts only. I will not guess at sales, profit, cash flow, retention or staff productivity until those calculations have verified evidence adapters.', $from, $to);
    }

    private function abstain(string $reason, string $from, string $to): array
    {
        return [
            'status' => 'ABSTAINED', 'confidence' => 0.0, 'answer' => $reason,
            'facts' => [], 'calculations' => [], 'citations' => [],
            'confidence_reason' => 'No supported, sufficient evidence was available for this question.',
            'limitations' => ['No numeric answer or recommendation was generated.', 'Period: '.$from.' to '.$to],
            'suggested_actions' => [],
        ];
    }

    public function history(Request $request, string $businessId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access);
        $rows = DB::table('f10_conversations')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->orderByDesc('updated_at')->limit(50)->get();
        return response()->json(['data' => $rows]);
    }

    public function showConversation(Request $request, string $businessId, string $conversationId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access);
        $conversation = DB::table('f10_conversations')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $conversationId)->first();
        abort_if(! $conversation, 404);
        $messages = DB::table('f10_messages')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('conversation_id', $conversationId)
            // Multiple messages can share the same microsecond timestamp. Keep the
            // conversation sequence deterministic across MySQL and SQLite.
            ->orderBy('created_at')
            ->orderByRaw("CASE WHEN role = 'USER' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->get();
        return response()->json(['data' => ['conversation' => $conversation, 'messages' => $messages]]);
    }

    public function feedback(Request $request, string $businessId, string $messageId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $data = $request->validate([
            'rating' => ['required', 'in:HELPFUL,NOT_HELPFUL,REPORT_ISSUE'],
            'reason_code' => ['nullable', 'string', 'max:48'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $message = DB::table('f10_messages')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $messageId)->where('role', 'ASSISTANT')->first();
        abort_if(! $message, 404);
        DB::table('f10_feedback')->updateOrInsert(
            ['workspace_id' => $workspaceId, 'business_id' => $businessId, 'message_id' => $messageId, 'user_id' => $userId],
            ['id' => (string) \Illuminate\Support\Str::uuid(), 'rating' => $data['rating'],
             'reason_code' => $data['reason_code'] ?? null, 'comment' => $data['comment'] ?? null, 'created_at' => now()],
        );
        return response()->json(['data' => ['saved' => true]]);
    }

    public function decideProposal(Request $request, string $businessId, string $proposalId, WorkspaceBusinessAccess $access)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access);
        $data = $request->validate(['decision' => ['required', 'in:CONFIRMED,DISMISSED'], 'owner_note' => ['nullable', 'string', 'max:500']]);
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(in_array(strtoupper((string) $membership->role_key), ['OWNER', 'ADMIN'], true), 403, 'Only a business owner or administrator can confirm a suggested action.');
        $proposal = DB::table('f10_action_proposals')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $proposalId)->first();
        abort_if(! $proposal, 404);
        abort_unless($proposal->status === 'PENDING', 409, 'This suggestion has already been decided.');
        $updated = DB::table('f10_action_proposals')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $proposalId)->where('status', 'PENDING')->update([
                'status' => $data['decision'], 'owner_note' => $data['owner_note'] ?? null, 'decided_at' => now(),
            ]);
        abort_unless($updated === 1, 409, 'This suggestion has already been decided.');
        return response()->json(['data' => ['proposal_id' => $proposalId, 'status' => $data['decision'], 'executed' => false]]);
    }

    private function scope(Request $request, string $businessId, WorkspaceBusinessAccess $access): array
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        abort_unless(DB::table('businesses')->where('workspace_id', $workspaceId)->where('id', $businessId)->where('status', 'ACTIVE')->exists(), 404);
        return [$workspaceId, $userId];
    }

}
