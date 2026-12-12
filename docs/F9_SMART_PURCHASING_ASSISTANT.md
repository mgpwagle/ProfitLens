# F9 — Smart Purchasing Assistant

**Feature key:** `smart_purchasing_assistant`  
**Minimum proposed plan:** Growth (commercial entitlement only; no technical dependency on another paid feature)  
**Status:** In progress. Manual planning inputs, CSV demand preview/import, advisory calculations, persisted recommendation snapshots and append-only owner decisions have API foundations. The complete web workflow, configurable planning settings, richer supplier/location workflows and full CI acceptance remain outstanding.

## 1. Purpose and safety boundary
Help an owner decide what items may need replenishment, how much to consider ordering, and when to review the decision. F9 produces evidence-linked, advisory recommendations. It never creates/sends a purchase order, contacts a supplier, commits money, or changes stock automatically.

## 2. Independence contract
- F9 must work with the shared platform and its own `smart_purchasing_assistant` entitlement only.
- F9 owns its planning inputs, item-level demand observations, stock snapshots, inbound supply records, supplier constraints, recommendation snapshots and owner decisions.
- F1–F8, including F2 Supplier Price Intelligence, inventory ledgers, purchase ledgers, sales ledgers and external systems are optional adapters only.
- Provide manual entry and CSV import for item catalogue, demand observations, stock snapshots, inbound quantities, supplier lead times and order constraints. Missing adapters must never block the core workflow.
- Imported/linked records retain source type, source reference, observed-at time and freshness. F9 must not silently treat stale or unconfirmed values as current facts.
- Each endpoint, job, export and UI route requires the server-side `smart_purchasing_assistant` entitlement and workspace/business authorization. Test with every other paid feature disabled.
- Bundles are commercial only. Disabling F9 must not affect any other feature.

## 3. F9-owned planning data
Each planning item has a stable F9 ID and optional external product reference, display name, SKU/barcode, base unit and explicitly confirmed conversion factor. No unit conversion is guessed.
- Demand observations: item, quantity sold/used, base unit, period start/end, source, observed-at and optional adjustment reason.
- Stock snapshots: on-hand, reserved, damaged/blocked and safety-stock quantities, base unit, location, counted-at and source. F9 must display the age of the latest count.
- Inbound supply: ordered, confirmed, in-transit and received quantities kept as distinct states; expected arrival date, supplier text/reference and source. Do not count unconfirmed drafts as available inbound.
- Supplier constraints: supplier display name/reference, confirmed lead time and unit, MOQ, order multiple/pack size and validity date. Unknown or unconfirmed constraints remain unknown; they are not defaulted to zero.
- Planning settings: review period, target service buffer/safety stock, demand lookback window, lead-time buffer and stale-data thresholds, all business-configurable with defaults visible.
- Recommendation snapshot: calculation inputs, formula version, generated-at, confidence/readiness, suggested quantity, reason codes, source references and data freshness.
- Owner decision: approve-for-manual-ordering, edit quantity, defer, dismiss, or mark ordered; actor, timestamp and reason are audited. “Approve” does not send an order.

## 4. Demand and stock calculations
- Calculate item-level average daily demand from itemised observations over a selected complete lookback window. Exclude cancelled/reversed quantities and prevent aggregate Z-report totals from being allocated to individual items.
- Show the covered days, observation count, missing days, source mix and last updated time. Sparse, partial, anomalous or stale demand must be qualified or cause abstention.
- Available stock is calculated transparently from the latest valid on-hand snapshot less reserved and blocked/damaged quantities, plus only eligible confirmed inbound quantities. Show each component; never hide negative or missing values.
- Inbound quantities are time-aware: include only supply expected within the planning horizon and clearly separate overdue/uncertain deliveries.
- Support location-level planning; do not net stock across locations unless the owner explicitly enables transfers and a separately audited transfer assumption exists.

## 5. Recommendation rules
Use deterministic, versioned calculations; expose the formula and assumptions in the UI.
- Lead-time demand = average daily demand × confirmed lead-time days.
- Reorder point = lead-time demand + configured safety stock.
- Target stock = average daily demand × (confirmed lead-time days + review-period days) + configured safety stock.
- Net available = on-hand − reserved − blocked/damaged + eligible confirmed inbound.
- Suggested quantity = max(0, target stock − net available), rounded up to the confirmed order multiple; then enforce confirmed MOQ.
- If a supplier constraint is unknown, show an unconstrained planning estimate separately and mark supplier-ready quantity as unavailable. Do not fabricate a supplier pack/MOQ.
- If demand, stock, units, lead time or inbound state is insufficient, do not produce a confident order quantity. Return “Needs setup” or “Review data” with exact missing evidence.
- Never label a recommendation “optimal” or promise no stockout. Display estimate, uncertainty and owner confirmation requirement.

