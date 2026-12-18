<?php

namespace App\BusinessObjects\Features;

use App\Http\Controllers\Controller;
use App\BusinessObjects\Features\F10DecisionAssistantBusinessObject;
use App\Services\FeatureEntitlementService;
use App\Services\WorkspaceBusinessAccess;
use Illuminate\Http\Request;

class F10DecisionAssistantWorkflowBusinessObject extends Controller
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

    public function context(Request $request, string $businessId, WorkspaceBusinessAccess $access, FeatureEntitlementService $entitlements, F10DecisionAssistantBusinessObject $bo)
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows(
            $workspaceId,
            (string) $request->user()->id,
            (string) $membership->role_key,
            $businessId,
        ), 404);
        abort_unless($bo->activeBusiness($workspaceId, $businessId), 404);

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
            $tableExists = $bo->tableExists($source['table']);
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

            $count = $bo->sourceCount($source['table'], $workspaceId, $businessId, $source['date_column'], $from, $to, $source['status_column'], $source['status_value']);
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

    public function ask(Request $request, string $businessId, WorkspaceBusinessAccess $access, FeatureEntitlementService $entitlements, F10DecisionAssistantBusinessObject $bo)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access, $bo);
        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:1000'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'conversation_id' => ['nullable', 'uuid'],
        ]);
        $from = $data['from'] ?? now()->subDays(29)->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        abort_if(now()->parse($from)->diffInDays(now()->parse($to)) > 365, 422, 'The reporting period cannot exceed 366 days.');

        $quotaState = $bo->reserveQuota($workspaceId, $businessId, $userId);
        abort_unless(
            $quotaState['allowed'] ?? false,
            (int) ($quotaState['http_status'] ?? 403),
            (string) ($quotaState['message'] ?? 'F10 quota is unavailable.'),
        );

        $conversationId = $data['conversation_id'] ?? (string) \Illuminate\Support\Str::uuid();
        $question = trim($data['question']);
        if (isset($data['conversation_id'])) {
            $conversation = $bo->conversation($workspaceId, $businessId, $conversationId);
            abort_if(! $conversation, 404);
        } else {
            $bo->createConversation($workspaceId, $businessId, $userId, $conversationId, $question);
        }

        $normalized = mb_strtolower($question);
        $answer = $bo->answerDeterministically($normalized, $workspaceId, $businessId, $from, $to, $quotaState['tier'], $entitlements);
        $userMessageId = (string) \Illuminate\Support\Str::uuid();
        $assistantMessageId = (string) \Illuminate\Support\Str::uuid();
        $bo->persistAnswer($workspaceId, $businessId, $userId, $conversationId, $question, $answer, $userMessageId, $assistantMessageId);

        return response()->json(['data' => [
            'conversation_id' => $conversationId, 'message_id' => $assistantMessageId,
            'answer' => $answer, 'proposals' => $bo->proposalsForMessage($workspaceId, $businessId, $conversationId, $assistantMessageId), 'usage' => ['used' => $quotaState['used'], 'limit' => $quotaState['quota'], 'tier' => $quotaState['tier']],
        ]], 201);
    }

    public function history(Request $request, string $businessId, WorkspaceBusinessAccess $access, F10DecisionAssistantBusinessObject $bo)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access, $bo);
        $rows = $bo->history($workspaceId, $businessId);
        return response()->json(['data' => $rows]);
    }

    public function showConversation(Request $request, string $businessId, string $conversationId, WorkspaceBusinessAccess $access, F10DecisionAssistantBusinessObject $bo)
    {
        [$workspaceId] = $this->scope($request, $businessId, $access, $bo);
        $conversation = $bo->conversation($workspaceId, $businessId, $conversationId);
        abort_if(! $conversation, 404);
        $messages = $bo->messages($workspaceId, $businessId, $conversationId);
        return response()->json(['data' => ['conversation' => $conversation, 'messages' => $messages]]);
    }

    public function feedback(Request $request, string $businessId, string $messageId, WorkspaceBusinessAccess $access, F10DecisionAssistantBusinessObject $bo)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access, $bo);
        $data = $request->validate([
            'rating' => ['required', 'in:HELPFUL,NOT_HELPFUL,REPORT_ISSUE'],
            'reason_code' => ['nullable', 'string', 'max:48'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $message = $bo->assistantMessage($workspaceId, $businessId, $messageId);
        abort_if(! $message, 404);
        $bo->saveFeedback($workspaceId, $businessId, $messageId, $userId, $data);
        return response()->json(['data' => ['saved' => true]]);
    }

    public function decideProposal(Request $request, string $businessId, string $proposalId, WorkspaceBusinessAccess $access, F10DecisionAssistantBusinessObject $bo)
    {
        [$workspaceId, $userId] = $this->scope($request, $businessId, $access, $bo);
        $data = $request->validate(['decision' => ['required', 'in:CONFIRMED,DISMISSED'], 'owner_note' => ['nullable', 'string', 'max:500']]);
        $membership = $request->attributes->get('workspace_membership');
        abort_unless(in_array(strtoupper((string) $membership->role_key), ['OWNER', 'ADMIN'], true), 403, 'Only a business owner or administrator can confirm a suggested action.');
        $proposal = $bo->proposal($workspaceId, $businessId, $proposalId);
        abort_if(! $proposal, 404);
        abort_unless($proposal->status === 'PENDING', 409, 'This suggestion has already been decided.');
        $updated = $bo->decideProposal($workspaceId, $businessId, $proposalId, $data);
        abort_unless($updated === 1, 409, 'This suggestion has already been decided.');
        return response()->json(['data' => ['proposal_id' => $proposalId, 'status' => $data['decision'], 'executed' => false]]);
    }

    private function scope(Request $request, string $businessId, WorkspaceBusinessAccess $access, F10DecisionAssistantBusinessObject $bo): array
    {
        $workspaceId = (string) $request->attributes->get('workspace_id');
        $userId = (string) $request->user()->id;
        $membership = $request->attributes->get('workspace_membership');
        abort_unless($access->allows($workspaceId, $userId, (string) $membership->role_key, $businessId), 404);
        abort_unless($bo->activeBusiness($workspaceId, $businessId), 404);
        return [$workspaceId, $userId];
    }

}
