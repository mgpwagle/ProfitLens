<?php

namespace App\BusinessObjects\Features;

use App\Domain\Exceptions\DomainRuleViolation;
use App\Repositories\F3CustomerRetentionRepository;
use Illuminate\Support\Str;

final class F3CustomerRetentionBusinessObject
{
    public function __construct(private readonly F3CustomerRetentionRepository $repository) {}

    public function tableNames(): array
    {
        return ['customers', 'business_transactions', 'sales_returns', 'businesses', 'workspace_business_access', 'workspace_memberships',
            'f3_customer_segments', 'f3_customer_segment_memberships', 'f3_customer_activity_events', 'f3_retention_cohorts',
            'f3_customer_identity_reviews', 'f3_customer_identity_merge_items'];
    }

    public function allowsBusinessAccess(string $workspace, string $user, string $role, string $business): bool
    {
        return $this->repository->businessExists($workspace, $business)
            && (in_array(strtoupper($role), ['OWNER', 'ADMIN'], true) || $this->repository->userHasBusinessAccess($workspace, $user, $business));
    }

    public function get(array $params): array
    {
        $workspace = (string) ($params['workspace_id'] ?? '');
        $business = (string) ($params['business_id'] ?? '');
        $from = (string) ($params['from'] ?? date('Y-m-d', strtotime('-30 days')));
        $to = (string) ($params['to'] ?? date('Y-m-d'));
        $lapsedDays = (int) ($params['lapsed_days'] ?? 90);
        if ($workspace === '' || $business === '' || !$this->validDate($from) || !$this->validDate($to) || $from > $to
            || !in_array($lapsedDays, [30, 60, 90, 120], true)) {
            throw new DomainRuleViolation('A valid tenant scope and reporting period are required.', 422, 'F3_INVALID_PERIOD');
        }
        return $this->dashboard($workspace, $business, $from, $to, $lapsedDays);
    }

