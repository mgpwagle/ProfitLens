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
- Itemised sales deduct stock only when posted under the configured source policy.
- Aggregate Z report reconciles totals only; it never creates item-level movements.
- Supplier return decreases stock; customer return increases sellable stock only when physically accepted as sellable. Damaged returns use separate disposition.
- Damage/wastage is a reason-coded negative movement with actor/evidence and approval threshold.
- Stock count stores system snapshot and physical count; approved variance creates adjustment movement. Zero is valid. Count never overwrites history.
- Branch transfer creates linked out/in movements under one transfer aggregate.
- Negative stock blocked by default. Any exception must be explicitly configured and audited.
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
