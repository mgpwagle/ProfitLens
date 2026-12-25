<?php

namespace App\BusinessObjects\Features;

use App\Domain\Exceptions\DomainRuleViolation;
use App\Repositories\F4CashFlowRepository;
use Illuminate\Support\Str;

final class F4CashFlowBusinessObject
{
    public function __construct(private readonly F4CashFlowRepository $repo) {}

    public function tableNames(): array
    {
        return ['f4_financial_accounts', 'f4_cash_transactions', 'f4_bank_statement_imports',
            'f4_bank_statement_lines', 'f4_reconciliation_matches', 'f4_cash_flow_forecasts', 'business_transactions', 'business_payments', 'business_payment_allocations'];
    }

    private function scope(string $workspaceId, string $businessId): void
    {
        if (!$this->repo->businessExists($workspaceId, $businessId)) {
            throw new DomainRuleViolation('Business not found.', 404, 'F4_BUSINESS_NOT_FOUND');
        }
    }

    private function rejectRepositoryRule(\DomainException $exception, string $code = 'F4_OPERATION_REJECTED'): never
    {
        throw new DomainRuleViolation($exception->getMessage(), 409, $code);
    }

    public function listTable(string $table, string $workspaceId, string $businessId, array $filters = []): array
    {
        $this->scope($workspaceId, $businessId);
        if (!in_array($table, $this->tableNames(), true)) {
            throw new DomainRuleViolation('Table is not owned by F4.', 404, 'F4_TABLE_NOT_FOUND');
        }
        return $this->repo->listTable($table, $workspaceId, $businessId, $filters);
    }

    public function findTable(string $table, string $workspaceId, string $businessId, string $id): object
    {
        $this->scope($workspaceId, $businessId);
        if (!in_array($table, $this->tableNames(), true)) {
            throw new DomainRuleViolation('Table is not owned by F4.', 404, 'F4_TABLE_NOT_FOUND');
        }
        $record = $this->repo->findTable($table, $workspaceId, $businessId, $id);
        if (!$record) throw new DomainRuleViolation('Record not found.', 404, 'F4_RECORD_NOT_FOUND');
        return $record;
    }

    public function accounts(string $workspaceId, string $businessId): array
    {
        $this->scope($workspaceId, $businessId);
        return $this->repo->accountBalances($workspaceId, $businessId);
    }

    public function dashboard(string $workspaceId, string $businessId, array $filters): array
    {
        $this->scope($workspaceId, $businessId);
        return $this->repo->dashboard($workspaceId, $businessId, $filters);
    }

    public function transactions(string $workspaceId, string $businessId, array $filters): array
    {
        $this->scope($workspaceId, $businessId);
        return $this->repo->transactions($workspaceId, $businessId, $filters);
    }

    public function setInvoiceDueDate(string $workspaceId, string $businessId, string $invoiceId, ?string $dueDate): object
    {
        $this->scope($workspaceId, $businessId);
        if ($dueDate !== null) {
            $parts = explode('-', $dueDate);
            if (count($parts) !== 3 || !checkdate((int) ($parts[1] ?? 0), (int) ($parts[2] ?? 0), (int) ($parts[0] ?? 0))) {
                throw new DomainRuleViolation('Due date must be a valid YYYY-MM-DD date.', 422, 'F4_INVALID_DUE_DATE');
            }
        }
        try {
            return $this->repo->setInvoiceDueDate($workspaceId, $businessId, $invoiceId, $dueDate);
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_DUE_DATE_UPDATE_REJECTED');
        }
    }

    public function forecastSummary(string $workspaceId, string $businessId, array $filters): array
    {
        $this->scope($workspaceId, $businessId);
        return $this->repo->forecastSummary($workspaceId, $businessId, $filters);
    }

    public function createForecast(array $data): object
    {
        $this->scope($data['workspace_id'], $data['business_id']);
        if (!in_array($data['direction'], ['IN', 'OUT'], true) || (float) $data['amount'] <= 0
            || !preg_match('/^[A-Z]{3}$/', $data['currency'])
            || (float) $data['confidence'] < 0 || (float) $data['confidence'] > 100
            || trim($data['category']) === '') {
            throw new DomainRuleViolation('Invalid cash flow forecast item.', 422, 'F4_INVALID_FORECAST');
        }
        $data['currency'] = strtoupper($data['currency']);
        $data['created_by_user_id'] = $data['user_id'];
        unset($data['user_id']);
        try {
            return $this->repo->createForecast($data);
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_FORECAST_REJECTED');
        }
    }