    public function dashboard(string $workspace, string $business, string $from, string $to, int $lapsedDays = 90): array
    {
        if (!$this->repository->businessExists($workspace, $business)) {
            throw new DomainRuleViolation('Business not found.', 404, 'F3_BUSINESS_NOT_FOUND');
        }
        $sales = $this->repository->salesRows($workspace, $business, $to);
        $returnsByTransaction = $this->repository->returnsByTransaction($workspace, $business, $to);
        $returnRows = $this->repository->returnRows($workspace, $business, $from, $to);
        $stats = [];
        $periodSales = 0;
        $identifiedPeriodSales = 0;
        $anonymousPeriodSales = 0;
        foreach ($sales as $sale) {
            $date = (string) $sale->transaction_date;
            if ($sale->customer_id === null) {
                if ($date >= $from && $date <= $to) {
                    $periodSales++;
                    $anonymousPeriodSales++;
                }
                continue;
            }
            $id = (string) $sale->customer_id;
            $stats[$id] ??= [
                'customer_id' => $id, 'customer_name' => $sale->customer_name,
                'first_purchase' => $date, 'last_purchase' => $date, 'lifetime_orders' => 0,
                'period_orders' => 0, 'purchase_dates' => [], 'monthly_activity' => [], 'monthly_returns' => [],
                'lifetime_revenue_by_currency' => [], 'period_revenue_by_currency' => [],
            ];
            $stats[$id]['first_purchase'] = min($stats[$id]['first_purchase'], $date);
            $stats[$id]['last_purchase'] = max($stats[$id]['last_purchase'], $date);
            $stats[$id]['lifetime_orders']++;
            $stats[$id]['purchase_dates'][] = $date;
            $currency = strtoupper((string) $sale->currency);
            $netLifetime = max(0.0, (float) $sale->grand_total - (float) ($returnsByTransaction[$sale->id] ?? 0));
            $stats[$id]['lifetime_revenue_by_currency'][$currency] = ($stats[$id]['lifetime_revenue_by_currency'][$currency] ?? 0.0) + $netLifetime;
            $month = substr($date, 0, 7);
            $stats[$id]['monthly_activity'][$month] ??= ['orders' => 0, 'revenue_by_currency' => []];
            $stats[$id]['monthly_activity'][$month]['orders']++;
            $stats[$id]['monthly_activity'][$month]['revenue_by_currency'][$currency] =
                ($stats[$id]['monthly_activity'][$month]['revenue_by_currency'][$currency] ?? 0.0) + (float) $sale->grand_total;
            if ($date >= $from && $date <= $to) {
                $periodSales++;
                $identifiedPeriodSales++;
                $stats[$id]['period_orders']++;
                $stats[$id]['period_revenue_by_currency'][$currency] = ($stats[$id]['period_revenue_by_currency'][$currency] ?? 0.0) + (float) $sale->grand_total;
            }
        }
        $historyFrom = $stats ? min(array_map(fn ($customer) => $customer['first_purchase'], $stats)) : $from;
        $cohortReturnRows = $this->repository->returnRows($workspace, $business, $historyFrom, $to);
        $anonymousReturns = 0;
        foreach ($cohortReturnRows as $return) {
            if ($return->customer_id === null) {
                if ((string) $return->return_date >= $from && (string) $return->return_date <= $to) $anonymousReturns++;
                continue;
            }
            $id = (string) $return->customer_id;
            if (!isset($stats[$id])) continue;
            $currency = strtoupper((string) $return->currency);
            $returnMonth = substr((string) $return->return_date, 0, 7);
            $stats[$id]['monthly_returns'][$returnMonth][$currency] = ($stats[$id]['monthly_returns'][$returnMonth][$currency] ?? 0.0) + (float) $return->credit_total;
            if ((string) $return->return_date >= $from && (string) $return->return_date <= $to) {
                $stats[$id]['period_revenue_by_currency'][$currency] = ($stats[$id]['period_revenue_by_currency'][$currency] ?? 0.0) - (float) $return->credit_total;
            }
        }

        $cohorts = $this->buildCohorts($stats, $from, $to, $workspace, $business);
        $customers = [];
        $cutoff = date('Y-m-d', strtotime($to.' -'.$lapsedDays.' days'));
        $lapsed = 0;
        $atRisk = [];
        foreach ($stats as $customer) {
            $dates = array_values(array_unique($customer['purchase_dates']));
            sort($dates);
            $intervals = [];
            for ($i = 1; $i < count($dates); $i++) $intervals[] = (int) (new \DateTimeImmutable($dates[$i - 1]))->diff(new \DateTimeImmutable($dates[$i]))->days;
            $frequency = count($intervals) ? round(array_sum($intervals) / count($intervals), 1) : null;
            $recency = max(0, (int) (new \DateTimeImmutable($customer['last_purchase']))->diff(new \DateTimeImmutable($to))->days);
            if ($recency >= $lapsedDays) $lapsed++;
            $reason = $recency >= $lapsedDays ? 'INACTIVE_'.$lapsedDays.'_DAYS'
                : (($frequency !== null && $frequency > 0 && $recency >= $frequency * 1.5) ? 'PURCHASE_INTERVAL_EXCEEDED' : null);
            if ($reason !== null) $atRisk[] = [
                'customer_id' => $customer['customer_id'], 'customer_name' => $customer['customer_name'],
                'last_purchase' => $customer['last_purchase'], 'recency_days' => $recency,
                'average_purchase_interval_days' => $frequency, 'reason' => $reason,
            ];
            if ($customer['period_orders'] > 0) {
                $customer['recency_days'] = $recency;
                $customer['average_purchase_interval_days'] = $frequency;
                $customer['purchase_frequency_per_30_days'] = $frequency !== null && $frequency > 0 ? round(30 / $frequency, 2) : null;
                $customer['net_revenue_by_currency'] = $customer['period_revenue_by_currency'];
                unset($customer['purchase_dates'], $customer['monthly_activity']);
                $customers[] = $customer;
            }
        }
        $repeat = count(array_filter($customers, fn ($customer) => $customer['period_orders'] >= 2));
        $new = count(array_filter($customers, fn ($customer) => $customer['first_purchase'] >= $from));
        usort($customers, fn ($a, $b) => $b['last_purchase'] <=> $a['last_purchase']);
        usort($atRisk, fn ($a, $b) => $b['recency_days'] <=> $a['recency_days']);

        $segments = $this->repository->segments($workspace, $business);
        $membersBySegment = [];
        $segmentOutput = [];
        foreach ($segments as $segment) {
            $criteria = is_array($segment->criteria) ? $segment->criteria : (json_decode((string) $segment->criteria, true) ?: []);
            $members = [];
            foreach ($stats as $id => $customer) {
                if ($this->matchesSegment($criteria, $customer, $to)) $members[] = $id;
            }
            $membersBySegment[$segment->id] = $members;
            $segmentOutput[] = ['id' => $segment->id, 'segment_key' => $segment->segment_key, 'name' => $segment->name,
                'description' => $segment->description, 'criteria' => $criteria, 'member_count' => count($members)];
        }
        $this->repository->syncSegmentMemberships($workspace, $business, $membersBySegment);

        return [
            'period' => ['from' => $from, 'to' => $to, 'lapsed_days' => $lapsedDays],
            'summary' => [
                'active_customers' => count($customers), 'repeat_customers' => $repeat, 'new_customers' => $new,
                'lapsed_customers' => $lapsed, 'repeat_purchase_rate_percent' => count($customers) ? round($repeat / count($customers) * 100, 2) : 0.0,
                'anonymous_sales_excluded' => $anonymousPeriodSales, 'anonymous_returns_excluded' => $anonymousReturns,
                'identified_sales_coverage_percent' => $periodSales ? round($identifiedPeriodSales / $periodSales * 100, 2) : 0.0,
                'sales_sample_limit' => 100000, 'history_may_be_truncated' => count($sales) >= 100000,
                'revenue_currency_separated' => true,
            ],
            'cohorts' => $cohorts, 'customers' => array_slice($customers, 0, 500),
            'segments' => $segmentOutput, 'inactivity_alerts' => array_slice($atRisk, 0, 100),
        ];
    }

