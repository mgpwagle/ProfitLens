# ProfitLens — Business Requirements Document (BRD)
**Version:** 1.1  
**Status:** Expanded scope — ready for product/design review  
**Product:** ProfitLens  
**Repository:** mgpwagle/ProfitLens  
**Supersedes:** BRD v1.0 (retained for history)

## 1. Executive summary
ProfitLens is an AI-assisted business intelligence platform for independent small businesses. It turns the invoices, bills, sales summaries, expense records, stock files, customer records and operational data owners already have into reliable business records, analysis and practical actions. It is not a replacement for accounting software, POS or ERP.

**Core workflow:** Capture/upload → extract → validate → human review → post approved records → calculate → analyse → recommend → owner decides.

The product has ten named intelligence features. Each is a first-class product requirement, not an optional idea. Some require specific source data; when that data is absent, the feature must show a clear coverage status rather than fabricate an answer.

## 2. Product vision and principles
- Minimise manual entry; no mandatory integration with existing POS/accounting systems.
- Mobile-first capture using Flutter and a responsive React web dashboard.
- AI assists extraction, classification, anomaly explanation and natural-language interaction; deterministic backend logic is the financial/inventory system of record.
- Every insight must be explainable, linked to source records and disclose data coverage, confidence and assumptions.
- No unsupported claims, invented transactions, inferred stock quantities or inferred payments.
- Owner remains in control; recommendations are advisory and never execute purchases, payments, staff actions or price changes automatically.
- Modular monolith first; avoid premature microservices.
- Design and approve the complete clickable prototype before production implementation.

## 3. Target customers and rollout
Initial: independent grocery/provision retailers, hardware/electrical shops, mobile/electronics retailers, wholesalers and distributors. Later: restaurants, manufacturers and service businesses. Feature availability is driven by data readiness and business type, not by pretending every customer has every dataset.

## 4. Ten required AI/business intelligence features

### F1. AI Profit Leakage Detector
**Purpose:** Identify where potential gross profit is being lost or eroded and direct the owner to evidence.
**Inputs:** Posted itemised purchases and sales, product costs, discounts/returns, inventory adjustments, wastage/damage, supplier price history and relevant stock counts.
**Requirements:**
- Detect margin deterioration by product/category over configurable periods.
- Flag unusual purchase-cost increases, selling-price reductions, discount spikes, returns, wastage and negative/abnormal margin.
- Identify discrepancies between expected and recorded stock movement only where opening stock and movement coverage are adequate.
- Rank alerts by estimated financial impact, urgency and confidence.
- Show calculation, comparison period, affected SKUs, source documents and data gaps.
- Separate confirmed loss/recorded wastage from suspected leakage or anomaly; never label an anomaly as theft/fraud.
- Allow owner to acknowledge, dismiss with reason, assign follow-up and mark resolved.
**Acceptance:** An alert can be reproduced from posted records; missing cost/stock data suppresses or qualifies the alert; no unsupported monetary loss is asserted.

### F2. Supplier Price Intelligence
**Purpose:** Monitor supplier price movements and identify comparable purchasing opportunities.
**Inputs:** Validated purchase invoice lines, supplier identity, product/alias mapping, pack size/unit conversion, tax, discount and freight/landed cost where recorded.
**Requirements:**
- Maintain supplier-by-product price history and show trends.
- Compare suppliers only on normalized comparable units and equivalent tax/discount basis.
- Flag price increases/decreases, outliers and changes in discount/terms where recorded.
- Show last price, previous price, percentage change, date, quantity and source invoice.
- Highlight non-comparable or unconfirmed pack sizes rather than generating a false ranking.
- Support owner notes and supplier review status.
**Acceptance:** Same-product comparisons require confirmed product match and unit conversion; every comparison links to source invoice lines.

