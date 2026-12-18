<?php

namespace App\BusinessObjects\Features;

use App\Domain\Exceptions\SalesReturnRuleViolation;
use App\Repositories\SalesReturnRepository;
use App\Services\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Str;
use Illuminate\Database\QueryException;

final class SalesReturnBusinessObject
{
    public function __construct(private readonly SalesReturnRepository $repository) {}

    public function store(string $workspaceId, string $businessId, ?string $branchId, string $transactionId, string $userId, array $data, AuditLogger $audit): array
    {
        $returnId = (string) Str::uuid();
        try {
            $record = $this->repository->transaction(function () use ($workspaceId, $businessId, $transactionId, $userId, $data, $returnId, $audit): object {
            $sale = $this->repository->lockSale($workspaceId, $businessId, $transactionId);
            if ($sale === null) {
                throw new SalesReturnRuleViolation('The sales invoice was not found.', 404, [], 'NOT_FOUND');
            }
            if ($sale->transaction_type !== 'SALE') {
                throw new SalesReturnRuleViolation('Credit notes can only be created against a sales invoice.', 422, ['transaction' => ['Credit notes can only be created against a sales invoice.']], 'VALIDATION_FAILED');
            }

            $existing = $this->repository->findByIdempotencyKey($workspaceId, $data['idempotency_key']);
            if ($existing !== null) {
                if ($existing->business_id !== $businessId || $existing->sales_transaction_id !== $transactionId) {
                    throw new SalesReturnRuleViolation(
                        'This idempotency key belongs to another sales return.',
                        422,
                        ['idempotency_key' => ['This idempotency key belongs to another sales return.']],
                        'VALIDATION_FAILED'
                    );
                }
                return $existing;
            }

            $lineIds = array_column($data['lines'], 'fulfilment_line_id');
            $fulfilmentLines = $this->repository->lockPostedFulfilmentLines($workspaceId, $businessId, $transactionId, $lineIds);
            if ($fulfilmentLines->count() !== count($data['lines'])) {
                throw new SalesReturnRuleViolation(
                    'Each return line must reference a posted fulfilment belonging to this sales invoice.',
                    422,
                    ['lines' => ['Each return line must reference a posted fulfilment belonging to this sales invoice.']],
                    'VALIDATION_FAILED'
                );
            }

            $sourceIds = $fulfilmentLines->pluck('source_transaction_line_id')->unique()->values()->all();
            $sourceLines = $this->repository->sourceTransactionLines($workspaceId, $transactionId, $sourceIds);
            $productIds = $fulfilmentLines->pluck('product_id')->unique()->sort()->values()->all();
            $this->repository->lockProducts($workspaceId, $businessId, $productIds);

            $prepared = [];
            $creditSubtotal = BigDecimal::zero();
            $creditTax = BigDecimal::zero();
            foreach ($data['lines'] as $index => $input) {
                $fulfilledLine = $fulfilmentLines->get($input['fulfilment_line_id']);
                $source = $sourceLines->get($fulfilledLine->source_transaction_line_id);
                if ($source === null) {
                    throw new SalesReturnRuleViolation('The original invoice line is missing.', 409);
                }

                $quantity = BigDecimal::of((string) $input['quantity_returned']);
                $fulfilledQuantity = BigDecimal::of((string) $fulfilledLine->quantity_fulfilled);
                $returned = $this->repository->returnedQuantities($workspaceId, (string) $fulfilledLine->id);
                $alreadyReturned = BigDecimal::of($returned->quantity);
                $alreadyReturnedCogs = BigDecimal::of($returned->cogs);
                $remainingReturnQty = $fulfilledQuantity->minus($alreadyReturned);
                if ($quantity->isGreaterThan($remainingReturnQty)) {
                    throw new SalesReturnRuleViolation(
                        'Returned quantity exceeds the quantity actually fulfilled and not already returned.',
                        422,
                        ["lines.{$index}.quantity_returned" => ['Returned quantity exceeds the quantity actually fulfilled and not already returned.']],
                        'VALIDATION_FAILED'
                    );
                }

                $basePerSalesUnit = BigDecimal::of((string) $fulfilledLine->quantity_base)
                    ->dividedBy($fulfilledQuantity, 8, RoundingMode::HALF_UP);
                $baseQuantity = $quantity->multipliedBy($basePerSalesUnit)->toScale(4, RoundingMode::HALF_UP);
                $invoiceQuantity = BigDecimal::of((string) $source->quantity);
                if ($invoiceQuantity->isLessThanOrEqualTo(BigDecimal::zero())) {
                    throw new SalesReturnRuleViolation('The source invoice line has an invalid quantity.', 422, ['lines' => ['The source invoice line has an invalid quantity.']], 'VALIDATION_FAILED');
                }

                $lineValue = BigDecimal::of((string) $source->line_total);
                $lineTax = BigDecimal::of((string) $source->tax_amount);
                $discountShare = BigDecimal::zero();
                if (BigDecimal::of((string) $sale->subtotal)->isGreaterThan(BigDecimal::zero())) {
                    $discountShare = BigDecimal::of((string) $sale->discount_total)
                        ->multipliedBy($lineValue)
                        ->dividedBy((string) $sale->subtotal, 8, RoundingMode::HALF_UP);
                }
                $creditNet = $lineValue->minus($discountShare)->multipliedBy($quantity)
                    ->dividedBy($invoiceQuantity, 2, RoundingMode::HALF_UP);
                $creditTaxLine = $lineTax->multipliedBy($quantity)
                    ->dividedBy($invoiceQuantity, 2, RoundingMode::HALF_UP);
                $creditSubtotal = $creditSubtotal->plus($creditNet);
                $creditTax = $creditTax->plus($creditTaxLine);

                $cogsToReverse = ($fulfilledLine->cost_status ?? 'UNAVAILABLE') === 'VERIFIED'
                    ? ($quantity->isEqualTo($remainingReturnQty)
                        ? BigDecimal::of((string) $fulfilledLine->cogs_total)->minus($alreadyReturnedCogs)
                        : BigDecimal::of((string) $fulfilledLine->cogs_total)
                            ->multipliedBy($baseQuantity)
                            ->dividedBy(BigDecimal::of((string) $fulfilledLine->quantity_base), 2, RoundingMode::HALF_UP))
                    : null;

                $prepared[] = [
                    'cogs_to_reverse' => $cogsToReverse,
                    'source' => $source,
                    'fulfilled' => $fulfilledLine,
                    'product_id' => (string) $fulfilledLine->product_id,
                    'quantity' => $quantity->toScale(4, RoundingMode::HALF_UP),
                    'base_quantity' => $baseQuantity,
                    'credit_subtotal' => $creditNet,
                    'credit_tax' => $creditTaxLine,
                    'credit_total' => $creditNet->plus($creditTaxLine),
                ];
            }

            $creditTotal = $creditSubtotal->plus($creditTax);
            $this->repository->createReturn([
                'id' => $returnId, 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                'sales_transaction_id' => $transactionId, 'idempotency_key' => $data['idempotency_key'],
                'return_date' => $data['return_date'], 'reference' => $data['reference'] ?? null,
                'reason' => $data['reason'] ?? null, 'status' => 'POSTED',
                'credit_subtotal' => $creditSubtotal->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'credit_tax_total' => $creditTax->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'credit_total' => $creditTotal->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'created_by_user_id' => $userId, 'created_at' => now(),
            ]);

            foreach ($prepared as $line) {
                $lineId = (string) Str::uuid();
                $cost = $line['cogs_to_reverse'];
                $this->repository->createReturnLine([
                    'id' => $lineId, 'workspace_id' => $workspaceId, 'sales_return_id' => $returnId,
                    'source_fulfilment_line_id' => $line['fulfilled']->id,
                    'source_transaction_line_id' => $line['source']->id, 'product_id' => $line['product_id'],
                    'quantity_returned' => $line['quantity']->__toString(),
                    'quantity_base' => $line['base_quantity']->__toString(),
                    'credit_subtotal' => $line['credit_subtotal']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'credit_tax_amount' => $line['credit_tax']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'credit_total' => $line['credit_total']->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'cogs_reversed' => $cost?->__toString(),
                    'cost_status' => $cost === null ? 'UNAVAILABLE' : 'VERIFIED',
                    'created_at' => now(),
                ]);
                $this->repository->createInventoryMovement([
                    'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                    'product_id' => $line['product_id'], 'goods_receipt_line_id' => null,
                    'sales_fulfilment_line_id' => null, 'sales_return_line_id' => $lineId,
                    'reversal_of_movement_id' => null, 'movement_type' => 'SALES_RETURN',
                    'quantity_delta' => $line['base_quantity']->__toString(),
                    'unit_cost_base' => $line['fulfilled']->unit_cost_base ?? null,
                    'extended_cost' => $cost?->__toString(),
                    'cost_status' => $cost === null ? 'UNAVAILABLE' : 'VERIFIED',
                    'movement_date' => $data['return_date'], 'created_by_user_id' => $userId, 'created_at' => now(),
                ]);
            }

            $audit->record('SALES_RETURN_POSTED', $workspaceId, $userId, [
                'business_id' => $businessId, 'sales_transaction_id' => $transactionId,
                'sales_return_id' => $returnId,
                'credit_total' => $creditTotal->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'line_count' => count($prepared),
            ]);

            return (object) [
                'id' => $returnId, 'status' => 'POSTED', 'sales_transaction_id' => $transactionId,
                'return_date' => $data['return_date'],
                'credit_subtotal' => $creditSubtotal->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'credit_tax_total' => $creditTax->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'credit_total' => $creditTotal->toScale(2, RoundingMode::HALF_UP)->__toString(),
                'idempotent_replay' => false,
            ];
            });
        } catch (QueryException $exception) {
            // The workspace/idempotency unique index is the concurrency backstop.
            // Resolve a raced insert as a replay or a cross-business collision.
            $existing = $this->repository->findByIdempotencyKey($workspaceId, $data['idempotency_key']);
            if ($existing === null) {
                throw $exception;
            }
            if ($existing->business_id !== $businessId || $existing->sales_transaction_id !== $transactionId) {
                throw new SalesReturnRuleViolation(
                    'This idempotency key belongs to another sales return.',
                    422,
                    ['idempotency_key' => ['This idempotency key belongs to another sales return.']],
                    'VALIDATION_FAILED'
                );
            }
            $record = $existing;
            $record->idempotent_replay = true;
        }

        $currency = $this->repository->transactionCurrency($workspaceId, $businessId, $transactionId);
        return ['data' => [
            'id' => $record->id, 'status' => $record->status,
            'sales_transaction_id' => $record->sales_transaction_id,
            'return_date' => $record->return_date, 'currency' => $currency,
            'credit_subtotal' => $record->credit_subtotal, 'credit_tax_total' => $record->credit_tax_total,
            'credit_total' => $record->credit_total, 'idempotent_replay' => (bool) ($record->idempotent_replay ?? true),
        ], 'status' => ($record->idempotent_replay ?? false) ? 200 : 201];
    }