    private function buildCohorts(array $stats, string $from, string $to, string $workspace, string $business): array
    {
        $startMonth = substr($from, 0, 7);
        $endMonth = substr($to, 0, 7);
        $cohorts = [];
        $snapshots = [];
        foreach ($stats as $customer) {
            $cohortMonth = substr($customer['first_purchase'], 0, 7);
            if ($cohortMonth < $startMonth || $cohortMonth > $endMonth) continue;
            $cohorts[$cohortMonth] ??= ['cohort_month' => $cohortMonth, 'cohort_size' => 0, 'periods' => []];
            $cohorts[$cohortMonth]['cohort_size']++;
            foreach ($customer['monthly_activity'] as $month => $activity) {
                if ($month < $cohortMonth || $month > $endMonth) continue;
                $cohorts[$cohortMonth]['periods'][$month] ??= [
                    'period_month' => $month, 'months_since_first_purchase' => $this->monthOffset($cohortMonth, $month),
                    'retained_customers' => 0, 'repeat_customers' => 0, 'revenue_by_currency' => [],
                ];
                $cohorts[$cohortMonth]['periods'][$month]['retained_customers']++;
                if ($activity['orders'] >= 2) $cohorts[$cohortMonth]['periods'][$month]['repeat_customers']++;
                foreach ($activity['revenue_by_currency'] as $currency => $amount) {
                    $cohorts[$cohortMonth]['periods'][$month]['revenue_by_currency'][$currency] =
                        ($cohorts[$cohortMonth]['periods'][$month]['revenue_by_currency'][$currency] ?? 0.0) + $amount;
                }
            }
            foreach ($customer['monthly_returns'] as $month => $currencyReturns) {
                if ($month < $cohortMonth || $month > $endMonth) continue;
                $cohorts[$cohortMonth]['periods'][$month] ??= [
                    'period_month' => $month, 'months_since_first_purchase' => $this->monthOffset($cohortMonth, $month),
                    'retained_customers' => 0, 'repeat_customers' => 0, 'revenue_by_currency' => [],
                ];
                foreach ($currencyReturns as $currency => $amount) {
                    $cohorts[$cohortMonth]['periods'][$month]['revenue_by_currency'][$currency] =
                        ($cohorts[$cohortMonth]['periods'][$month]['revenue_by_currency'][$currency] ?? 0.0) - $amount;
                }
            }
        }
        foreach ($cohorts as $month => &$cohort) {
            $cursor = $month;
            while ($cursor <= $endMonth) {
                $cohort['periods'][$cursor] ??= [
                    'period_month' => $cursor, 'months_since_first_purchase' => $this->monthOffset($month, $cursor),
                    'retained_customers' => 0, 'repeat_customers' => 0, 'revenue_by_currency' => [],
                ];
                $cursor = date('Y-m', strtotime($cursor.'-01 +1 month'));
            }
            ksort($cohort['periods']);
            foreach ($cohort['periods'] as $periodMonth => &$period) {
                $period['retention_rate_percent'] = $cohort['cohort_size'] ? round($period['retained_customers'] / $cohort['cohort_size'] * 100, 2) : 0.0;
                foreach ($period['revenue_by_currency'] as $currency => $revenue) {
                    $snapshots[] = [
                        'id' => (string) Str::uuid(), 'cohort_start' => $month.'-01',
                        'period_start' => $periodMonth.'-01', 'period_end' => date('Y-m-t', strtotime($periodMonth.'-01')),
                        'cohort_size' => $cohort['cohort_size'], 'retained_customers' => $period['retained_customers'],
                        'repeat_customers' => $period['repeat_customers'], 'revenue' => $revenue, 'currency' => $currency,
                    ];
                }
            }
            unset($period);
            $cohort['periods'] = array_values($cohort['periods']);
        }
        unset($cohort);
        if ($snapshots !== []) $this->repository->upsertCohortSnapshots($workspace, $business, $snapshots);
        return array_values($cohorts);
    }