### F3. Customer Retention Analysis
**Purpose:** Understand repeat purchase behaviour and customer inactivity.
**Inputs:** Posted itemised sales with stable customer IDs, customer master/aliases and returns.
**Requirements:**
- Show active, repeat, new and lapsed customer counts for selected periods.
- Calculate repeat-purchase rate, purchase frequency, recency and cohort trends when data supports them.
- Identify customers whose purchase frequency has materially changed.
- Provide customer-level drill-down only for authorized users.
- Do not merge people solely because names or phone fragments look similar; ambiguous identity requires review.
- Clearly state when anonymous retail bills make retention metrics unavailable or partial.
**Acceptance:** Metrics use stable customer identity and disclosed time windows; anonymous sales are excluded from customer-level retention metrics.

### F4. Cash-Flow Analysis
**Purpose:** Explain actual recorded cash movement and near-term obligations without confusing invoices with payments.
**Inputs:** Explicit payment/receipt records, bank/cashbook imports, payment allocations, opening balances, receivables/payables and due dates where available.
**Requirements:**
- Maintain separate invoice, payment, receipt and allocation records.
- Show recorded cash/bank inflows and outflows by date, account and category.
- Show receivables/payables and ageing only when invoice status, due dates and payment allocations are sufficiently complete.
- Provide operating cash movement summaries and a configurable short-term cash outlook based on recorded obligations and clearly labelled assumptions.
- Reconcile imported bank/cashbook lines to invoices/payments; unresolved matches enter review.
- Never treat an invoice as proof of payment or assume cash settlement.
- Label forecast separately from actuals and expose assumptions/scenarios.
**Acceptance:** Cash totals derive only from recorded transactions; invoice-only businesses see a clear data gap and no fabricated cash balance or forecast.

### F5. Employee Productivity Analysis
**Purpose:** Help owners understand operational workload and measurable productivity without creating unfair or unsupported employee rankings.
**Inputs:** Explicit staff IDs, shifts/attendance, task/role data and optionally sales/transactions attributed to staff, with authorized access.
**Requirements:**
- Track scheduled/recorded hours, attendance exceptions, task completion and attributable sales/service metrics where captured.
- Show team and role-level trends before individual comparisons.
- Normalize comparisons for hours worked, role, shift and opportunity where possible.
- Flag missing or inconsistent records; do not infer attendance or assign anonymous sales to staff.
- Apply role-based access; restrict individual-level reports to authorized owners/managers.
- Avoid opaque AI scoring; display transparent measures and context.
**Acceptance:** Individual metrics are unavailable unless reliable staff attribution and time/role data exist; every metric displays its denominator and period.

### F6. Product Profitability Analysis
**Purpose:** Show which products/categories contribute revenue and gross profit and where margin is changing.
**Inputs:** Itemised sales, returns, purchase/weighted-average cost, discounts and taxes as configured.
**Requirements:**
- Show units, net sales, COGS, gross profit and gross margin by product/category/period.
- Support trends, contribution ranking and margin movement.
- Show cost coverage and distinguish known, estimated and unavailable COGS.
- Use weighted-average cost for MVP, with auditable cost snapshots at posting; FIFO may be considered later.
- Treat sales returns and purchase returns consistently.
- Do not call gross profit net profit; net profit requires operating expenses and adjustments.
**Acceptance:** Product gross profit is displayed only where cost coverage meets configured rules; assumptions and missing data are visible.

### F7. Expense Leak Detector
**Purpose:** Identify unusual, duplicate, misclassified or rapidly increasing operating expenses.
**Inputs:** Expense invoices/receipts, expense spreadsheets, categorized entries, vendor, dates, amounts, tax and optional payment records.
**Requirements:**
- Categorize expenses with confidence and owner correction.
- Detect possible duplicates using supplier, invoice number, date, amount and document fingerprint; candidates require review.
- Flag category/vendor spend spikes and recurring expense changes against comparable periods.
- Show budget variance where owner has configured a budget.
- Separate booked expense from cash payment; do not infer payment from a bill.
- Show source evidence and allow dismiss/resolve/reclassify.
**Acceptance:** Duplicate/anomaly alerts are review candidates, not automatic deletions or accusations; each alert shows matching evidence and comparison basis.