    public function reverse(string $workspaceId, string $businessId, ?string $branchId, string $returnId, string $userId, string $reason, AuditLogger $audit): array
    {
        return $this->repository->transaction(function () use ($workspaceId, $businessId, $returnId, $userId, $reason, $audit): array {
            $record = $this->repository->findReturnForUpdate($workspaceId, $businessId, $returnId);
            if ($record === null) {
                throw new SalesReturnRuleViolation('The sales return was not found.', 404, [], 'NOT_FOUND');
            }
            if ($record->status === 'REVERSED') {
                return ['data' => ['id' => $returnId, 'status' => 'REVERSED', 'already_reversed' => true], 'status' => 200];
            }
            if ($record->status !== 'POSTED') {
                throw new SalesReturnRuleViolation('Only a posted sales return can be reversed.', 409);
            }
            if ($this->repository->hasPostedCreditApplications($workspaceId, $businessId, $returnId)) {
                throw new SalesReturnRuleViolation('Reverse active credit-note applications and refunds before reversing this sales return.', 409);
            }

            $lines = $this->repository->returnLines($workspaceId, $returnId);
            $productIds = $lines->pluck('product_id')->unique()->sort()->values()->all();
            $this->repository->lockProducts($workspaceId, $businessId, $productIds);
            foreach ($lines as $line) {
                $movement = $this->repository->movementForReturnLine($workspaceId, (string) $line->id);
                if ($movement === null) {
                    throw new SalesReturnRuleViolation('The original return stock movement is missing.', 409);
                }
                $onHand = BigDecimal::of($this->repository->onHandQuantity($workspaceId, $businessId, (string) $line->product_id));
                $quantity = BigDecimal::of((string) $movement->quantity_delta);
                if ($onHand->isLessThan($quantity)) {
                    throw new SalesReturnRuleViolation(
                        'This return cannot be reversed because some returned stock has already been consumed or adjusted.',
                        422,
                        ['return' => ['This return cannot be reversed because some returned stock has already been consumed or adjusted.']],
                        'VALIDATION_FAILED'
                    );
                }
                $this->repository->createInventoryMovement([
                    'id' => (string) Str::uuid(), 'workspace_id' => $workspaceId, 'business_id' => $businessId,
                    'product_id' => $line->product_id, 'goods_receipt_line_id' => null,
                    'sales_fulfilment_line_id' => null, 'sales_return_line_id' => null,
                    'reversal_of_movement_id' => $movement->id, 'movement_type' => 'SALES_RETURN_REVERSAL',
                    'quantity_delta' => $quantity->negated()->toScale(4, RoundingMode::HALF_UP)->__toString(),
                    'unit_cost_base' => $movement->unit_cost_base,
                    'extended_cost' => $movement->extended_cost === null ? null : BigDecimal::of((string) $movement->extended_cost)->negated()->toScale(2, RoundingMode::HALF_UP)->__toString(),
                    'cost_status' => $movement->cost_status ?? 'UNAVAILABLE',
                    'movement_date' => now()->toDateString(), 'created_by_user_id' => $userId, 'created_at' => now(),
                ]);
            }

            $this->repository->markReversed($workspaceId, $businessId, $returnId, $userId, $reason);
            $audit->record('SALES_RETURN_REVERSED', $workspaceId, $userId, [
                'business_id' => $businessId, 'sales_return_id' => $returnId, 'reason' => $reason,
            ]);
            return ['data' => ['id' => $returnId, 'status' => 'REVERSED', 'already_reversed' => false], 'status' => 200];
        });
    }

    public function index(string $workspaceId, string $businessId, ?string $branchId, string $transactionId): array
    {
        if (! $this->repository->isSale($workspaceId, $businessId, $transactionId)) {
            throw new SalesReturnRuleViolation('The sales invoice was not found.', 404, [], 'NOT_FOUND');
        }
        return ['data' => $this->repository->listForTransaction($workspaceId, $businessId, $transactionId)];
    }
}
