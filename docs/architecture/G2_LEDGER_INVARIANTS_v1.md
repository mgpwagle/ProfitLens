# G2 Ledger and Data Integrity Invariants

Status: Draft critical constraints for review.

## Posting contract
- Only validated, reviewed and authorized records can post.
- One atomic MySQL transaction creates business document/lines, ledger effects, idempotency result, audit event and outbox event.
- Retry-sensitive commands require workspace-scoped idempotency key and canonical request hash. Same key/hash returns prior result; same key/different hash is rejected.
- Posted records are immutable. Corrections create linked reversal/replacement entries with reason, actor and timestamp.
- Concurrent operations lock relevant balance/projection rows or use version checks; deadlock retry is safe.

## Inventory
- Signed movements by product, branch and unit are authoritative; no manual overwrite of historical quantity.
- Purchase invoice alone does not increase stock unless receipt is explicitly confirmed and posted.
- Itemised sales do not deduct stock when the sales document is merely posted. MVP stock deduction occurs only when an authorized fulfilment is confirmed and posted; each fulfilment line creates exactly one outbound movement. A later owner-approved policy change requires a versioned ADR and migration plan.
- Aggregate Z report reconciles totals only; it never creates item-level movements.
- Supplier return decreases stock; customer return increases sellable stock only when physically accepted as sellable. Damaged returns use separate disposition.
- Damage/wastage is a reason-coded negative movement with actor/evidence and approval threshold.
- Stock count stores system snapshot and physical count; approved variance creates adjustment movement. Zero is valid. Count never overwrites history.
- Branch transfer creates linked out/in movements under one transfer aggregate.
- Negative on-hand is prohibited in MVP with no override path. Fulfilment is rejected atomically when requested quantity exceeds available sellable quantity. Reconsider only through a new owner-approved ADR and full valuation/concurrency test suite.
- Unit conversion requires confirmed product-specific pack factor.
- Opening stock is an explicit dated approved movement with source/method and completeness disclosure.

## Cost and profit
- Moving weighted-average cost is proposed MVP valuation method, pending owner approval.
- Store cost snapshots on posted sale lines for reproducible historical gross profit.
- Tax recoverability, discounts, freight, duties and landed-cost allocation require a documented policy. Until then call it invoice-line cost, not landed cost.
- Gross profit uses net sales excluding defined taxes less COGS under approved policy. Returns reverse revenue/COGS consistently.
- Incomplete opening stock/cost history produces Partial/Estimated status or suppresses metric; never claim exact profitability without coverage.
- Define denominator and zero/negative revenue handling for margin percentages.

## Reconciliation and cash
- Purchase invoice, goods receipt and supplier payment are separate.
- Sales bill, fulfilment and customer receipt are separate.
- Z report reconciles aggregate totals; differences remain visible, never auto-written off.
- Duplicate detection uses tenant-scoped content hash plus semantic candidates; filename match alone is warning.
- Payments/receipts are explicit events. Allocations are separate many-to-many records.
- Allocation totals cannot exceed payment amount or document outstanding balance; enforce transactionally.
- Bank-line match is a proposed match until confirmed; matching cannot create duplicate payment.
- Cash-flow actuals include explicit payments/receipts and bank/cashbook events, never invoices alone.

## Audit and required tests
Audit actor, tenant, action, entity, time, correlation id and safe before/after diff. Never log secrets or raw sensitive documents.
Tests: idempotent duplicate post creates one movement set; altered payload with same key rejected; concurrent sales cannot oversell; Z report creates no SKU movements; invoice without receipt creates no stock; invoice without payment creates no cash; partial allocations cannot over-allocate; zero stock count works; returns preserve linkage/cost; cross-tenant IDs rejected; queue retry cannot double-post; reversal preserves original.