### F8. Customer Complaint Analysis
**Purpose:** Turn complaint and feedback records into actionable service and product-quality themes.
**Inputs:** Imported complaint logs, feedback forms, support messages or manually entered cases; customer/product/store references where available.
**Requirements:**
- Capture source, date, channel, issue, product/category, severity, status and resolution.
- Classify themes/sentiment with confidence; retain original text.
- Show complaint volume and themes over time, recurring issues and resolution time.
- Link complaints to product/supplier/store only when the reference is reliable.
- Mask or restrict personal data according to role and retention settings.
- Human review required for low-confidence classifications and any sensitive/high-impact action.
**Acceptance:** Every summarized theme is traceable to underlying complaints; no complaint is invented and no unsupported causal claim is made.

### F9. Smart Purchasing Assistant
**Purpose:** Recommend what and how much to reorder, with transparent reasoning.
**Inputs:** Posted itemised sales, current inventory ledger, confirmed purchase orders/inbound stock if supported, supplier lead times, pack/MOQ constraints and owner-configured safety stock.
**Requirements:**
- Calculate sales velocity over configurable windows and identify seasonality only when sufficient history exists.
- Estimate days of cover and projected stockout date using reliable stock and sales data.
- Suggest reorder quantity based on target cover, lead time, safety stock, current stock and confirmed inbound quantities.
- Respect supplier MOQ, pack sizes and preferred supplier where configured.
- Explain each recommendation and show data freshness/coverage.
- Support owner approval, edit, defer and dismiss; never place an order automatically in MVP.
- Do not use aggregate-only Z reports to infer item-level sales or stock deductions.
**Acceptance:** Recommendation is reproducible from displayed inputs; insufficient sales/stock history results in a qualified or withheld suggestion.

### F10. AI Business Decision Assistant
**Purpose:** Provide a natural-language interface and ranked next actions across the other nine features.
**Inputs:** Authorized, posted ProfitLens records and feature outputs; source-document references; user question/context.
**Requirements:**
- Answer questions about sales, margin, suppliers, customers, expenses, cash, staff, complaints and inventory only from authorized business data.
- Rank actionable recommendations by impact, urgency, confidence and effort.
- Explain why an action is suggested, evidence used, assumptions, data gaps and expected/estimated impact range.
- Link every factual claim to underlying records, report rows or alert IDs.
- Ask for clarification or state “insufficient data” instead of guessing.
- Respect tenant and role permissions; do not expose restricted employee/customer data.
- No autonomous external actions, purchasing, payments or record posting.
**Acceptance:** Answers are grounded in current authorized data, reproducible where numerical, cite evidence, and explicitly abstain when required inputs are missing.

## 5. Shared operational modules and workflows
These are enabling product modules and are separate from the ten intelligence features:
1. Business onboarding, workspace, currency, timezone and business profile.
2. Upload centre: camera, image, PDF, XLS/XLSX, CSV and batch upload.
3. Document extraction, confidence, validation and source preview.
4. Review/correction/approval queue for ambiguous fields and entity matches.
5. Product catalogue, aliases, units and confirmed pack-size conversions.
6. Supplier and customer master records with safe identity matching.
7. Purchase invoices, purchase returns and supplier price history.
8. Itemised sales bills, sales returns and daily sales/Z-report reconciliation.
9. Inventory movement ledger and stock counts/adjustments.
10. Expense records, categories, budgets and optional payment references.
11. Cash/bank transaction import, receipts, payments and allocations.
12. Employee, role, shift and task records (when enabled).
13. Complaint/feedback case management (when enabled).
14. Dashboards, feature workspaces, alerts and recommendation centre.
15. Reports, exports, audit history, team/access controls, privacy and settings.