    public function createAccount(array $data): object
    {
        $this->scope($data['workspace_id'], $data['business_id']);
        if (!in_array($data['account_type'], ['CASH', 'BANK', 'WALLET', 'OTHER'], true)
            || trim($data['account_code']) === '' || trim($data['account_name']) === '') {
            throw new DomainRuleViolation('Invalid financial account details.', 422, 'F4_INVALID_ACCOUNT');
        }
        if ((($data['opening_balance'] ?? null) === null) !== empty($data['opening_balance_date'])) {
            throw new DomainRuleViolation('Opening balance date is required when an opening balance is supplied.', 422, 'F4_INVALID_OPENING_BALANCE');
        }
        $data['currency'] = strtoupper($data['currency']);
        $data['status'] = 'ACTIVE';
        $data['created_by_user_id'] = $data['user_id'];
        unset($data['user_id']);
        try {
            return $this->repo->createAccount($data);
        } catch (\Illuminate\Database\QueryException) {
            throw new DomainRuleViolation('Account code already exists.', 409, 'F4_DUPLICATE_ACCOUNT');
        }
    }

    public function createTransaction(array $data): object
    {
        $this->scope($data['workspace_id'], $data['business_id']);
        $directions = ['RECEIPT' => 'IN', 'PAYMENT' => 'OUT'];
        $validType = in_array($data['entry_type'], ['RECEIPT', 'PAYMENT', 'ADJUSTMENT'], true);
        $validDirection = in_array($data['direction'], ['IN', 'OUT'], true);
        $consistent = $data['entry_type'] === 'ADJUSTMENT'
            ? $validDirection : ($directions[$data['entry_type']] ?? null) === $data['direction'];
        if (!$validType || !$validDirection || !$consistent || (float) $data['amount'] <= 0
            || !preg_match('/^[A-Z]{3}$/', $data['currency'])) {
            throw new DomainRuleViolation('Invalid cash transaction or entry direction.', 422, 'F4_INVALID_CASH_TRANSACTION');
        }
        $data['currency'] = strtoupper($data['currency']);
        $data['idempotency_key'] = $data['idempotency_key'] ?? (string) Str::uuid();
        $data['created_by_user_id'] = $data['user_id'];
        unset($data['user_id']);
        try {
            return $this->repo->createTransaction($data);
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_CASH_TRANSACTION_REJECTED');
        }
    }

    public function createTransfer(array $data): array
    {
        $this->scope($data['workspace_id'], $data['business_id']);
        if ($data['from_account_id'] === $data['to_account_id'] || (float) $data['amount'] <= 0
            || !preg_match('/^[A-Z]{3}$/', $data['currency'])) {
            throw new DomainRuleViolation('Invalid cash transfer details.', 422, 'F4_INVALID_TRANSFER');
        }
        $data['currency'] = strtoupper($data['currency']);
        $data['created_by_user_id'] = $data['user_id'];
        unset($data['user_id']);
        try {
            return $this->repo->transfer($data);
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_TRANSFER_REJECTED');
        }
    }

    public function reverseTransfer(string $workspaceId, string $businessId, string $groupId, string $userId, string $reason): array
    {
        $this->scope($workspaceId, $businessId);
        if (mb_strlen(trim($reason)) < 5) {
            throw new DomainRuleViolation('A reversal reason of at least five characters is required.', 422, 'F4_REVERSAL_REASON_REQUIRED');
        }
        try {
            return $this->repo->reverseTransferGroup($workspaceId, $businessId, $groupId, $userId, trim($reason));
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_TRANSFER_REVERSAL_REJECTED');
        }
    }

    public function postBusinessPayment(string $workspaceId, string $businessId, string $paymentId, string $accountId, string $userId): object
    {
        $this->scope($workspaceId, $businessId);
        try {
            return $this->repo->postBusinessPayment($workspaceId, $businessId, $paymentId, $accountId, $userId);
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_PAYMENT_POSTING_REJECTED');
        }
    }

    public function reverseTransaction(string $workspaceId, string $businessId, string $transactionId, string $userId, string $reason): object
    {
        $this->scope($workspaceId, $businessId);
        if (mb_strlen(trim($reason)) < 5) {
            throw new DomainRuleViolation('A reversal reason of at least five characters is required.', 422, 'F4_REVERSAL_REASON_REQUIRED');
        }
        try {
            return $this->repo->reverseTransaction($workspaceId, $businessId, $transactionId, $userId, trim($reason));
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_CASH_REVERSAL_REJECTED');
        }
    }