## G2 remediation — explicit conservative inventory policy proposal
Pending owner and accountant approval:
- Negative on-hand is prohibited in MVP. Fulfilment locks the branch/product balance and rejects quantity above available sellable stock; no negative valuation is fabricated.
- Posted inventory events are not backdated in MVP. Late documents enter a review/import queue; any approved correction is a linked reversal and replacement at current effective time. Historical migration is a separately controlled process.
- WAC is maintained per workspace/business/branch/product/base currency. Receipt cost includes only approved eligible landed-cost components; tax recoverability and discount/freight treatment remain accountant decisions.
- Branch transfer removes quantity at source carrying WAC, records an in-transit asset, then receives the same carrying value at destination. Transit loss/damage is separately adjusted with reason and approval. Direct branch reassignment is forbidden.
- A linked resalable customer return reverses the exact original sale COGS snapshot. Damaged return enters non-sellable disposition. Return without source sale requires manual valuation/approval.
- Supplier return reverses the original receipt cost basis where traceable. Otherwise manual valuation/approval is required.
- Quantity precision proposal DECIMAL(20,6); money uses integer minor units. WAC calculations retain high-precision decimal intermediate; final minor-unit rounding is currency-exponent aware. Residual rounding is stored in explicit rounding adjustment, never silently discarded.
- If on-hand reaches zero while residual inventory value remains, block further posting for that product and create a valuation reconciliation exception; do not divide by zero or spread residual silently.
- Opening stock requires dated signed count evidence, source, unit conversion and owner-approved cost basis. Unknown cost means quantity may be recorded but inventory value/COGS is unavailable until resolved.
- Purchase price variance, tax, freight and discounts must be separately represented; no automatic capitalization without approved policy.
- Golden fixtures must cover opening stock, two receipts, partial fulfilment, return, supplier return, branch transfer/in-transit, damage, stock count, insufficient stock, zero-on-hand residual, rounding and late receipt.
No accountant or owner approval is implied by this proposal.


## Canonical MVP inventory decision — cross-artifact rule (owner/accountant approval still required)

The canonical proposed MVP trigger is **confirmed fulfilment**, not sales-document posting. Sales documents reserve/describe demand but do not change on-hand stock. A fulfilment command is the sole outbound-stock trigger. Partial fulfilments are supported; each line is idempotent and quantity cannot exceed available sellable stock. Z reports are aggregate reconciliation only. This replaces the earlier ambiguous phrase "posted under configured source policy".

The canonical proposed MVP stock policy is **hard no-negative-stock**. No user role or configuration may override it. The command locks the branch/product balance and rejects insufficient quantity. A future exception requires a new ADR, accountant approval, valuation design and concurrency test evidence.

## Required movement source model

Every movement must identify exactly one typed source: opening-stock line, accepted goods-receipt line, fulfilment line, customer-return line, supplier-return line, stock-count adjustment line, damage/wastage adjustment line, branch-transfer line, or linked reversal. Source identity is immutable and unique per effect. A generic unvalidated polymorphic source string is not sufficient. Each source type must have a real FK/typed link and an idempotency uniqueness rule.

## WAC and rounding rules (proposed, accountant sign-off required)

- Costing grain: workspace + business + branch + product + base unit + currency.
- Use decimal intermediate precision for quantity/value and currency-exponent-aware rounding only at posting boundaries.
- Receipt costs are invoice-line costs until an approved tax/discount/freight/landed-cost policy says otherwise.
- Fulfilment snapshots the exact unit WAC and extended COGS used at posting; historical reports never recompute old COGS from current WAC.
- A resalable linked return reverses the original fulfilment COGS snapshot. A damaged return does not enter sellable stock.
- At zero quantity with non-zero residual value, block further posting and raise a valuation exception; never divide by zero or silently spread residual value.
- Opening stock with unknown cost may record quantity but cannot support inventory value or COGS until cost basis is approved.
- Branch transfers carry source WAC into an in-transit balance and then destination balance; no re-costing at transfer.
- No backdated posted movement in MVP. Late documents enter review; corrections use linked reversal/replacement at current effective time.

These are design proposals, not an accountant's approval or implemented controls.


## Cumulative partial-fulfilment invariant

A sales line may be fulfilled across multiple fulfilment documents. The uniqueness key is per fulfilment line/effect, not per sales line globally. On every fulfilment-post command, the server must:
1. Begin a transaction and lock the parent sales line row with SELECT ... FOR UPDATE.
2. Sum quantities from all POSTED fulfilment lines for that sales line in the same base unit.
3. Reject if posted quantity plus the requested quantity exceeds the ordered quantity; do not trust client totals.
4. Lock the branch/product inventory balance and reject insufficient sellable stock.
5. Snapshot unit WAC and COGS, insert the immutable inventory movement with the fulfilment-line typed FK, update the projection and write idempotency/audit/outbox records in the same transaction.
6. Commit once. A retry with the same idempotency key returns the original result; a new key cannot bypass the cumulative quantity check.

Concurrent fulfilments serialize on the sales-line lock. Corrections use linked reversal and replacement; posted fulfilment lines are never edited or deleted. This is a required service-level transaction invariant, not a claim that a CHECK constraint can enforce an aggregate SUM.