    private function monthOffset(string $first, string $period): int
    {
        [$fy, $fm] = array_map('intval', explode('-', $first));
        [$py, $pm] = array_map('intval', explode('-', $period));
        return (($py - $fy) * 12) + ($pm - $fm);
    }

    private function matchesSegment(array $criteria, array $customer, string $to): bool
    {
        $orders = (int) $customer['lifetime_orders'];
        $recency = max(0, (int) (new \DateTimeImmutable($customer['last_purchase']))->diff(new \DateTimeImmutable($to))->days);
        if (isset($criteria['min_orders']) && $orders < (int) $criteria['min_orders']) return false;
        if (isset($criteria['max_days_since_last_purchase']) && $recency > (int) $criteria['max_days_since_last_purchase']) return false;
        if (isset($criteria['min_days_since_last_purchase']) && $recency < (int) $criteria['min_days_since_last_purchase']) return false;
        if (isset($criteria['first_purchase_after']) && $customer['first_purchase'] < $criteria['first_purchase_after']) return false;
        if (isset($criteria['first_purchase_before']) && $customer['first_purchase'] > $criteria['first_purchase_before']) return false;
        $currency = strtoupper((string) ($criteria['currency'] ?? 'INR'));
        $revenue = (float) ($customer['lifetime_revenue_by_currency'][$currency] ?? 0);
        if (isset($criteria['min_lifetime_revenue']) && $revenue < (float) $criteria['min_lifetime_revenue']) return false;
        if (isset($criteria['min_average_order_value']) && ($orders === 0 || ($revenue / $orders) < (float) $criteria['min_average_order_value'])) return false;
        return true;
    }

