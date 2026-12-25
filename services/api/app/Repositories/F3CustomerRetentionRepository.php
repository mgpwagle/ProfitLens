<?php

namespace App\Repositories;

use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class F3CustomerRetentionRepository
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function businessExists(string $workspace, string $business): bool
    {
        return DB::table('businesses')->where('workspace_id', $workspace)->where('id', $business)->where('status', 'ACTIVE')->exists();
    }

    public function userHasBusinessAccess(string $workspace, string $user, string $business): bool
    {
        return DB::table('workspace_business_access')->where('workspace_id', $workspace)->where('user_id', $user)->where('business_id', $business)->exists();
    }

    public function customer(string $workspace, string $business, string $customer): ?object
    {
        return DB::table('customers')->where('workspace_id', $workspace)->where('business_id', $business)
            ->where('id', $customer)->where('status', 'ACTIVE')->first();
    }

    public function customerExists(string $workspace, string $business, string $customer): bool
    {
        return $this->customer($workspace, $business, $customer) !== null;
    }

    public function salesRows(string $workspace, string $business, string $to, ?string $customerId = null)
    {
        $query = DB::table('business_transactions as t')
            ->leftJoin('customers as c', function ($join): void {
                $join->on('c.id', '=', 't.customer_id')->on('c.workspace_id', '=', 't.workspace_id')->on('c.business_id', '=', 't.business_id');
            })
            ->where('t.workspace_id', $workspace)->where('t.business_id', $business)
            ->where('t.transaction_type', 'SALE')->whereIn('t.status', ['RECORDED', 'POSTED'])
            ->where('t.transaction_date', '<=', $to);
        if ($customerId !== null) $query->where('t.customer_id', $customerId);
        return $query->orderByDesc('t.transaction_date')->orderByDesc('t.id')->limit(100000)
            ->get(['t.id', 't.customer_id', 'c.display_name as customer_name', 't.transaction_date', 't.grand_total', 't.currency']);
    }

    public function returnsByTransaction(string $workspace, string $business, string $to): array
    {
        return DB::table('sales_returns')->where('workspace_id', $workspace)->where('business_id', $business)
            ->where('status', 'POSTED')->whereNull('reversed_at')->where('return_date', '<=', $to)
            ->select('sales_transaction_id', DB::raw('SUM(credit_total) as returned_total'))
            ->groupBy('sales_transaction_id')->pluck('returned_total', 'sales_transaction_id')->all();
    }

    public function returnRows(string $workspace, string $business, string $from, string $to, ?string $customerId = null)
    {
        $query = DB::table('sales_returns as r')
            ->join('business_transactions as t', function ($join): void {
                $join->on('t.id', '=', 'r.sales_transaction_id')->on('t.workspace_id', '=', 'r.workspace_id')->on('t.business_id', '=', 'r.business_id');
            })
            ->where('r.workspace_id', $workspace)->where('r.business_id', $business)
            ->where('r.status', 'POSTED')->whereNull('r.reversed_at')->whereBetween('r.return_date', [$from, $to]);
        if ($customerId !== null) $query->where('t.customer_id', $customerId);
        return $query->orderBy('r.return_date')->get([
            'r.id', 'r.sales_transaction_id', 'r.return_date', 'r.credit_total', 't.customer_id', 't.currency',
        ]);
    }

    public function segments(string $workspace, string $business)
    {
        return DB::table('f3_customer_segments')->where('workspace_id', $workspace)->where('business_id', $business)
            ->where('active', true)->orderBy('name')->get();
    }

    public function segment(string $workspace, string $business, string $id): ?object
    {
        return DB::table('f3_customer_segments')->where('workspace_id', $workspace)->where('business_id', $business)->where('id', $id)->first();
    }

    public function segmentKeyExists(string $workspace, string $business, string $key): bool
    {
        return DB::table('f3_customer_segments')->where('workspace_id', $workspace)->where('business_id', $business)->where('segment_key', $key)->exists();
    }

    public function insertSegment(array $row): void
    {
        DB::transaction(fn () => DB::table('f3_customer_segments')->insert($row));
    }

    public function updateSegment(string $workspace, string $business, string $id, array $values): int
    {
        return DB::transaction(fn () => DB::table('f3_customer_segments')->where('workspace_id', $workspace)
            ->where('business_id', $business)->where('id', $id)->lockForUpdate()->update($values));
    }

    public function syncSegmentMemberships(string $workspace, string $business, array $membersBySegment): void
    {
        DB::transaction(function () use ($workspace, $business, $membersBySegment): void {
            foreach ($membersBySegment as $segmentId => $customerIds) {
                $wanted = array_fill_keys(array_values(array_unique($customerIds)), true);
                $active = DB::table('f3_customer_segment_memberships')->where('workspace_id', $workspace)
                    ->where('business_id', $business)->where('segment_id', $segmentId)->whereNull('exited_at')
                    ->lockForUpdate()->get(['id', 'customer_id']);
                foreach ($active as $membership) {
                    if (!isset($wanted[$membership->customer_id])) {
                        DB::table('f3_customer_segment_memberships')->where('workspace_id', $workspace)
                            ->where('business_id', $business)->where('id', $membership->id)->update(['exited_at' => now()]);
                    } else {
                        unset($wanted[$membership->customer_id]);
                    }
                }
                foreach (array_keys($wanted) as $customerId) {
                    $existing = DB::table('f3_customer_segment_memberships')->where('workspace_id', $workspace)
                        ->where('business_id', $business)->where('segment_id', $segmentId)->where('customer_id', $customerId)
                        ->lockForUpdate()->first();
                    if ($existing !== null) {
                        DB::table('f3_customer_segment_memberships')->where('workspace_id', $workspace)->where('business_id', $business)
                            ->where('id', $existing->id)->update(['entered_at' => now(), 'exited_at' => null, 'assignment_source' => 'RULE']);
                    } else {
                        DB::table('f3_customer_segment_memberships')->insert([
                            'id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'business_id' => $business,
                            'segment_id' => $segmentId, 'customer_id' => $customerId, 'entered_at' => now(),
                            'exited_at' => null, 'assignment_source' => 'RULE',
                        ]);
                    }
                }
            }
        });
    }

    public function deactivateSegmentMemberships(string $workspace, string $business, string $segmentId): void
    {
        DB::table('f3_customer_segment_memberships')->where('workspace_id', $workspace)->where('business_id', $business)
            ->where('segment_id', $segmentId)->whereNull('exited_at')->update(['exited_at' => now()]);
    }

    public function assignCustomerToSale(string $workspace, string $business, string $transaction, ?string $customer): int
    {
        return DB::transaction(function () use ($workspace, $business, $transaction, $customer): int {
            $sale = DB::table('business_transactions')->where('workspace_id', $workspace)->where('business_id', $business)
                ->where('id', $transaction)->where('transaction_type', 'SALE')->lockForUpdate()->first();
            if ($sale === null) return 0;
            if ((string) $sale->customer_id !== (string) $customer) {
                DB::table('business_transactions')->where('workspace_id', $workspace)->where('business_id', $business)
                    ->where('id', $transaction)->update(['customer_id' => $customer]);
                $this->audit->record('F3_SALE_CUSTOMER_ASSIGNED', $workspace, (string) $sale->created_by_user_id, [
                    'business_id' => $business, 'transaction_id' => $transaction,
                    'previous_customer_id' => $sale->customer_id, 'customer_id' => $customer,
                ]);
            }
            return 1;
        });
    }

    public function customerActivityEvents(string $workspace, string $business, string $customer)
    {
        return DB::table('f3_customer_activity_events')->where('workspace_id', $workspace)->where('business_id', $business)
            ->where('customer_id', $customer)->orderByDesc('occurred_at')->limit(100)->get();
    }

    public function insertActivityEvent(array $row): void
    {
        DB::transaction(fn () => DB::table('f3_customer_activity_events')->insert($row));
    }

    public function identityReviews(string $workspace, string $business, ?string $status = null)
    {
        $query = DB::table('f3_customer_identity_reviews as r')
            ->join('customers as a', function ($join): void {
                $join->on('a.id', '=', 'r.customer_a_id')->on('a.workspace_id', '=', 'r.workspace_id')->on('a.business_id', '=', 'r.business_id');
            })
            ->join('customers as b', function ($join): void {
                $join->on('b.id', '=', 'r.customer_b_id')->on('b.workspace_id', '=', 'r.workspace_id')->on('b.business_id', '=', 'r.business_id');
            })
            ->where('r.workspace_id', $workspace)->where('r.business_id', $business);
        if ($status !== null) $query->where('r.status', $status);
        return $query->orderByDesc('r.created_at')->limit(200)->get([
            'r.id', 'r.customer_a_id', 'r.customer_b_id', 'r.status', 'r.review_note',
            'r.merged_into_customer_id', 'r.merge_reason', 'r.merged_at', 'r.reversed_at',
            'a.display_name as customer_a_name', 'b.display_name as customer_b_name',
        ]);
    }

    public function createIdentityReview(string $workspace, string $business, string $user, string $a, string $b, ?string $note): string
    {
        return DB::transaction(function () use ($workspace, $business, $user, $a, $b, $note): string {
            if ($a === $b) return '';
            $lockIds = [$a, $b];
            sort($lockIds);
            $customers = DB::table('customers')->where('workspace_id', $workspace)->where('business_id', $business)
                ->whereIn('id', $lockIds)->where('status', 'ACTIVE')->orderBy('id')->lockForUpdate()->pluck('id')->all();
            if (count($customers) !== 2) return '';
            $exists = DB::table('f3_customer_identity_reviews')->where('workspace_id', $workspace)->where('business_id', $business)
                ->where('status', 'PENDING')->where(function ($query) use ($a, $b): void {
                    $query->where(function ($q) use ($a, $b): void { $q->where('customer_a_id', $a)->where('customer_b_id', $b); })
                        ->orWhere(function ($q) use ($a, $b): void { $q->where('customer_a_id', $b)->where('customer_b_id', $a); });
                })->exists();
            if ($exists) return '';
            $id = (string) Str::uuid();
            DB::table('f3_customer_identity_reviews')->insert([
                'id' => $id, 'workspace_id' => $workspace, 'business_id' => $business,
                'customer_a_id' => $a, 'customer_b_id' => $b, 'status' => 'PENDING',
                'review_note' => $note, 'created_by_user_id' => $user, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('F3_CUSTOMER_IDENTITY_REVIEW_CREATED', $workspace, $user, [
                'business_id' => $business, 'review_id' => $id, 'customer_a_id' => $a, 'customer_b_id' => $b,
            ]);
            return $id;
        });
    }

    public function rejectIdentityReview(string $workspace, string $business, string $reviewId, string $user): bool
    {
        return DB::transaction(function () use ($workspace, $business, $reviewId, $user): bool {
            $review = DB::table('f3_customer_identity_reviews')->where('workspace_id', $workspace)
                ->where('business_id', $business)->where('id', $reviewId)->lockForUpdate()->first();
            if ($review === null || $review->status !== 'PENDING') return false;
            $updated = DB::table('f3_customer_identity_reviews')->where('workspace_id', $workspace)->where('business_id', $business)
                ->where('id', $reviewId)->update(['status' => 'REJECTED', 'reviewed_by_user_id' => $user, 'updated_at' => now()]);
            if ($updated > 0) $this->audit->record('F3_CUSTOMER_IDENTITY_REVIEW_REJECTED', $workspace, $user, ['business_id' => $business, 'review_id' => $reviewId]);
            return $updated > 0;
        });
    }

    public function mergeIdentity(string $workspace, string $business, string $reviewId, string $targetCustomerId, string $user, string $reason): bool
    {
        return DB::transaction(function () use ($workspace, $business, $reviewId, $targetCustomerId, $user, $reason): bool {
            $review = DB::table('f3_customer_identity_reviews')->where('workspace_id', $workspace)
                ->where('business_id', $business)->where('id', $reviewId)->lockForUpdate()->first();
            if ($review === null || $review->status !== 'PENDING'
                || !in_array($targetCustomerId, [$review->customer_a_id, $review->customer_b_id], true)) return false;
            $source = $review->customer_a_id === $targetCustomerId ? $review->customer_b_id : $review->customer_a_id;
            $customers = DB::table('customers')->where('workspace_id', $workspace)->where('business_id', $business)
                ->whereIn('id', [$source, $targetCustomerId])->where('status', 'ACTIVE')->lockForUpdate()->pluck('id')->all();
            if (count($customers) !== 2) return false;

            $transactions = DB::table('business_transactions')->where('workspace_id', $workspace)->where('business_id', $business)
                ->where('transaction_type', 'SALE')->where('customer_id', $source)->lockForUpdate()->pluck('id')->all();
            foreach ($transactions as $id) {
                DB::table('f3_customer_identity_merge_items')->insert([
                    'id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'business_id' => $business,
                    'review_id' => $reviewId, 'entity_type' => 'SALE_TRANSACTION', 'entity_id' => $id, 'created_at' => now(),
                ]);
            }
            DB::table('business_transactions')->where('workspace_id', $workspace)->where('business_id', $business)
                ->where('transaction_type', 'SALE')->where('customer_id', $source)->update(['customer_id' => $targetCustomerId]);

            $events = DB::table('f3_customer_activity_events')->where('workspace_id', $workspace)->where('business_id', $business)
                ->where('customer_id', $source)->lockForUpdate()->pluck('id')->all();
            foreach ($events as $id) {
                DB::table('f3_customer_identity_merge_items')->insert([
                    'id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'business_id' => $business,
                    'review_id' => $reviewId, 'entity_type' => 'ACTIVITY_EVENT', 'entity_id' => $id, 'created_at' => now(),
                ]);
            }
            DB::table('f3_customer_activity_events')->where('workspace_id', $workspace)->where('business_id', $business)
                ->where('customer_id', $source)->update(['customer_id' => $targetCustomerId]);

            DB::table('customers')->where('workspace_id', $workspace)->where('business_id', $business)->where('id', $source)
                ->update(['status' => 'MERGED', 'merged_into_customer_id' => $targetCustomerId]);
            DB::table('f3_customer_identity_reviews')->where('workspace_id', $workspace)->where('business_id', $business)->where('id', $reviewId)
                ->update(['status' => 'MERGED', 'merged_into_customer_id' => $targetCustomerId, 'reviewed_by_user_id' => $user,
                    'review_note' => $reason, 'merged_at' => now(), 'updated_at' => now()]);
            $this->audit->record('F3_CUSTOMER_IDENTITY_MERGED', $workspace, $user, [
                'business_id' => $business, 'review_id' => $reviewId, 'source_customer_id' => $source, 'target_customer_id' => $targetCustomerId,
            ]);
            return true;
        });
    }

    public function reverseIdentityMerge(string $workspace, string $business, string $reviewId, string $user, string $reason): bool
    {
        return DB::transaction(function () use ($workspace, $business, $reviewId, $user, $reason): bool {
            $review = DB::table('f3_customer_identity_reviews')->where('workspace_id', $workspace)
                ->where('business_id', $business)->where('id', $reviewId)->lockForUpdate()->first();
            if ($review === null || $review->status !== 'MERGED' || $review->merged_into_customer_id === null) return false;
            $target = (string) $review->merged_into_customer_id;
            $source = $review->customer_a_id === $target ? $review->customer_b_id : $review->customer_a_id;
            $items = DB::table('f3_customer_identity_merge_items')->where('workspace_id', $workspace)
                ->where('business_id', $business)->where('review_id', $reviewId)->get(['entity_type', 'entity_id']);
            foreach ($items as $item) {
                if ($item->entity_type === 'SALE_TRANSACTION') {
                    DB::table('business_transactions')->where('workspace_id', $workspace)->where('business_id', $business)
                        ->where('id', $item->entity_id)->where('customer_id', $target)->update(['customer_id' => $source]);
                } elseif ($item->entity_type === 'ACTIVITY_EVENT') {
                    DB::table('f3_customer_activity_events')->where('workspace_id', $workspace)->where('business_id', $business)
                        ->where('id', $item->entity_id)->where('customer_id', $target)->update(['customer_id' => $source]);
                }
            }
            DB::table('customers')->where('workspace_id', $workspace)->where('business_id', $business)->where('id', $source)
                ->update(['status' => 'ACTIVE', 'merged_into_customer_id' => null]);
            DB::table('f3_customer_identity_reviews')->where('workspace_id', $workspace)->where('business_id', $business)->where('id', $reviewId)
                ->update(['status' => 'REVERSED', 'reversed_at' => now(), 'reversal_reason' => $reason,
                    'reviewed_by_user_id' => $user, 'updated_at' => now()]);
            $this->audit->record('F3_CUSTOMER_IDENTITY_MERGE_REVERSED', $workspace, $user, [
                'business_id' => $business, 'review_id' => $reviewId, 'source_customer_id' => $source, 'target_customer_id' => $target, 'reason' => $reason,
            ]);
            return true;
        });
    }

    public function upsertCohortSnapshots(string $workspace, string $business, array $snapshots): void
    {
        DB::transaction(function () use ($workspace, $business, $snapshots): void {
            foreach ($snapshots as $snapshot) {
                DB::table('f3_retention_cohorts')->updateOrInsert([
                    'workspace_id' => $workspace, 'business_id' => $business,
                    'cohort_start' => $snapshot['cohort_start'], 'period_start' => $snapshot['period_start'],
                    'period_end' => $snapshot['period_end'], 'currency' => $snapshot['currency'],
                ], [
                    'id' => $snapshot['id'], 'cohort_size' => $snapshot['cohort_size'],
                    'retained_customers' => $snapshot['retained_customers'], 'repeat_customers' => $snapshot['repeat_customers'],
                    'revenue' => $snapshot['revenue'], 'calculated_at' => now(),
                ]);
            }
        });
    }
}
