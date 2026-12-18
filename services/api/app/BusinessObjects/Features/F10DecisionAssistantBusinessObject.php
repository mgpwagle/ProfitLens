<?php

namespace App\BusinessObjects\Features;

use App\BusinessObjects\AbstractFeatureBusinessObject;
use App\BusinessObjects\TableBusinessObjectRegistry;
use App\Repositories\F10DecisionAssistantRepository;
use Illuminate\Support\Collection;
use App\Services\FeatureEntitlementService;

final class F10DecisionAssistantBusinessObject extends AbstractFeatureBusinessObject
{
    public function __construct(TableBusinessObjectRegistry $tables, private readonly F10DecisionAssistantRepository $repository) { parent::__construct($tables); }
    protected function ownedTables(): array { return ['f10_conversations','f10_messages','f10_feedback','f10_action_proposals','f10_usage_events']; }
    public function activeBusiness(string $w,string $b): bool { return $this->repository->activeBusiness($w,$b); }
    public function tableExists(string $t): bool { return $this->repository->tableExists($t); }
    public function sourceCount(string $t,string $w,string $b,string $d,string $f,string $to,?string $sc,?string $sv): int { return $this->repository->sourceCount($t,$w,$b,$d,$f,$to,$sc,$sv); }
    public function reserveQuota(string $w,string $b,string $u): array { return $this->repository->reserveQuota($w,$b,$u); }
    public function conversation(string $w,string $b,string $id): ?object { return $this->repository->conversation($w,$b,$id); }
    public function createConversation(string $w,string $b,string $u,string $id,string $q): void { $this->repository->createConversation($w,$b,$u,$id,$q); }
    public function persistAnswer(string $w,string $b,string $u,string $c,string $q,array $a,string $um,string $am): void { $this->repository->persistAnswer($w,$b,$u,$c,$q,$a,$um,$am); }
    public function proposalsForMessage(string $w,string $b,string $c,string $m): Collection { return $this->repository->proposalsForMessage($w,$b,$c,$m); }
    public function expenseSummary(string $w,string $b,string $f,string $t): Collection { return $this->repository->expenseSummary($w,$b,$f,$t); }
    public function complaintSummary(string $w,string $b,string $f,string $t): Collection { return $this->repository->complaintSummary($w,$b,$f,$t); }
    public function history(string $w,string $b): Collection { return $this->repository->history($w,$b); }
    public function messages(string $w,string $b,string $c): Collection { return $this->repository->messages($w,$b,$c); }
    public function assistantMessage(string $w,string $b,string $m): ?object { return $this->repository->assistantMessage($w,$b,$m); }
    public function saveFeedback(string $w,string $b,string $m,string $u,array $d): void { $this->repository->saveFeedback($w,$b,$m,$u,$d); }
    public function proposal(string $w,string $b,string $p): ?object { return $this->repository->proposal($w,$b,$p); }
    public function decideProposal(string $w,string $b,string $p,array $d): int { return $this->repository->decideProposal($w,$b,$p,$d); }

    public function answerDeterministically(string $question, string $workspaceId, string $businessId, string $from, string $to, string $tier, F10DecisionAssistantBusinessObject $bo, FeatureEntitlementService $entitlements): array
    {
        if (preg_match('/\\b(expense|expenses|spend|spending|costs)\\b/', $question)) {
            if (! $entitlements->allows($workspaceId, 'expense_leak_detector') || ! $bo->tableExists('f7_expenses')) {
                return $this->abstain('Expense records are unavailable or the Expense Leak Detector feature is not enabled.', $from, $to);
            }
            $rows = $bo->expenseSummary($workspaceId, $businessId, $from, $to);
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
            if (! app(FeatureEntitlementService::class)->allows($workspaceId, 'customer_complaint_analysis') || ! $bo->tableExists('f8_complaint_cases')) {
                return $this->abstain('Complaint records are unavailable or the Customer Complaint Analysis feature is not enabled.', $from, $to);
            }
            $rows = $bo->complaintSummary($workspaceId, $businessId, $from, $to);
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


}