    public function customerDetail(string $workspace, string $business, string $customerId, string $to): array
    {
        $customer = $this->repository->customer($workspace, $business, $customerId);
        if ($customer === null) throw new DomainRuleViolation('Customer not found.', 404, 'F3_CUSTOMER_NOT_FOUND');
        $sales = $this->repository->salesRows($workspace, $business, $to, $customerId);
        $returns = $this->repository->returnsByTransaction($workspace, $business, $to);
        $revenue = [];
        $orders = [];
        foreach ($sales as $sale) {
            $currency = strtoupper((string) $sale->currency);
            $revenue[$currency] = ($revenue[$currency] ?? 0.0) + max(0.0, (float) $sale->grand_total - (float) ($returns[$sale->id] ?? 0));
            $orders[] = ['transaction_id' => $sale->id, 'date' => $sale->transaction_date, 'total' => (float) $sale->grand_total, 'currency' => $currency];
        }
        return [
            'customer' => ['id' => $customer->id, 'customer_code' => $customer->customer_code, 'display_name' => $customer->display_name],
            'metrics' => [
                'lifetime_orders' => count($sales), 'net_revenue_by_currency' => $revenue,
                'first_purchase' => count($sales) > 0 ? min(array_map(fn ($sale) => (string) $sale->transaction_date, $sales->all())) : null,
                'last_purchase' => count($sales) > 0 ? max(array_map(fn ($sale) => (string) $sale->transaction_date, $sales->all())) : null,
            ],
            'recent_sales' => array_slice($orders, 0, 100),
            'activity_events' => $this->repository->customerActivityEvents($workspace, $business, $customerId),
        ];
    }

    public function addActivityEvent(array $data): array
    {
        if ($this->repository->customer($data['workspace_id'], $data['business_id'], $data['customer_id']) === null) {
            throw new DomainRuleViolation('Customer not found.', 404, 'F3_CUSTOMER_NOT_FOUND');
        }
        $eventType = strtoupper((string) $data['event_type']);
        if (!in_array($eventType, ['NOTE', 'CONTACT', 'FOLLOW_UP', 'COMPLAINT', 'PROMOTION', 'OTHER'], true)) {
            throw new DomainRuleViolation('Unsupported customer activity event type.', 422, 'F3_INVALID_ACTIVITY_TYPE');
        }
        $id = (string) Str::uuid();
        $this->repository->insertActivityEvent([
            'id' => $id, 'workspace_id' => $data['workspace_id'], 'business_id' => $data['business_id'],
            'customer_id' => $data['customer_id'], 'event_type' => $eventType, 'channel' => $data['channel'] ?? null,
            'source_type' => 'MANUAL', 'source_reference' => $data['source_reference'] ?? null,
            'occurred_at' => $data['occurred_at'], 'amount' => $data['amount'] ?? null, 'currency' => $data['currency'] ?? null,
            'metadata' => isset($data['metadata']) ? json_encode($data['metadata'], JSON_THROW_ON_ERROR) : null,
            'recorded_by_user_id' => $data['user_id'], 'created_at' => now(),
        ]);
        return ['id' => $id, 'customer_id' => $data['customer_id'], 'event_type' => $eventType];
    }