## 6. Source data, ledger and calculation rules
- Purchase invoice lines may increase inventory only after validation and posting.
- Itemised sales lines may reduce inventory only after validation and posting.
- Aggregate-only daily Z reports reconcile totals; they cannot create item-level quantities or stock deductions.
- When itemised bills and a Z report are both uploaded, itemised bills post sales and stock; Z report reconciles only. Never double count.
- Maintain an auditable movement ledger: opening stock, purchases, itemised sales, sales returns, supplier returns, damage/wastage, stock counts and adjustments.
- Weighted-average cost is MVP costing method; record cost snapshots and reversal handling.
- AI/OCR extracts and classifies; deterministic services validate arithmetic, units, duplicates, payment allocations, stock movements and financial calculations.
- Invoice/bill does not prove payment. Cash flow requires explicit receipt/payment/bank/cashbook data.
- Gross profit requires reliable COGS; net profit requires operating expenses and relevant adjustments.
- Stable customer identifiers are required for retention; staff attribution is required for employee productivity.
- Supplier comparisons require confirmed product identity and normalized units/pack sizes/tax/discount basis.
- Complaint trends require imported or entered complaint records.
- Every metric must be labelled recorded/calculated/estimated, with date range, coverage, freshness and assumptions.

## 7. User roles, privacy and governance
- Business owner/admin: full business-level access and configuration.
- Manager: configurable operational and insight access.
- Staff: minimum required operational access; no access to owner-only financial or employee insights unless granted.
- Enforce tenant isolation and authorization on every API and file access.
- Encrypt in transit and at rest; secure object storage; database holds metadata and structured extracted fields.
- Maintain audit history for uploads, corrections, approvals, postings, exports and permission changes.
- Provide export, deletion, retention and consent controls.
- Customer and employee personal data must be minimized and access-controlled.

## 8. Functional requirements
- Multi-tenant accounts, workspaces, roles and secure authentication.
- Multi-format upload, batch tracking, document fingerprinting and idempotency.
- OCR/AI extraction with confidence, source traceability and human review.
- Product, supplier, customer and unit catalogues with aliases and controlled matching.
- Purchase, sales, returns, expense, inventory and reconciliation ledgers.
- Explicit payment/receipt/cashbook records and allocations.
- Optional employee/shift/task and complaint/feedback records.
- Ten feature workspaces with readiness/coverage status, filters, drill-down and evidence.
- Alerts and recommendations with acknowledge, assign, dismiss and resolve lifecycle.
- Exports, audit history, retention and deletion workflows.
- Responsive Flutter Android and React web experiences.

## 9. Non-functional requirements
- Strong tenant isolation and authorization; security review before pilot.
- Encryption, backup/recovery, auditability and secure file storage.
- Responsive, accessible, low-friction UX for non-technical owners.
- Background OCR/import jobs, retries, idempotency and observability.
- Cost controls: file/page quotas, compression, batch processing, selective AI calls and provider abstraction.
- Deterministic financial calculations covered by automated tests.
- Performance targets to be finalized during architecture design using pilot data volumes.
- AI outputs must be bounded, logged appropriately and evaluated for factual grounding.

## 10. Technology baseline
- Android: Flutter.
- Web: React.
- Backend: PHP 8.3+ / Laravel.
- Database: MySQL 8.
- API: REST/JSON.
- Authentication: Laravel Sanctum, subject to security review.
- Background jobs: Laravel queues.
- OCR/AI: replaceable provider adapters.
- Development/deployment: Docker.
- Architecture: modular monolith.

## 11. Suggested domain entities
Business, User, Membership, Role, Upload, Document, Extraction, ReviewTask, Supplier, SupplierProduct, Customer, Product, ProductAlias, Unit, UnitConversion, Purchase, PurchaseLine, PurchaseReturn, Sale, SaleLine, SalesReturn, InventoryMovement, StockCount, Expense, ExpenseCategory, Budget, Payment, Receipt, BankTransaction, PaymentAllocation, Employee, Shift, Task, Complaint, ComplaintTag, Reconciliation, Insight, Alert, Recommendation, AuditEvent.

## 12. Feature readiness and graceful degradation
Each feature has status: **Available**, **Partial data**, **Needs setup**, or **Not enough data**. The interface must explain exactly what data is missing and how to provide it. Do not show invented or misleading scores to make a feature appear active. F5 Employee Productivity, F8 Complaint Analysis and F4 Cash-Flow Analysis may be disabled/limited for a business until required source records are provided, but remain in the product scope and design.