## 6. Supplier comparison
- Compare suppliers only when item identity, base unit, conversion, pack size, tax/discount and price basis are comparable and confirmed.
- F2 price intelligence may supply optional observations; F9 must support manual/CSV supplier constraints and must remain usable with F2 disabled.
- Show MOQ, order multiple, lead time, expected arrival and known price basis separately. Do not rank incomparable offers or infer a cheapest landed cost from incomplete tax/freight data.

## 7. Owner workflow
1. Setup/import planning items and confirm units.
2. Add or import demand observations and stock snapshots.
3. Add inbound orders and confirm supplier lead time/MOQ/pack constraints.
4. Review readiness and data freshness.
5. Inspect recommendation calculation and source evidence.
6. Edit, defer, dismiss or approve for manual ordering.
7. Mark ordered/received only against owner-entered or imported evidence; preserve recommendation history.
No automated purchasing, supplier messaging, payment, or inventory posting.

## 8. API and UI contract
- Item CRUD; CSV import with preview, row-level validation and idempotency. Current CSV format imports item-level demand observations using `sku,name,base_unit,quantity_base,period_start,period_end` and optional `source_reference` (maximum 1,000 rows / 5 MB).
- Demand observation and stock snapshot intake; inbound supply and supplier constraint CRUD/import.
- Planning settings read/update with audit history.
- Recommendation generation/list/detail with deterministic calculation trace and source links. Current API persists immutable calculation snapshots and exposes per-item history.
- Owner decision actions are append-only and audited; each action references a specific immutable snapshot. There is no mutable decision overwrite.
- Dashboard states: Ready, Partial data, Needs setup, Review data, Stale data; filters for location, category, supplier and period.
- Every recommendation shows data coverage, last-updated timestamps, missing inputs, assumptions, confidence/readiness and reason codes.

## 9. Security, integrity and privacy
- Tenant/business scoping on every query, import, mutation, recommendation and export.
- Strict validation for quantities, units, dates, currencies and conversion factors; use decimal arithmetic, never binary floating point for quantities or money.
- Prevent cross-tenant source-reference collisions and replayed imports; mutations are auditable.
- Original imported evidence is preserved; corrections create new versions/events.
- Restrict supplier/customer personal data to authorized roles; use display text where F9 does not need linked identities.
- Recommendation generation is idempotent for the same input snapshot and formula version; concurrent owner decisions cannot overwrite one another silently.

## 10. Acceptance tests
- F9 works with only shared platform + `smart_purchasing`; all F1–F8 entitlements disabled.
- Disabling F2, F6, inventory, purchase or sales modules does not break manual/CSV F9 workflows.
- Non-entitled direct API requests are denied; workspace/business isolation covers all endpoints and background jobs.
- Demand uses itemised evidence only; aggregate totals, cancelled/reversed sales and duplicate imports are handled correctly.
- Stock availability reconciles on-hand, reserved, blocked/damaged and confirmed inbound without double counting.
- Unknown/stale lead time, MOQ, pack size, unit conversion or stock count results in explicit qualification/abstention.
- Formula, rounding, MOQ and order-multiple edge cases; zero/negative/sparse demand; stockout and overstock scenarios.
- Supplier comparison blocks non-comparable units or incomplete price bases.
- Owner actions are audited, idempotent and never trigger an external order.
- Recommendation snapshot remains explainable after source inputs change; stale recommendation is flagged and regenerated rather than silently rewritten.

## 11. Delivery sequence
1. F9-T001: planning input taxonomy, configurable parameters, formulas, readiness/abstention and standalone-data contract.
2. F9-T002/T003: item demand observations, stock snapshots and inbound supply calculations.
3. F9-T004/T005: deterministic reorder engine and confirmed supplier constraints.
4. F9-T006: evidence-linked recommendation list and dashboard.
5. F9-T007: owner decision workflow; manual ordering only.
6. F9-T008: regression, entitlement-only, tenant-isolation, data-quality and edge-case validation.

Do not mark F9 complete until API, migration, web build, entitlement, tenant isolation, calculation golden tests, import replay, concurrency and standalone-independence acceptance checks pass.