    public function validatePost(array $data): array
    {
        foreach (['workspace_id', 'business_id', 'user_id', 'segment_key', 'name'] as $key) {
            if (!isset($data[$key]) || !is_string($data[$key]) || trim($data[$key]) === '') {
                throw new DomainRuleViolation($key.' is required.', 422, 'F3_REQUIRED_FIELD');
            }
        }
        if (!preg_match('/^[A-Z0-9_-]{2,80}$/', strtoupper($data['segment_key'])) || mb_strlen($data['name']) > 140
            || (isset($data['description']) && mb_strlen((string) $data['description']) > 4000)) {
            throw new DomainRuleViolation('Invalid customer segment.', 422, 'F3_INVALID_SEGMENT');
        }
        $criteria = $data['criteria'] ?? [];
        $allowed = ['min_orders', 'min_lifetime_revenue', 'min_average_order_value', 'currency',
            'max_days_since_last_purchase', 'min_days_since_last_purchase', 'first_purchase_after', 'first_purchase_before'];
        if (!is_array($criteria) || array_diff(array_keys($criteria), $allowed) !== []) {
            throw new DomainRuleViolation('Unsupported customer segment criteria.', 422, 'F3_INVALID_SEGMENT_CRITERIA');
        }
        foreach (['min_orders', 'max_days_since_last_purchase', 'min_days_since_last_purchase'] as $key) {
            if (isset($criteria[$key]) && (!is_numeric($criteria[$key]) || (float) $criteria[$key] !== (float) (int) $criteria[$key] || (int) $criteria[$key] < 0 || (int) $criteria[$key] > 10000)) {
                throw new DomainRuleViolation('Invalid customer segment threshold.', 422, 'F3_INVALID_SEGMENT_CRITERIA');
            }
        }
        foreach (['min_lifetime_revenue', 'min_average_order_value'] as $key) {
            if (isset($criteria[$key]) && (!is_numeric($criteria[$key]) || (float) $criteria[$key] < 0)) {
                throw new DomainRuleViolation('Invalid customer segment revenue threshold.', 422, 'F3_INVALID_SEGMENT_CRITERIA');
            }
        }
        if (isset($criteria['currency']) && (!is_string($criteria['currency']) || !preg_match('/^[A-Z]{3}$/', strtoupper($criteria['currency'])))) {
            throw new DomainRuleViolation('Invalid customer segment currency.', 422, 'F3_INVALID_SEGMENT_CRITERIA');
        }
        foreach (['first_purchase_after', 'first_purchase_before'] as $key) {
            if (isset($criteria[$key]) && !$this->validDate((string) $criteria[$key])) {
                throw new DomainRuleViolation('Invalid customer segment date.', 422, 'F3_INVALID_SEGMENT_CRITERIA');
            }
        }
        return $data;
    }

    public function validatePut(string $id, array $data): array
    {
        $current = $this->repository->segment((string) ($data['workspace_id'] ?? ''), (string) ($data['business_id'] ?? ''), $id);
        if ($current === null) throw new DomainRuleViolation('Customer segment not found.', 404, 'F3_SEGMENT_NOT_FOUND');
        $data['segment_key'] = (string) $current->segment_key;
        $data['name'] ??= (string) $current->name;
        $data['description'] ??= $current->description;
        $data['criteria'] ??= json_decode((string) $current->criteria, true) ?: [];
        return $this->validatePost($data);
    }

    public function validateDelete(string $id, string $workspace, string $business): object
    {
        $segment = $this->repository->segment($workspace, $business, $id);
        if ($segment === null) throw new DomainRuleViolation('Customer segment not found.', 404, 'F3_SEGMENT_NOT_FOUND');
        return $segment;
    }

    public function post(array $data): array
    {
        $data = $this->validatePost($data);
        $key = strtoupper($data['segment_key']);
        if ($this->repository->segmentKeyExists($data['workspace_id'], $data['business_id'], $key)) {
            throw new DomainRuleViolation('Segment key already exists.', 409, 'F3_SEGMENT_KEY_EXISTS');
        }
        $id = (string) Str::uuid();
        $this->repository->insertSegment([
            'id' => $id, 'workspace_id' => $data['workspace_id'], 'business_id' => $data['business_id'],
            'segment_key' => $key, 'name' => trim($data['name']), 'description' => $data['description'] ?? null,
            'criteria' => isset($data['criteria']) ? json_encode($data['criteria'], JSON_THROW_ON_ERROR) : null,
            'is_system' => false, 'active' => true, 'created_by_user_id' => $data['user_id'], 'created_at' => now(), 'updated_at' => now(),
        ]);
        return ['id' => $id, 'segment_key' => $key, 'name' => $data['name']];
    }