## 13. MVP acceptance criteria
- User can onboard a business and upload supported images/PDF/spreadsheets.
- Extraction shows source preview, confidence, validation errors and editable review.
- Validated purchase and itemised sales lines post idempotently to ledgers.
- Aggregate-only Z reports reconcile without item-level stock deductions or double counting.
- Inventory history is auditable and cost method is visible.
- Product profitability and supplier comparisons obey coverage and normalization rules.
- All ten feature workspaces exist in the approved prototype and have requirements, data dependencies, empty/partial states and evidence drill-down.
- Cash-flow reports use explicit payment/receipt/bank records only.
- Customer retention and employee productivity require stable identity/attribution.
- Complaint analysis uses real imported/entered cases and traceable themes.
- Alerts and AI recommendations link to source evidence and can abstain.
- Business data is tenant-isolated; export, audit and deletion controls exist.

## 14. Delivery roadmap
See `docs/IMPLEMENTATION_PLAN_v1.1.md` for phase-by-phase implementation, dependencies, deliverables, gates and feature sequencing. The ten features are delivered in staged releases; all ten are included in scope and design, not necessarily all enabled for every pilot customer.

## 15. Risks and mitigations
- Poor OCR: confidence thresholds, preview and human review.
- Product mismatch: aliases, normalized units and confirmation.
- False stock signals: ledger-only movements and Z-report guardrail.
- Misleading profit: cost coverage, recorded/calculated/estimated labels.
- Invoice/payment confusion: separate financial transaction records.
- False customer/staff identity: stable IDs and review.
- False leakage/fraud claims: anomaly wording, evidence and owner review.
- AI hallucination: grounded retrieval, deterministic calculations and abstention.
- High operating cost: quotas, selective calls, batching and provider abstraction.
- Sensitive data exposure: tenant isolation, least privilege, encryption and audit.

## 16. Open product decisions
- First pilot vertical and document formats.
- Opening-stock onboarding method.
- Tax-inclusive/exclusive presentation and landed-cost policy.
- Initial languages and regional invoice formats.
- Payment/bank import formats and reconciliation rules.
- Staff privacy/consent and role policy.
- Complaint channels and retention policy.
- Hosting region, retention, subscription and usage limits.

## 17. Success measures
- Upload-to-post time; extraction accuracy and correction rate.
- Duplicate prevention and reconciliation exception rates.
- Share of products with reliable cost/stock coverage.
- Number of evidence-backed alerts reviewed and resolved.
- Owner-reported usefulness of supplier/reorder recommendations.
- Cash-flow coverage of recorded payments versus invoices.
- Repeat-customer and complaint data coverage where applicable.
- Pilot activation, retention and willingness to pay.

## 18. Design-first approval gate
**No production coding until the complete clickable prototype has been reviewed and explicitly approved.** Prototype all ten feature workspaces, enabling workflows, empty/partial-data states, exception handling, mobile capture and responsive dashboard using clearly labelled sample data. Product owner approval is required before architecture implementation begins.


---

# 19. Feature-based subscription plans and access control

## 19.1 Commercial principle
ProfitLens is a modular subscription product. Each of the ten Intelligence tabs is a named feature. Customers receive access according to their active plan; higher plans unlock additional intelligence features. The feature catalogue should be visible to every user so they can understand what is available, but a locked feature must never pretend to be active.

Core business records are the foundation of the product. Plan restrictions must not prevent customers from viewing, correcting, exporting or deleting their own uploaded records and historical business data.

## 19.2 Proposed plan structure
The names and packaging below are a proposal for product review. Prices, quotas and final commercial terms are not approved yet.

