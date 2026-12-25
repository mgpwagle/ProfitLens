<?php

namespace App\Repositories;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class F4CashFlowRepository
{
    private const OWNED_TABLES = [
        'f4_financial_accounts', 'f4_cash_transactions', 'f4_bank_statement_imports',
        'f4_bank_statement_lines', 'f4_reconciliation_matches', 'f4_cash_flow_forecasts',
        'business_transactions', 'business_payments', 'business_payment_allocations',
    ];

    public function listTable(string $table, string $workspaceId, string $businessId, array $filters = []): array
    {
        if (!in_array($table, self::OWNED_TABLES, true)) throw new \InvalidArgumentException('Table is not owned by F4.');
        $query = DB::table($table)->where('workspace_id', $workspaceId)->where('business_id', $businessId);
        if (isset($filters['id'])) $query->where('id', $filters['id']);
        if (isset($filters['status'])) $query->where($table === 'f4_bank_statement_lines' ? 'match_status' : 'status', $filters['status']);
        return $query->orderByDesc('created_at')->limit(500)->get()->all();
    }

    public function findTable(string $table, string $workspaceId, string $businessId, string $id): ?object
    {
        if (!in_array($table, self::OWNED_TABLES, true)) throw new \InvalidArgumentException('Table is not owned by F4.');
        return DB::table($table)->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $id)->first();
    }

    public function businessExists(string $workspaceId, string $businessId): bool
    {
        return DB::table('businesses')->where('workspace_id', $workspaceId)
            ->where('id', $businessId)->where('status', 'ACTIVE')->exists();
    }

    public function accounts(string $workspaceId, string $businessId): array
    {
        return DB::table('f4_financial_accounts')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->orderBy('account_name')->get()->all();
    }

    public function account(string $workspaceId, string $businessId, string $accountId, bool $lock = false): ?object
    {
        $query = DB::table('f4_financial_accounts')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $accountId);
        if ($lock) $query->lockForUpdate();
        return $query->first();
    }

    public function createAccount(array $data): object
    {
        $id = (string) Str::uuid();
        DB::table('f4_financial_accounts')->insert($data + ['id' => $id, 'created_at' => now()]);
        return (object) (['id' => $id] + $data);
    }

    public function transactions(string $workspaceId, string $businessId, array $filters = []): array
    {
        $query = DB::table('f4_cash_transactions')->join('f4_financial_accounts as a', function ($join): void {
            $join->on('a.id', '=', 'f4_cash_transactions.account_id')
                ->on('a.workspace_id', '=', 'f4_cash_transactions.workspace_id')
                ->on('a.business_id', '=', 'f4_cash_transactions.business_id');
        })->where('f4_cash_transactions.workspace_id', $workspaceId)
            ->where('f4_cash_transactions.business_id', $businessId)->where('f4_cash_transactions.status', 'POSTED')
            ->select('f4_cash_transactions.*', 'a.account_name');
        if (!empty($filters['from'])) $query->where('transaction_date', '>=', $filters['from']);
        if (!empty($filters['to'])) $query->where('transaction_date', '<=', $filters['to']);
        if (!empty($filters['account_id'])) $query->where('f4_cash_transactions.account_id', $filters['account_id']);
        if (!empty($filters['category'])) $query->where('f4_cash_transactions.category', $filters['category']);
        return $query->orderByDesc('transaction_date')->orderByDesc('created_at')
            ->limit(1000)->get()->all();
    }

    public function createTransaction(array $data): object
    {
        return DB::transaction(function () use ($data): object {
            $existing = DB::table('f4_cash_transactions')->where('workspace_id', $data['workspace_id'])
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                if ($existing->business_id !== $data['business_id']) {
                    throw new \DomainException('Idempotency key belongs to another business.');
                }
                foreach (['account_id', 'entry_type', 'direction', 'amount', 'currency', 'transaction_date'] as $field) {
                    if ($field === 'amount'
                        ? number_format((float) $existing->{$field}, 2, '.', '') !== number_format((float) $data[$field], 2, '.', '')
                        : (string) $existing->{$field} !== (string) $data[$field]) {
                        throw new \DomainException('Idempotency key was reused with a different cash transaction payload.');
                    }
                }
                return $existing;
            }
            $account = $this->account($data['workspace_id'], $data['business_id'], $data['account_id'], true);
            if (!$account || $account->status !== 'ACTIVE' || $account->currency !== $data['currency']) {
                throw new \DomainException('Account is unavailable or currency differs.');
            }
            $id = (string) Str::uuid();
            DB::table('f4_cash_transactions')->insert($data + [
                'id' => $id, 'status' => 'POSTED', 'created_at' => now(),
            ]);
            return DB::table('f4_cash_transactions')->where('workspace_id', $data['workspace_id'])
                ->where('id', $id)->first();
        });
    }

    public function transfer(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $existing = DB::table('f4_cash_transactions')->where('workspace_id', $data['workspace_id'])
                ->where('business_id', $data['business_id'])->where('transfer_group_id', $data['idempotency_key'])
                ->orderBy('direction')->get()->all();
            if ($existing !== []) {
                $out = collect($existing)->firstWhere('direction', 'OUT');
                $in = collect($existing)->firstWhere('direction', 'IN');
                if (count($existing) !== 2 || !$out || !$in
                    || $out->account_id !== $data['from_account_id'] || $in->account_id !== $data['to_account_id']
                    || number_format((float) $out->amount, 2, '.', '') !== number_format((float) $data['amount'], 2, '.', '')
                    || $out->currency !== $data['currency'] || $out->transaction_date !== $data['transaction_date']) {
                    throw new \DomainException('Transfer idempotency key was reused with a different payload.');
                }
                return ['transfer_group_id' => $data['idempotency_key'], 'transactions' => $existing, 'idempotent_replay' => true];
            }

            $accounts = DB::table('f4_financial_accounts')->where('workspace_id', $data['workspace_id'])
                ->where('business_id', $data['business_id'])
                ->whereIn('id', [$data['from_account_id'], $data['to_account_id']])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $from = $accounts->get($data['from_account_id']);
            $to = $accounts->get($data['to_account_id']);
            if (!$from || !$to || $from->status !== 'ACTIVE' || $to->status !== 'ACTIVE'
                || $from->currency !== $data['currency'] || $to->currency !== $data['currency']) {
                throw new \DomainException('Both transfer accounts must be active and use the transfer currency.');
            }
            $groupId = $data['idempotency_key'];
            $outId = (string) Str::uuid();
            $inId = (string) Str::uuid();
            $base = [
                'workspace_id' => $data['workspace_id'], 'business_id' => $data['business_id'],
                'amount' => $data['amount'], 'currency' => $data['currency'],
                'transaction_date' => $data['transaction_date'], 'reference' => $data['reference'] ?? null,
                'description' => $data['description'] ?? null, 'status' => 'POSTED',
                'transfer_group_id' => $groupId, 'created_by_user_id' => $data['created_by_user_id'],
                'created_at' => now(),
            ];
            DB::table('f4_cash_transactions')->insert(array_merge($base, [
                'id' => $outId, 'account_id' => $from->id, 'entry_type' => 'TRANSFER_OUT', 'category' => 'TRANSFER',
                'direction' => 'OUT', 'counterparty_name' => $to->account_name,
                'idempotency_key' => (string) Str::uuid(),
            ]));
            DB::table('f4_cash_transactions')->insert(array_merge($base, [
                'id' => $inId, 'account_id' => $to->id, 'entry_type' => 'TRANSFER_IN', 'category' => 'TRANSFER',
                'direction' => 'IN', 'counterparty_name' => $from->account_name,
                'idempotency_key' => (string) Str::uuid(),
            ]));
            return [
                'transfer_group_id' => $groupId,
                'transactions' => DB::table('f4_cash_transactions')->where('workspace_id', $data['workspace_id'])
                    ->where('business_id', $data['business_id'])->where('transfer_group_id', $groupId)->get()->all(),
                'idempotent_replay' => false,
            ];
        });
    }

    /** Convert an existing posted business payment into exactly one cashbook movement. */
    public function postBusinessPayment(string $workspaceId, string $businessId, string $paymentId, string $accountId, string $userId): object
    {
        return DB::transaction(function () use ($workspaceId, $businessId, $paymentId, $accountId, $userId): object {
            $payment = DB::table('business_payments')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $paymentId)->lockForUpdate()->first();
            if (!$payment || $payment->status !== 'POSTED') throw new \DomainException('Only posted business payments can be recorded in cash flow.');
            $account = $this->account($workspaceId, $businessId, $accountId, true);
            if (!$account || $account->status !== 'ACTIVE' || $account->currency !== $payment->currency) {
                throw new \DomainException('Financial account is unavailable or currency differs.');
            }
            $existing = DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('business_payment_id', $paymentId)->first();
            if ($existing) return $existing;
            $in = in_array($payment->payment_type, ['CUSTOMER_RECEIPT', 'SUPPLIER_REFUND'], true);
            $id = (string) Str::uuid();
            DB::table('f4_cash_transactions')->insert([
                'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'account_id' => $accountId, 'business_payment_id' => $paymentId,
                'entry_type' => $in ? 'RECEIPT' : 'PAYMENT', 'category' => $in ? 'RECEIPT' : 'PAYMENT', 'direction' => $in ? 'IN' : 'OUT',
                'amount' => $payment->amount, 'currency' => $payment->currency,
                'transaction_date' => $payment->payment_date, 'reference' => $payment->reference,
                'counterparty_name' => $payment->counterparty_name, 'description' => null,
                'status' => 'POSTED', 'idempotency_key' => (string) Str::uuid(),
                'created_by_user_id' => $userId, 'created_at' => now(),
            ]);
            DB::table('business_payments')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                ->where('id', $paymentId)->update(['financial_account_id' => $accountId]);
            return DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)->where('id', $id)->first();
        });
    }

    public function reverseBusinessPaymentMovement(string $workspaceId, string $businessId, string $paymentId, string $userId, string $reason): ?object
    {
        $cash = DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('business_payment_id', $paymentId)
            ->where('status', 'POSTED')->lockForUpdate()->first();
        if (!$cash) return null;
        return $this->reverseTransaction($workspaceId, $businessId, $cash->id, $userId, $reason, true);
    }

    public function reverseTransferGroup(string $workspaceId, string $businessId, string $groupId, string $userId, string $reason): array
    {
        return DB::transaction(function () use ($workspaceId, $businessId, $groupId, $userId, $reason): array {
            $originals = DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('transfer_group_id', $groupId)
                ->whereNull('reversal_of_cash_transaction_id')->orderBy('account_id')->lockForUpdate()->get()->all();
            if (count($originals) !== 2 || !in_array($originals[0]->entry_type, ['TRANSFER_IN', 'TRANSFER_OUT'], true)
                || !in_array($originals[1]->entry_type, ['TRANSFER_IN', 'TRANSFER_OUT'], true)) {
                throw new \DomainException('Transfer group is unavailable or incomplete.');
            }
            $reversals = [];
            foreach ($originals as $original) {
                $reversals[] = $this->reverseTransaction($workspaceId, $businessId, $original->id, $userId, $reason, false, true);
            }
            return ['transfer_group_id' => $groupId, 'reversals' => $reversals];
        });
    }

    /** Reversal is represented by a compensating posted entry; the original remains auditable. */
    public function reverseTransaction(string $workspaceId, string $businessId, string $transactionId, string $userId, string $reason, bool $allowLinkedPayment = false, bool $allowTransfer = false): object
    {
        return DB::transaction(function () use ($workspaceId, $businessId, $transactionId, $userId, $reason, $allowLinkedPayment, $allowTransfer): object {
            $original = DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $transactionId)->lockForUpdate()->first();
            if (!$original) throw new \DomainException('Cash transaction not found.');
            if ($original->entry_type === 'REVERSAL') throw new \DomainException('A reversal entry cannot itself be reversed.');
            $existing = DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)
                ->where('reversal_of_cash_transaction_id', $transactionId)->first();
            if ($existing) return $existing;
            if ($original->business_payment_id !== null && !$allowLinkedPayment) throw new \DomainException('Reverse the linked business payment through the payments workflow.');
            if (in_array($original->entry_type, ['TRANSFER_IN', 'TRANSFER_OUT'], true) && !$allowTransfer) throw new \DomainException('Reverse the paired transfer through the transfer reversal workflow.');
            $activeMatch = DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('cash_transaction_id', $transactionId)->where('status', 'MATCHED')->exists();
            if ($activeMatch) throw new \DomainException('Reverse the bank reconciliation before reversing this cash transaction.');
            if ($original->status !== 'POSTED') throw new \DomainException('Only posted cash transactions can be reversed.');
            $account = $this->account($workspaceId, $businessId, $original->account_id, true);
            if (!$account) throw new \DomainException('Financial account not found.');
            DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)->where('id', $transactionId)
                ->update(['reversed_by_user_id' => $userId, 'reversed_at' => now(), 'reversal_reason' => $reason]);
            $id = (string) Str::uuid();
            DB::table('f4_cash_transactions')->insert([
                'id' => $id, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'account_id' => $original->account_id, 'business_payment_id' => null,
                'reversal_of_cash_transaction_id' => $transactionId, 'transfer_group_id' => $original->transfer_group_id,
                'entry_type' => 'REVERSAL', 'category' => 'REVERSAL',
                'direction' => $original->direction === 'IN' ? 'OUT' : 'IN', 'amount' => $original->amount,
                'currency' => $original->currency, 'transaction_date' => now()->toDateString(),
                'reference' => $original->reference, 'counterparty_name' => $original->counterparty_name,
                'description' => 'Reversal: ' . $reason, 'status' => 'POSTED',
                'idempotency_key' => (string) Str::uuid(), 'created_by_user_id' => $userId, 'created_at' => now(),
            ]);
            return DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)->where('id', $id)->first();
        });
    }

    public function import(array $header, array $lines): object
    {
        return DB::transaction(function () use ($header, $lines): object {
            $old = DB::table('f4_bank_statement_imports')->where('workspace_id', $header['workspace_id'])
                ->where('business_id', $header['business_id'])->where('content_hash', $header['content_hash'])->first();
            if ($old) {
                if ($old->account_id !== $header['account_id']) throw new \DomainException('This statement file was already imported for another account.');
                return $old;
            }
            $account = $this->account($header['workspace_id'], $header['business_id'], $header['account_id'], true);
            if (!$account || $account->currency !== $header['currency']) throw new \DomainException('Statement account or currency is invalid.');
            $id = (string) Str::uuid();
            DB::table('f4_bank_statement_imports')->insert($header + ['id' => $id, 'status' => 'IMPORTED', 'created_at' => now()]);
            foreach ($lines as $index => $line) {
                DB::table('f4_bank_statement_lines')->insert($line + [
                    'id' => (string) Str::uuid(), 'workspace_id' => $header['workspace_id'],
                    'business_id' => $header['business_id'], 'statement_import_id' => $id,
                    'line_number' => $index + 1, 'currency' => $header['currency'],
                    'match_status' => 'UNMATCHED', 'created_at' => now(),
                ]);
            }
            return DB::table('f4_bank_statement_imports')->where('workspace_id', $header['workspace_id'])
                ->where('id', $id)->first();
        });
    }

    public function statements(string $workspaceId, string $businessId): array
    {
        return DB::table('f4_bank_statement_imports')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->orderByDesc('statement_end')->limit(100)->get()->all();
    }

    public function statementExists(string $workspaceId, string $businessId, string $statementId): bool
    {
        return DB::table('f4_bank_statement_imports')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('id', $statementId)->exists();
    }

    public function statementLines(string $workspaceId, string $businessId, string $statementId): array
    {
        return DB::table('f4_bank_statement_lines as l')
            ->leftJoin('f4_reconciliation_matches as m', function ($join): void {
                $join->on('m.workspace_id', '=', 'l.workspace_id')
                    ->on('m.business_id', '=', 'l.business_id')
                    ->on('m.statement_line_id', '=', 'l.id')
                    ->where('m.status', 'MATCHED');
            })
            ->leftJoin('f4_cash_transactions as c', function ($join): void {
                $join->on('c.workspace_id', '=', 'm.workspace_id')
                    ->on('c.business_id', '=', 'm.business_id')
                    ->on('c.id', '=', 'm.cash_transaction_id');
            })
            ->where('l.workspace_id', $workspaceId)->where('l.business_id', $businessId)
            ->where('l.statement_import_id', $statementId)
            ->select('l.*', 'm.id as reconciliation_match_id', 'm.status as reconciliation_status',
                'm.matched_at', 'm.reversed_at', 'c.id as cash_transaction_id',
                'c.entry_type as cash_entry_type', 'c.direction as cash_direction',
                'c.amount as cash_amount', 'c.transaction_date as cash_transaction_date')
            ->orderBy('l.line_number')->limit(5000)->get()->all();
    }

    public function reconciliationMatches(string $workspaceId, string $businessId, array $filters = []): array
    {
        $query = DB::table('f4_reconciliation_matches as m')
            ->join('f4_bank_statement_lines as l', function ($join): void {
                $join->on('l.workspace_id', '=', 'm.workspace_id')
                    ->on('l.business_id', '=', 'm.business_id')
                    ->on('l.id', '=', 'm.statement_line_id');
            })
            ->join('f4_cash_transactions as c', function ($join): void {
                $join->on('c.workspace_id', '=', 'm.workspace_id')
                    ->on('c.business_id', '=', 'm.business_id')
                    ->on('c.id', '=', 'm.cash_transaction_id');
            })
            ->where('m.workspace_id', $workspaceId)->where('m.business_id', $businessId);
        if (!empty($filters['status'])) $query->where('m.status', $filters['status']);
        if (!empty($filters['statement_id'])) $query->where('l.statement_import_id', $filters['statement_id']);
        return $query->select('m.*', 'l.line_number', 'l.posted_on', 'l.description as bank_description',
            'l.debit_amount', 'l.credit_amount', 'l.bank_reference', 'c.account_id',
            'c.entry_type', 'c.direction', 'c.amount as cash_amount', 'c.currency as cash_currency',
            'c.transaction_date as cash_transaction_date')
            ->orderByDesc('m.matched_at')->limit(1000)->get()->all();
    }

    public function reconcile(string $workspaceId, string $businessId, string $statementId, string $lineId, string $transactionId, string $userId): object
    {
        return DB::transaction(function () use ($workspaceId, $businessId, $statementId, $lineId, $transactionId, $userId): object {
            $cashReference = DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $transactionId)->first();
            if (!$cashReference) throw new \DomainException('Cash transaction not found.');
            if ($cashReference->business_payment_id !== null) {
                $payment = DB::table('business_payments')->where('workspace_id', $workspaceId)
                    ->where('business_id', $businessId)->where('id', $cashReference->business_payment_id)
                    ->lockForUpdate()->first();
                if (!$payment || $payment->status !== 'POSTED') throw new \DomainException('Linked payment is not posted.');
            }
            $line = DB::table('f4_bank_statement_lines')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('statement_import_id', $statementId)
                ->where('id', $lineId)->lockForUpdate()->first();
            $cash = DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $transactionId)->where('status', 'POSTED')
                ->whereNull('reversed_at')->lockForUpdate()->first();
            $statement = DB::table('f4_bank_statement_imports')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $statementId)->first();
            if (!$line || !$cash || !$statement) {
                throw new \DomainException('Statement line or cash transaction unavailable.');
            }
            $sameMatch = DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('statement_line_id', $lineId)
                ->where('cash_transaction_id', $transactionId)->where('status', 'MATCHED')->first();
            if ($sameMatch) return $sameMatch;
            if ($line->match_status === 'MATCHED') throw new \DomainException('Statement line is already reconciled.');
            if ($statement->account_id !== $cash->account_id) {
                throw new \DomainException('Bank statement and cash transaction must belong to the same financial account.');
            }
            $alreadyMatched = DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('cash_transaction_id', $transactionId)
                ->where('status', 'MATCHED')->exists();
            if ($alreadyMatched) throw new \DomainException('Cash transaction is already reconciled to another statement line.');
            $bankAmount = BigDecimal::of((string) $line->credit_amount)
                ->minus(BigDecimal::of((string) $line->debit_amount))->toScale(2, RoundingMode::HALF_UP);
            $bookAmount = BigDecimal::of((string) $cash->amount);
            if ($cash->direction === 'OUT') $bookAmount = $bookAmount->negated();
            if (!$bankAmount->isEqualTo($bookAmount) || $line->currency !== $cash->currency
                || $line->posted_on !== $cash->transaction_date) {
                throw new \DomainException('Amount, currency and date must match.');
            }
            $match = DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)
                ->where('statement_line_id', $lineId)->where('cash_transaction_id', $transactionId)->lockForUpdate()->first();
            if ($match && $match->status === 'MATCHED') return $match;
            if ($match) {
                DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)->where('id', $match->id)
                    ->update(['status' => 'MATCHED', 'matched_by_user_id' => $userId, 'matched_at' => now(),
                        'reversed_at' => null, 'reversed_by_user_id' => null, 'reversal_reason' => null]);
                $matchId = $match->id;
            } else {
                $matchId = (string) Str::uuid();
                DB::table('f4_reconciliation_matches')->insert([
                    'id' => $matchId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                    'statement_line_id' => $lineId, 'cash_transaction_id' => $transactionId,
                    'matched_amount' => $bankAmount->abs()->toScale(2, RoundingMode::HALF_UP)->__toString(), 'status' => 'MATCHED',
                    'matched_by_user_id' => $userId, 'matched_at' => now(),
                ]);
            }
            DB::table('f4_bank_statement_lines')->where('workspace_id', $workspaceId)->where('id', $lineId)
                ->update(['match_status' => 'MATCHED']);
            if ($cash->business_payment_id !== null) {
                DB::table('business_payments')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                    ->where('id', $cash->business_payment_id)->update(['reconciliation_status' => 'RECONCILED']);
            }
            return DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)->where('id', $matchId)->first();
        });
    }

    public function reverseReconciliation(string $workspaceId, string $businessId, string $matchId, string $userId, string $reason): object
    {
        return DB::transaction(function () use ($workspaceId, $businessId, $matchId, $userId, $reason): object {
            $matchReference = DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $matchId)->first();
            if (!$matchReference) throw new \DomainException('Reconciliation match not found.');

            $cashReference = DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $matchReference->cash_transaction_id)->first();
            if (!$cashReference) throw new \DomainException('Cash transaction not found.');
            if ($cashReference->business_payment_id !== null) {
                DB::table('business_payments')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                    ->where('id', $cashReference->business_payment_id)->lockForUpdate()->first();
            }
            // For linked payments, acquire the payment lock before line/cash locks,
            // matching the payment-reversal workflow's lock order.
            $line = DB::table('f4_bank_statement_lines')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $matchReference->statement_line_id)
                ->lockForUpdate()->first();
            $cash = DB::table('f4_cash_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $matchReference->cash_transaction_id)
                ->lockForUpdate()->first();
            $match = DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $matchId)->lockForUpdate()->first();
            if (!$line || !$cash || !$match) throw new \DomainException('Reconciliation records are unavailable.');
            if ($match->status === 'REVERSED') return $match;

            DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)->where('id', $matchId)
                ->update(['status' => 'REVERSED', 'reversed_at' => now(), 'reversed_by_user_id' => $userId, 'reversal_reason' => $reason]);
            DB::table('f4_bank_statement_lines')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                ->where('id', $line->id)->update(['match_status' => 'UNMATCHED']);
            if ($cash->business_payment_id !== null) {
                DB::table('business_payments')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                    ->where('id', $cash->business_payment_id)->update([
                        'reconciliation_status' => 'UNRECONCILED', 'bank_reference' => null, 'bank_date' => null,
                        'bank_amount' => null, 'reconciled_by_user_id' => null, 'reconciled_at' => null,
                        'reconciliation_note' => null,
                    ]);
            }
            return DB::table('f4_reconciliation_matches')->where('workspace_id', $workspaceId)->where('id', $matchId)->first();
        });
    }

    public function forecasts(string $workspaceId, string $businessId, array $filters = []): array
    {
        $query = DB::table('f4_cash_flow_forecasts')->where('workspace_id', $workspaceId)
            ->where('business_id', $businessId)->where('status', 'OPEN');
        if (!empty($filters['from'])) $query->where('expected_date', '>=', $filters['from']);
        if (!empty($filters['to'])) $query->where('expected_date', '<=', $filters['to']);
        if (!empty($filters['currency'])) $query->where('currency', $filters['currency']);
        return $query->orderBy('expected_date')->orderBy('created_at')->limit(2000)->get()->all();
    }

    public function createForecast(array $data): object
    {
        if (!empty($data['account_id'])) {
            $account = $this->account($data['workspace_id'], $data['business_id'], $data['account_id']);
            if (!$account || $account->status !== 'ACTIVE' || $account->currency !== $data['currency']) {
                throw new \DomainException('Forecast account is unavailable or currency differs.');
            }
        }
        $id = (string) Str::uuid();
        DB::table('f4_cash_flow_forecasts')->insert($data + ['id' => $id, 'status' => 'OPEN', 'created_at' => now()]);
        return DB::table('f4_cash_flow_forecasts')->where('workspace_id', $data['workspace_id'])
            ->where('business_id', $data['business_id'])->where('id', $id)->first();
    }

    public function forecastSummary(string $workspaceId, string $businessId, array $filters = []): array
    {
        $rows = $this->forecasts($workspaceId, $businessId, $filters);
        $totals = [];
        foreach ($rows as $row) {
            $currency = $row->currency;
            $totals[$currency] ??= [
                'expected_inflows' => BigDecimal::zero(),
                'expected_outflows' => BigDecimal::zero(),
                'net_forecast' => BigDecimal::zero(),
            ];
            $weighted = BigDecimal::of((string) $row->amount)
                ->multipliedBy(BigDecimal::of((string) $row->confidence))
                ->dividedBy(100, 2, RoundingMode::HALF_UP);
            $key = $row->direction === 'IN' ? 'expected_inflows' : 'expected_outflows';
            $totals[$currency][$key] = $totals[$currency][$key]->plus($weighted);
            $totals[$currency]['net_forecast'] = $totals[$currency]['expected_inflows']
                ->minus($totals[$currency]['expected_outflows']);
        }
        foreach ($totals as &$currencyTotals) {
            foreach ($currencyTotals as $key => $value) {
                $currencyTotals[$key] = $value->toScale(2, RoundingMode::HALF_UP)->__toString();
            }
        }
        unset($currencyTotals);
        return [
            'forecast_only' => true, 'currency_totals' => $totals, 'items' => $rows,
            'item_limit' => 2000, 'history_may_be_truncated' => count($rows) >= 2000,
        ];
    }

    public function accountBalances(string $workspaceId, string $businessId): array
    {
        $accounts = $this->accounts($workspaceId, $businessId);
        $totals = DB::table('f4_cash_transactions as t')
            ->join('f4_financial_accounts as a', function ($join): void {
                $join->on('a.id', '=', 't.account_id')->on('a.workspace_id', '=', 't.workspace_id')
                    ->on('a.business_id', '=', 't.business_id');
            })
            ->select('t.account_id', 't.currency', DB::raw("SUM(CASE WHEN t.direction = 'IN' THEN t.amount ELSE -t.amount END) AS balance"))
            ->where('t.workspace_id', $workspaceId)->where('t.business_id', $businessId)->where('t.status', 'POSTED')
            ->where(function ($query): void {
                $query->whereNull('a.opening_balance_date')
                    ->orWhereColumn('t.transaction_date', '>=', 'a.opening_balance_date');
            })
            ->groupBy('t.account_id', 't.currency')->get()->keyBy('account_id');
        foreach ($accounts as $account) {
            $movementBalance = BigDecimal::of(isset($totals[$account->id]) ? (string) $totals[$account->id]->balance : '0.00');
            $openingBalance = $account->opening_balance === null
                ? BigDecimal::zero()
                : BigDecimal::of((string) $account->opening_balance);
            $account->book_balance = $openingBalance->plus($movementBalance)
                ->toScale(2, RoundingMode::HALF_UP)->__toString();
            $account->balance_complete = $account->opening_balance !== null;
            $account->balance_basis = $account->balance_complete
                ? 'OPENING_BALANCE_PLUS_POSTED_MOVEMENTS'
                : 'POSTED_MOVEMENTS_ONLY';
        }
        return $accounts;
    }

    public function setInvoiceDueDate(string $workspaceId, string $businessId, string $invoiceId, ?string $dueDate): object
    {
        return DB::transaction(function () use ($workspaceId, $businessId, $invoiceId, $dueDate): object {
            $invoice = DB::table('business_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $invoiceId)
                ->whereIn('transaction_type', ['SALE', 'PURCHASE'])->where('status', 'RECORDED')
                ->lockForUpdate()->first();
            if (!$invoice) throw new \DomainException('Recorded sale or purchase invoice not found.');
            DB::table('business_transactions')->where('workspace_id', $workspaceId)->where('business_id', $businessId)
                ->where('id', $invoiceId)->update(['due_date' => $dueDate]);
            return DB::table('business_transactions')->where('workspace_id', $workspaceId)
                ->where('business_id', $businessId)->where('id', $invoiceId)->first();
        });
    }

    public function receivablesPayablesAgeing(string $workspaceId, string $businessId, string $asOf): array
    {
        $allocations = DB::table('business_payment_allocations')
            ->select('workspace_id', 'business_id', 'invoice_transaction_id')
            ->selectRaw("SUM(CASE WHEN allocation_type = 'PAYMENT' THEN amount ELSE 0 END) AS paid_amount")
            ->selectRaw("SUM(CASE WHEN allocation_type = 'CREDIT_NOTE' THEN amount ELSE 0 END) AS credit_amount")
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('status', 'POSTED')
            ->groupBy('workspace_id', 'business_id', 'invoice_transaction_id');

        $base = DB::table('business_transactions as t')
            ->leftJoinSub($allocations, 'a', function ($join): void {
                $join->on('a.workspace_id', '=', 't.workspace_id')
                    ->on('a.business_id', '=', 't.business_id')
                    ->on('a.invoice_transaction_id', '=', 't.id');
            })
            ->where('t.workspace_id', $workspaceId)->where('t.business_id', $businessId)
            ->whereIn('t.transaction_type', ['SALE', 'PURCHASE'])->where('t.status', 'RECORDED');

        $rows = (clone $base)->whereNotNull('t.due_date')
            ->select('t.id', 't.transaction_type', 't.counterparty_name', 't.invoice_number',
                't.transaction_date', 't.due_date', 't.currency', 't.grand_total')
            ->selectRaw('COALESCE(a.paid_amount, 0) AS paid_amount')
            ->selectRaw('COALESCE(a.credit_amount, 0) AS credit_amount')
            ->orderBy('t.due_date')->get();

        $asOfDate = new \DateTimeImmutable($asOf);
        $buckets = ['CURRENT', '1_30_DAYS', '31_60_DAYS', '61_90_DAYS', 'OVER_90_DAYS'];
        $totals = ['RECEIVABLES' => [], 'PAYABLES' => []];
        $items = ['RECEIVABLES' => [], 'PAYABLES' => []];
        foreach ($rows as $row) {
            $outstanding = BigDecimal::of((string) $row->grand_total)
                ->minus(BigDecimal::of((string) $row->paid_amount))
                ->minus(BigDecimal::of((string) $row->credit_amount));
            if (!$outstanding->isPositive()) continue;
            $type = $row->transaction_type === 'SALE' ? 'RECEIVABLES' : 'PAYABLES';
            $currency = $row->currency;
            $totals[$type][$currency] ??= array_fill_keys($buckets, BigDecimal::zero()) + [
                'total_outstanding' => BigDecimal::zero(), 'invoice_count' => 0,
            ];
            $dueDate = new \DateTimeImmutable((string) $row->due_date);
            $daysOverdue = $dueDate < $asOfDate ? $dueDate->diff($asOfDate)->days : 0;
            $bucket = $daysOverdue === 0 ? 'CURRENT'
                : ($daysOverdue <= 30 ? '1_30_DAYS'
                    : ($daysOverdue <= 60 ? '31_60_DAYS'
                        : ($daysOverdue <= 90 ? '61_90_DAYS' : 'OVER_90_DAYS')));
            $totals[$type][$currency][$bucket] = $totals[$type][$currency][$bucket]->plus($outstanding);
            $totals[$type][$currency]['total_outstanding'] = $totals[$type][$currency]['total_outstanding']->plus($outstanding);
            $totals[$type][$currency]['invoice_count']++;
            $items[$type][] = [
                'invoice_id' => $row->id, 'invoice_number' => $row->invoice_number,
                'counterparty_name' => $row->counterparty_name, 'transaction_date' => $row->transaction_date,
                'due_date' => $row->due_date, 'currency' => $currency,
                'invoice_total' => (string) $row->grand_total, 'paid_amount' => (string) $row->paid_amount,
                'credit_adjustment' => (string) $row->credit_amount,
                'outstanding_amount' => $outstanding->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'days_overdue' => $daysOverdue, 'ageing_bucket' => $bucket,
            ];
        }

        $missingDueDate = ['RECEIVABLES' => [], 'PAYABLES' => []];
        $missingRows = (clone $base)->whereNull('t.due_date')
            ->select('t.transaction_type', 't.currency', 't.grand_total')
            ->selectRaw('COALESCE(a.paid_amount, 0) AS paid_amount')
            ->selectRaw('COALESCE(a.credit_amount, 0) AS credit_amount')->get();
        foreach ($missingRows as $row) {
            $outstanding = BigDecimal::of((string) $row->grand_total)
                ->minus(BigDecimal::of((string) $row->paid_amount))
                ->minus(BigDecimal::of((string) $row->credit_amount));
            if (!$outstanding->isPositive()) continue;
            $type = $row->transaction_type === 'SALE' ? 'RECEIVABLES' : 'PAYABLES';
            $missingDueDate[$type][$row->currency] ??= ['invoice_count' => 0, 'outstanding_amount' => BigDecimal::zero()];
            $missingDueDate[$type][$row->currency]['invoice_count']++;
            $missingDueDate[$type][$row->currency]['outstanding_amount'] =
                $missingDueDate[$type][$row->currency]['outstanding_amount']->plus($outstanding);
        }

        foreach ($totals as &$currencies) {
            foreach ($currencies as &$values) {
                foreach ($buckets as $bucket) $values[$bucket] = $values[$bucket]->toScale(2, RoundingMode::HALF_UP)->__toString();
                $values['total_outstanding'] = $values['total_outstanding']->toScale(2, RoundingMode::HALF_UP)->__toString();
            }
            unset($values);
        }
        unset($currencies);
        foreach ($missingDueDate as &$currencies) {
            foreach ($currencies as &$values) {
                $values['outstanding_amount'] = $values['outstanding_amount']->toScale(2, RoundingMode::HALF_UP)->__toString();
            }
            unset($values);
        }
        unset($currencies);

        return [
            'as_of' => $asOf, 'ageing_available' => count($rows) > 0,
            'receivables' => ['currency_totals' => $totals['RECEIVABLES'], 'invoices' => $items['RECEIVABLES']],
            'payables' => ['currency_totals' => $totals['PAYABLES'], 'invoices' => $items['PAYABLES']],
            'missing_due_date' => $missingDueDate,
            'note' => 'Only recorded invoices with due dates and posted allocations are aged. Missing due dates are excluded from buckets.',
        ];
    }

    public function obligationOutlook(string $workspaceId, string $businessId, int $days): array
    {
        $asOf = now()->toDateString();
        $through = (new \DateTimeImmutable($asOf))->modify('+' . $days . ' days')->format('Y-m-d');
        $allocations = DB::table('business_payment_allocations')
            ->select('workspace_id', 'business_id', 'invoice_transaction_id')
            ->selectRaw("SUM(CASE WHEN allocation_type = 'PAYMENT' THEN amount ELSE 0 END) AS paid_amount")
            ->selectRaw("SUM(CASE WHEN allocation_type = 'CREDIT_NOTE' THEN amount ELSE 0 END) AS credit_amount")
            ->where('workspace_id', $workspaceId)->where('business_id', $businessId)
            ->where('status', 'POSTED')
            ->groupBy('workspace_id', 'business_id', 'invoice_transaction_id');
        $rows = DB::table('business_transactions as t')
            ->leftJoinSub($allocations, 'a', function ($join): void {
                $join->on('a.workspace_id', '=', 't.workspace_id')
                    ->on('a.business_id', '=', 't.business_id')
                    ->on('a.invoice_transaction_id', '=', 't.id');
            })
            ->where('t.workspace_id', $workspaceId)->where('t.business_id', $businessId)
            ->whereIn('t.transaction_type', ['SALE', 'PURCHASE'])->where('t.status', 'RECORDED')
            ->where('t.due_date', '<=', $through)
            ->select('t.transaction_type', 't.currency', 't.grand_total')
            ->selectRaw('COALESCE(a.paid_amount, 0) AS paid_amount')
            ->selectRaw('COALESCE(a.credit_amount, 0) AS credit_amount')->get();

        $totals = [];
        foreach ($rows as $row) {
            $currency = $row->currency;
            $totals[$currency] ??= ['due_receivables' => BigDecimal::zero(), 'due_payables' => BigDecimal::zero()];
            $outstanding = BigDecimal::of((string) $row->grand_total)
                ->minus(BigDecimal::of((string) $row->paid_amount))
                ->minus(BigDecimal::of((string) $row->credit_amount));
            if (!$outstanding->isPositive()) continue;
            $key = $row->transaction_type === 'SALE' ? 'due_receivables' : 'due_payables';
            $totals[$currency][$key] = $totals[$currency][$key]->plus($outstanding);
        }

        $accountsByCurrency = [];
        foreach ($this->accountBalances($workspaceId, $businessId) as $account) {
            if ($account->status !== 'ACTIVE') continue;
            $currency = $account->currency;
            $accountsByCurrency[$currency] ??= [
                'current_cash_balance' => BigDecimal::zero(), 'account_count' => 0, 'incomplete_account_count' => 0,
            ];
            $accountsByCurrency[$currency]['account_count']++;
            if ($account->balance_complete) {
                $accountsByCurrency[$currency]['current_cash_balance'] =
                    $accountsByCurrency[$currency]['current_cash_balance']->plus(BigDecimal::of((string) $account->book_balance));
            } else {
                $accountsByCurrency[$currency]['incomplete_account_count']++;
            }
        }

        $currencies = array_unique(array_merge(array_keys($totals), array_keys($accountsByCurrency)));
        $outlook = [];
        foreach ($currencies as $currency) {
            $due = $totals[$currency] ?? ['due_receivables' => BigDecimal::zero(), 'due_payables' => BigDecimal::zero()];
            $cash = $accountsByCurrency[$currency] ?? [
                'current_cash_balance' => BigDecimal::zero(), 'account_count' => 0, 'incomplete_account_count' => 0,
            ];
            $net = $due['due_receivables']->minus($due['due_payables']);
            $complete = $cash['account_count'] > 0 && $cash['incomplete_account_count'] === 0;
            $row = [
                'currency' => $currency,
                'current_cash_balance' => $complete ? $cash['current_cash_balance']->toScale(2, RoundingMode::HALF_UP)->__toString() : null,
                'due_receivables' => $due['due_receivables']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'due_payables' => $due['due_payables']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'net_obligations' => $net->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'cash_position_complete' => $complete,
                'projected_closing_cash' => $complete
                    ? $cash['current_cash_balance']->plus($net)->toScale(2, RoundingMode::HALF_UP)->__toString()
                    : null,
            ];
            $outlook[] = $row;
        }

        return [
            'status' => $outlook === [] ? 'NO_DUE_DATED_OBLIGATIONS_OR_ACCOUNTS' : 'ASSUMPTION_BASED',
            'as_of' => $asOf, 'through' => $through, 'days' => $days,
            'items' => $outlook,
            'assumptions' => [
                'basis' => 'Recorded SALE and PURCHASE invoices with due dates, less posted payment and credit-note allocations.',
                'settlement_timing' => 'Assumes due invoices settle on their due date; this is not a payment prediction.',
                'cash_position' => 'Projected closing cash is shown only when every active tracked account in that currency has an explicit opening balance plus posted movements.',
                'exclusions' => ['Unposted invoices', 'Invoices without due dates', 'Manual forecast items', 'Unmatched bank statement lines'],
            ],
        ];
    }

    public function dashboard(string $workspaceId, string $businessId, array $filters): array
    {
        $rows = $this->transactions($workspaceId, $businessId, $filters);
        $totals = [];
        foreach ($rows as $row) {
            $currency = $row->currency;
            $totals[$currency] ??= [
                'inflows' => BigDecimal::zero(),
                'outflows' => BigDecimal::zero(),
                'net' => BigDecimal::zero(),
            ];
            $key = $row->direction === 'IN' ? 'inflows' : 'outflows';
            $totals[$currency][$key] = $totals[$currency][$key]->plus(BigDecimal::of((string) $row->amount));
            $totals[$currency]['net'] = $totals[$currency]['inflows']->minus($totals[$currency]['outflows']);
        }
        $breakdowns = ['by_account' => [], 'by_category' => [], 'by_date' => []];
        foreach ($rows as $row) {
            $keys = [
                'by_account' => (string) $row->account_id . '|' . (string) $row->account_name,
                'by_category' => (string) ($row->category ?: $row->entry_type),
                'by_date' => (string) $row->transaction_date,
            ];
            foreach ($keys as $group => $key) {
                $breakdowns[$group][$key][$row->currency] ??= [
                    'inflows' => BigDecimal::zero(), 'outflows' => BigDecimal::zero(), 'net' => BigDecimal::zero(),
                ];
                $directionKey = $row->direction === 'IN' ? 'inflows' : 'outflows';
                $breakdowns[$group][$key][$row->currency][$directionKey] =
                    $breakdowns[$group][$key][$row->currency][$directionKey]->plus(BigDecimal::of((string) $row->amount));
                $breakdowns[$group][$key][$row->currency]['net'] =
                    $breakdowns[$group][$key][$row->currency]['inflows']->minus($breakdowns[$group][$key][$row->currency]['outflows']);
            }
        }
        foreach ($totals as &$currencyTotals) {
            foreach ($currencyTotals as $key => $value) {
                $currencyTotals[$key] = $value->toScale(2, RoundingMode::HALF_UP)->__toString();
            }
        }
        unset($currencyTotals);
        foreach ($breakdowns as &$groupRows) {
            foreach ($groupRows as &$currencies) {
                foreach ($currencies as &$values) {
                    foreach ($values as $key => $value) $values[$key] = $value->toScale(2, RoundingMode::HALF_UP)->__toString();
                }
                unset($values);
            }
            unset($currencies);
        }
        unset($groupRows);
        return [
            'actuals_only' => true,
            'currency_totals' => $totals,
            'breakdowns' => $breakdowns,
            'accounts' => $this->accountBalances($workspaceId, $businessId),
            'transactions' => $rows,
            'transaction_limit' => 1000,
            'history_may_be_truncated' => count($rows) >= 1000,
            'receivables_payables_ageing' => $this->receivablesPayablesAgeing($workspaceId, $businessId, now()->toDateString()),
            'obligation_outlook' => $this->obligationOutlook($workspaceId, $businessId, (int) ($filters['outlook_days'] ?? 30)),
        ];
    }
}