    public function put(string $id, array $data): array
    {
        $data = $this->validatePut($id, $data);
        $this->repository->updateSegment($data['workspace_id'], $data['business_id'], $id, [
            'name' => trim($data['name']), 'description' => $data['description'] ?? null,
            'criteria' => isset($data['criteria']) ? json_encode($data['criteria'], JSON_THROW_ON_ERROR) : null, 'updated_at' => now(),
        ]);
        return ['id' => $id, 'name' => $data['name']];
    }

    public function delete($id): bool
    {
        if (!is_array($id)) throw new DomainRuleViolation('Tenant-scoped segment identity is required.', 422, 'F3_DELETE_SCOPE_REQUIRED');
        $workspace = (string) $id['workspace_id'];
        $business = (string) $id['business_id'];
        $segmentId = (string) $id['id'];
        $this->validateDelete($segmentId, $workspace, $business);
        $this->repository->deactivateSegmentMemberships($workspace, $business, $segmentId);
        return $this->repository->updateSegment($workspace, $business, $segmentId, ['active' => false, 'updated_at' => now()]) > 0;
    }

    public function assignCustomer(string $workspace, string $business, string $transaction, ?string $customer): bool
    {
        if (!$this->repository->businessExists($workspace, $business)) throw new DomainRuleViolation('Business not found.', 404, 'F3_BUSINESS_NOT_FOUND');
        if ($customer !== null && !$this->repository->customerExists($workspace, $business, $customer)) {
            throw new DomainRuleViolation('Customer not found in this business.', 404, 'F3_CUSTOMER_NOT_FOUND');
        }
        if ($this->repository->assignCustomerToSale($workspace, $business, $transaction, $customer) === 0) {
            throw new DomainRuleViolation('Sales transaction not found.', 404, 'F3_SALE_NOT_FOUND');
        }
        return true;
    }

    public function identityReviews(string $workspace, string $business, ?string $status): array
    {
        return $this->repository->identityReviews($workspace, $business, $status)->all();
    }

    public function createIdentityReview(array $data): array
    {
        if ($data['customer_a_id'] === $data['customer_b_id']) throw new DomainRuleViolation('Select two different customers.', 422, 'F3_IDENTITY_SAME_CUSTOMER');
        $id = $this->repository->createIdentityReview($data['workspace_id'], $data['business_id'], $data['user_id'],
            $data['customer_a_id'], $data['customer_b_id'], $data['review_note'] ?? null);
        if ($id === '') throw new DomainRuleViolation('Customers are invalid or an open review already exists.', 409, 'F3_IDENTITY_REVIEW_CONFLICT');
        return ['id' => $id, 'status' => 'PENDING'];
    }

    public function rejectIdentityReview(string $workspace, string $business, string $reviewId, string $user): bool
    {
        if (!$this->repository->rejectIdentityReview($workspace, $business, $reviewId, $user)) {
            throw new DomainRuleViolation('Pending identity review not found.', 404, 'F3_IDENTITY_REVIEW_NOT_FOUND');
        }
        return true;
    }

    public function mergeIdentity(string $workspace, string $business, string $reviewId, string $targetCustomerId, string $user, string $reason): bool
    {
        if (trim($reason) === '') throw new DomainRuleViolation('A merge reason is required.', 422, 'F3_MERGE_REASON_REQUIRED');
        if (!$this->repository->mergeIdentity($workspace, $business, $reviewId, $targetCustomerId, $user, $reason)) {
            throw new DomainRuleViolation('Identity review or customer state is no longer valid.', 409, 'F3_IDENTITY_MERGE_CONFLICT');
        }
        return true;
    }

    public function reverseIdentityMerge(string $workspace, string $business, string $reviewId, string $user, string $reason): bool
    {
        if (trim($reason) === '') throw new DomainRuleViolation('A reversal reason is required.', 422, 'F3_MERGE_REVERSAL_REASON_REQUIRED');
        if (!$this->repository->reverseIdentityMerge($workspace, $business, $reviewId, $user, $reason)) {
            throw new DomainRuleViolation('Merged identity review not found.', 409, 'F3_IDENTITY_REVERSE_CONFLICT');
        }
        return true;
    }

    private function validDate(string $date): bool
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }
}