| Feature / capability | Free Preview | Starter | Growth | Pro | Business |
|---|---|---|---|---|---|
| Workspace, business profile and basic dashboard | Yes | Yes | Yes | Yes | Yes |
| Upload, review and core records | Limited quota | Yes | Yes | Yes | Yes |
| Purchases, sales, expenses and inventory ledger | Trial/limited | Yes | Yes | Yes | Yes |
| F1 AI Profit Leakage Detector | Preview | Locked | Yes | Yes | Yes |
| F2 Supplier Price Intelligence | Preview | Yes | Yes | Yes | Yes |
| F3 Customer Retention Analysis | Preview | Locked | Yes | Yes | Yes |
| F4 Cash-Flow Analysis | Preview | Locked | Yes | Yes | Yes |
| F5 Employee Productivity Analysis | Preview | Locked | Locked | Locked/optional add-on | Yes |
| F6 Product Profitability Analysis | Preview | Yes | Yes | Yes | Yes |
| F7 Expense Leak Detector | Preview | Basic | Advanced | Advanced | Advanced |
| F8 Customer Complaint Analysis | Preview | Locked | Locked | Locked/optional add-on | Yes |
| F9 Smart Purchasing Assistant | Preview | Locked | Yes | Yes | Yes |
| F10 AI Business Decision Assistant | Example only | Locked | Limited | Full | Full |
| Advanced reports, team roles and locations | Basic | Standard | Expanded | Advanced | Configurable |

**Packaging rationale**
- **Free Preview:** Lets a prospective customer experience the workflow with limited processing and clearly marked sample/preview insights.
- **Starter:** Core records plus essential product, supplier and expense visibility for a small owner-operated business.
- **Growth:** Adds active operational intelligence: leakage, retention, cash-flow and smart purchasing.
- **Pro:** Adds broader decision support, deeper analysis and advanced reporting.
- **Business:** Adds people and complaint intelligence, expanded governance and configurable multi-user/multi-location capability.

Employee productivity and complaint analysis depend on explicit staff/shift and complaint data. Their presence in the Business plan does not mean those metrics can be generated without those inputs.

## 19.3 Feature catalogue and entitlement keys
Use stable, non-display feature keys so names and plan packaging can change without rewriting business logic:

| Key | Display name | Minimum proposed plan |
|---|---|---|
| `profit_leakage` | AI Profit Leakage Detector | Growth |
| `supplier_intelligence` | Supplier Price Intelligence | Starter |
| `customer_retention` | Customer Retention Analysis | Growth |
| `cash_flow` | Cash-Flow Analysis | Growth |
| `employee_productivity` | Employee Productivity Analysis | Business |
| `product_profitability` | Product Profitability Analysis | Starter |
| `expense_leak` | Expense Leak Detector | Starter (basic); Growth (advanced) |
| `complaint_analysis` | Customer Complaint Analysis | Business |
| `smart_purchasing` | Smart Purchasing Assistant | Growth |
| `decision_assistant` | AI Business Decision Assistant | Pro (limited from Growth) |

Plan-to-feature mapping must be data/configuration driven, versioned and editable by an authorized administrator. Do not hard-code plan names or feature checks throughout the React, Flutter or Laravel codebase.

## 19.4 Navigation and locked-tab experience
- Show all ten Intelligence tabs consistently on web and Android so customers can discover the full product.
- An included feature opens its working dashboard.
- A feature not included in the current plan opens a **locked feature preview page**, not a blank page, error or disabled dead-end tab.
- Locked tabs display a lock icon and a concise “Included in Growth/Pro/Business” badge.
- The preview page explains the feature's purpose, example business value, required source data, minimum plan and upgrade action.
- Preview numbers must be clearly labelled as illustrative sample data; never mix them with the customer's live business data.
- If the plan includes a feature but its data prerequisites are missing, show “Needs setup” or “Not enough data”, explain exactly what is missing and provide a route to upload/configure it. Do not show a paywall for a feature the customer already owns.
- If a recommendation points to a locked feature, show the same preview and upgrade route.
- The upgrade prompt should be contextual and respectful; it must not block uploads, review/correction, record posting, exports or access to core records.

## 19.5 Subscription lifecycle and entitlements
Required subscription states: `trial`, `active`, `past_due`, `grace_period`, `cancelled_at_period_end`, `expired`, `suspended`.