    public function import(array $data): object
    {
        $this->scope($data['workspace_id'], $data['business_id']);
        if ($data['statement_start'] > $data['statement_end']) {
            throw new DomainRuleViolation('Invalid statement period.', 422, 'F4_INVALID_PERIOD');
        }
        $lines = $data['lines'];
        unset($data['lines']);
        $balance = ($data['opening_balance'] ?? null) === null ? null : (float) $data['opening_balance'];
        $seenBankReferences = [];
        foreach ($lines as $line) {
            $bankReference = mb_strtolower(trim((string) ($line['bank_reference'] ?? '')));
            $lineFingerprint = $bankReference === '' ? null : hash('sha256', implode('|', [
                $bankReference, $line['posted_on'], (string) ($line['debit_amount'] ?? '0'),
                (string) ($line['credit_amount'] ?? '0'),
            ]));
            if ($lineFingerprint !== null && isset($seenBankReferences[$lineFingerprint])) {
                throw new DomainRuleViolation('Duplicate bank reference and amount in statement import.', 422, 'F4_DUPLICATE_STATEMENT_LINE');
            }
            if ($lineFingerprint !== null) $seenBankReferences[$lineFingerprint] = true;
            $debit = (float) ($line['debit_amount'] ?? 0);
            $credit = (float) ($line['credit_amount'] ?? 0);
            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0)
                || ($debit === 0.0 && $credit === 0.0)
                || $line['posted_on'] < $data['statement_start'] || $line['posted_on'] > $data['statement_end']) {
                throw new DomainRuleViolation('Invalid debit/credit amount or line date.', 422, 'F4_INVALID_LINE');
            }
            if ($balance !== null) {
                $balance = round($balance + $credit - $debit, 2);
                if (isset($line['running_balance']) && round((float) $line['running_balance'], 2) !== $balance) {
                    throw new DomainRuleViolation('Statement running balance does not match its transactions.', 422, 'F4_STATEMENT_BALANCE_MISMATCH');
                }
            }
        }
        if ($balance !== null && ($data['closing_balance'] ?? null) !== null
            && round($balance, 2) !== round((float) $data['closing_balance'], 2)) {
            throw new DomainRuleViolation('Statement closing balance does not match its transactions.', 422, 'F4_STATEMENT_BALANCE_MISMATCH');
        }
        $data['currency'] = strtoupper($data['currency']);
        try {
            return $this->repo->import($data, $lines);
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_IMPORT_REJECTED');
        }
    }

    public function statements(string $workspaceId, string $businessId): array
    {
        $this->scope($workspaceId, $businessId);
        return $this->repo->statements($workspaceId, $businessId);
    }

    public function statementLines(string $workspaceId, string $businessId, string $statementId): array
    {
        $this->scope($workspaceId, $businessId);
        if (!$this->repo->statementExists($workspaceId, $businessId, $statementId)) {
            throw new DomainRuleViolation('Bank statement not found.', 404, 'F4_STATEMENT_NOT_FOUND');
        }
        return $this->repo->statementLines($workspaceId, $businessId, $statementId);
    }

    public function reconciliationMatches(string $workspaceId, string $businessId, array $filters = []): array
    {
        $this->scope($workspaceId, $businessId);
        return $this->repo->reconciliationMatches($workspaceId, $businessId, $filters);
    }

    public function reconcile(string $workspaceId, string $businessId, string $statementId, string $lineId, string $cashTransactionId, string $userId): object
    {
        $this->scope($workspaceId, $businessId);
        try {
            return $this->repo->reconcile($workspaceId, $businessId, $statementId, $lineId, $cashTransactionId, $userId);
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_RECONCILIATION_REJECTED');
        }
    }

    public function reverseReconciliation(string $workspaceId, string $businessId, string $matchId, string $userId, string $reason): object
    {
        $this->scope($workspaceId, $businessId);
        if (mb_strlen(trim($reason)) < 5) {
            throw new DomainRuleViolation('A reversal reason of at least five characters is required.', 422, 'F4_REVERSAL_REASON_REQUIRED');
        }
        try {
            return $this->repo->reverseReconciliation($workspaceId, $businessId, $matchId, $userId, trim($reason));
        } catch (\DomainException $exception) {
            $this->rejectRepositoryRule($exception, 'F4_RECONCILIATION_REVERSAL_REJECTED');
        }
    }
}
