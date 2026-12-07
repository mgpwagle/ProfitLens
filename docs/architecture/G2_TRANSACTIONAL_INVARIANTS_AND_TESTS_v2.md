# G2 Transactional Invariants and Verification Cases v2

Status: implementation contract for the Laravel/MySQL command layer. No production command implementation is claimed by this document.

## 1. Inventory and costing

### Fulfilment posting transaction
1. Validate actor membership, branch allow-list, role, document approval and idempotency key.
2. Begin MySQL transaction; lock the sales line with `SELECT ... FOR UPDATE`.
3. Sum quantities on POSTED fulfilment lines for that sales line. Reject if existing + requested > ordered quantity.
4. Lock the branch/product inventory balance. Reject if sellable on-hand < requested quantity. MVP never allows negative stock.
5. Read the current WAC projection and verify it reconciles to the movement watermark. If stale, block posting and rebuild/reconcile first.
6. Snapshot unit WAC and COGS on the fulfilment line; insert one immutable inventory movement whose only source is that fulfilment line.
7. Update balance and projection version, insert idempotency result, audit event and outbox event in the same transaction.
8. Commit. A retry with same actor/workspace/operation/key and request hash returns the stored result. Same key with different hash returns 409.

Partial fulfilment is allowed across multiple fulfilment documents. The sales-line lock serializes concurrent fulfilment attempts. A unique key on each fulfilment line prevents duplicate movement for that effect; aggregate quantity is enforced in the transaction, not by a row-level CHECK.

### Weighted-average cost
For a receipt of quantity q at eligible cost c:
- old quantity Q and old inventory value V are read under the same branch/product lock.
- new quantity = Q + q.
- new value = V + eligible receipt value.
- WAC = new value / new quantity, retained at high decimal precision.
- Final currency minor-unit rounding occurs only at posting boundary; rounding residual is explicitly recorded.
- Fulfilment COGS snapshots the posted WAC. Historical COGS is never recomputed from today's WAC.
- If Q becomes zero but V is non-zero, stop posting and raise valuation reconciliation exception; no silent residual spread.

Tax recoverability, discounts, freight and landed-cost allocation are unresolved accounting policy inputs. Do not capitalize automatically.

### Returns and supplier returns
- Customer return must link to original fulfilment/sale line. Resalable return restores the original snapshot COGS and sellable quantity; damaged return goes to non-sellable disposition and does not increase sellable stock.
- Supplier return links to receipt line and reverses original carrying cost where traceable. Unlinked/unknown-cost returns require approval and explicit valuation.
- Reversal is a new movement linked to the original movement; never update/delete posted movement.

### Branch transfer
- Dispatch transaction locks source branch/product, checks available quantity, removes quantity and carrying value from source, and creates an in-transit record at the same WAC.
- Receipt transaction may be partial. Each disposition is a separate quantity row: RECEIVED, LOST or DAMAGED. The sum of all dispositions must never exceed dispatched quantity.
- Received quantity adds to destination at original carrying value; no re-costing.
- Lost/damaged quantities close in-transit value through approved loss/damage adjustment. Transfer cannot be marked complete while undisposed quantity remains.
- Transfer source and destination branches must belong to the same workspace and business.
- Projection is a rebuildable cache. Rebuild from immutable movement/disposition events and store watermark, projection version, rebuilt_at, reconciled_at and variance. Any unexplained variance blocks financial/inventory insights and posting.

## 2. Payments, allocations, credits, refunds and bank matching

Every amount is integer minor units with ISO currency. No cross-currency allocation in MVP.

### Payment allocation
- Lock payment row, then target receivable/payable row in stable ID order.
- Validate direction and currency.
- Sum active (not reversed) allocations for payment and target document under those locks.
- Require requested allocation <= payment unallocated balance AND <= target outstanding balance.
- Insert allocation and update cached allocated/outstanding amounts in same transaction.
- Unique idempotency key protects retries. Reconcile cached totals against active allocation rows.
- Credit-note allocations follow the same locking and balance rules, and must match credit-note direction/currency.

### Refund
- Lock original payment. Sum completed refunds less linked refund reversals.
- Refund amount cannot exceed settled net amount available for refund.
- A refund request is not a cash movement. Only provider/bank-confirmed settlement creates the disbursement event.
- Requester cannot approve own high-risk refund. Threshold/dual approval is configured by owner; missing threshold means deny.

### Bank matching
- Lock bank statement line and payment in stable order.
- Match currency and sign/direction. Sum active matches on both sides.
- Matched amount cannot exceed bank line amount or remaining payment amount.
- Unmatch is a linked reversal with actor, reason and audit event; do not delete match history.
- Chargeback/dispute states do not silently alter payment or allocation history; record provider case, evidence and outcome.

### Required financial concurrency tests
PAY-001 two concurrent allocations cannot over-allocate a payment.
PAY-002 two concurrent allocations cannot over-allocate one receivable/payable.
PAY-003 same idempotency key/hash produces one allocation.
PAY-004 same key/different hash returns conflict.
PAY-005 refund total cannot exceed settled net payment.
PAY-006 refund requester cannot approve own request.
PAY-007 credit-note allocations cannot exceed available credit or target balance.
PAY-008 bank-line/payment matching cannot exceed either remaining balance.
PAY-009 currency/direction mismatch rejected.
PAY-010 reversal restores balances exactly once.
PAY-011 chargeback state transition does not duplicate refund or payment movement.
PAY-012 reconciliation detects cached total drift.

These require Laravel service integration tests with two real MySQL connections/transactions. Schema-only CI is not sufficient.

## 3. Required MySQL integration fixtures

- Tenant: valid same-business branch references pass; cross-business branch reference fails.
- Fulfilment: two partial fulfilments whose sum equals ordered quantity pass; one extra unit fails; concurrent final-unit attempts serialize and only one succeeds.
- Inventory: receipt -> fulfilment -> linked return restores snapshot cost; damage return excluded from sellable balance.
- Transfer: partial receive + loss + damage sums exactly to dispatch; over-disposition fails; destination receives original carrying value.
- Projection: rebuild equals signed movement sum; watermark mismatch marks stale and blocks posting.
- Outbox/inbox: duplicate event, N+1 before N, expired lease, poison event, worker crash after effect-before-ack, replay same event ID.
- Payments: PAY-001..PAY-012.

## 4. Release evidence

Each test report records commit SHA, MySQL version, test ID, fixture, expected result, actual result, transaction/session count and pass/fail. A test specification is not a test result. G2 cannot pass until the integration suite is implemented and run.