Requirements:
1. Every workspace has an authoritative subscription record and a set of feature entitlements.
2. The server determines access from the workspace subscription, plan version, add-ons (if introduced) and entitlement state. Never trust a plan value sent by the client.
3. Check entitlements on every protected API endpoint and background job. Hiding a tab in the UI is not access control.
4. A payment-success redirect from the browser is not sufficient to unlock features. Verify signed payment-provider webhooks and reconcile provider status.
5. Webhook handling must be idempotent and auditable.
6. Support configurable grace periods and retry policy. Exact durations are an open commercial decision.
7. On expiry/downgrade, preserve source records and historical insight results. Features not included in the new plan become read-only/locked after the disclosed grace period; do not delete customer data.
8. A successful upgrade unlocks entitled features without reinstalling the app or re-uploading existing records.
9. Feature usage quotas must be checked before billable OCR/AI processing starts. Show usage and limits to the owner.
10. Keep plan versions so changes to future plan packaging do not silently change existing customer terms.
11. Support an audited support override with actor, reason, expiry and affected workspace.
12. Provide data export and deletion regardless of subscription status, subject to applicable legal retention requirements.

## 19.6 Billing and plan-management screens
Add **Settings → Plan & Billing** with:
- Current plan, status, renewal date and next billing amount (when approved).
- Included and locked feature list.
- Usage counters and limits (uploads, pages, AI processing, users and locations where applicable).
- Side-by-side plan comparison and contextual upgrade/downgrade action.
- Payment history and invoice/receipt access.
- Cancellation, renewal and payment-status messaging.
- Clear explanation of what changes on downgrade, expiry or cancellation.

Support/admin view should show workspace, plan/version, entitlements, usage, payment reconciliation state and audited overrides.

## 19.7 Additional data model
Add these entities to the architecture/schema design:
- `Plan`, `PlanVersion`, `Feature`, `PlanFeature`
- `Subscription`, `SubscriptionEvent`, `Entitlement`
- `UsageEvent`, `UsageLimit`, `PaymentEvent`, `BillingInvoice`
- `FeatureAccessAudit`, `GracePeriod`
- `AddOn` and `SubscriptionAddOn` reserved for a later individual-feature purchase option.

Keep billing-provider integration behind an adapter. The payment provider is not selected in this BRD.

## 19.8 Acceptance criteria for plan-based access
- All ten feature tabs are visible and navigable in the approved web/mobile prototype.
- A feature included in the active plan opens its workspace.
- A feature excluded from the plan opens an informative locked preview with minimum plan and upgrade route.
- A plan-included feature with missing data shows a data-readiness state, not an upgrade prompt.
- Backend denies protected API access when the entitlement is absent, even if the client manually calls the endpoint.
- Verified payment updates subscription/entitlement state; a client-side success message alone cannot unlock a feature.
- Downgrade/expiry preserves customer records and historical results and applies the disclosed read-only/locked policy.
- Usage limits are visible and enforced before paid processing starts.
- Subscription and entitlement changes are recorded in an audit history.
- Customers can export their own business records even if their plan has expired.

## 20. Commercial decisions requiring owner approval
Do not implement live billing or advertise final plan prices until the product owner approves:
1. Final plan names and monthly/annual prices.
2. Free preview duration and upload, page and AI quotas.
3. Whether individual intelligence features can be bought as add-ons, or only through plan upgrades.
4. Seat and location limits for each plan.
5. Grace period, payment retry, cancellation and downgrade policy.
6. Refund policy, tax treatment and billing provider.
7. Whether F5 and F8 are included in the first paid Business release or remain a later release.

**Status:** The plan matrix is a proposed packaging model for prototype and product review. Pricing and legal/commercial terms remain unapproved.

## 21. Updated delivery gates
- **P1 UX prototype:** Add locked/unlocked states for every feature, plan comparison, feature preview and Plan & Billing screen. Demonstrate the same behaviour on web and mobile using sample subscription states. Every tab must work.
- **P2 architecture:** Design tenant-scoped plan, plan-version, feature, subscription, entitlement, usage and audit schema.
- **P3 foundation:** Implement server-side entitlement middleware and a testable mock subscription provider before connecting real payments.
- **Billing release:** Integrate the selected payment provider only after plan names, prices, quotas, cancellation and tax rules are approved.
- **Production gate:** Run tests proving both allowed and denied feature access, payment webhook idempotency, downgrade preservation and export access.
