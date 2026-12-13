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


## 22. Synthetic 100-persona review: questions, requirements and product solutions

**Review evidence and wording:** The 100 entries below represent scenario questions assigned to synthetic personas U001–U100. They are concise normalized review prompts, not verbatim quotations from real customers. The panel was simulated from requirements and prototype source; it is not 100 recruited/interviewed users or 100 independently hosted AI agents. These findings are design inputs, not proof of market validation. The detailed roster and review-round record remain in `docs/reviews/PROTOTYPE_100_AGENT_REVIEW_v1.md`.

### 22.1 U001–U010 — Independent retail owners

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U001 Kirana owner | Can I understand today's sales and margin without accounting knowledge? | Plain-language owner dashboard; separate sales, gross profit and net profit; show period, coverage and definitions. |
| U002 Provision-store owner | Can I upload supplier invoices and daily sales summaries? | Guided camera/PDF/spreadsheet upload; batch status; distinguish itemised sales from aggregate Z summaries; explain reconciliation. |
| U003 Grocery owner | Can I distinguish stock value from cash in hand? | Separate inventory valuation, recorded cash/bank balance and receivables; never infer cash from stock or invoices. |
| U004 Hardware owner | Can I identify slow-moving items and compare pack sizes? | Stock-age/velocity views with date coverage; confirmed unit/pack conversions before supplier comparison. |
| U005 Electrical-shop owner | Can I verify supplier price changes on matching units? | Supplier-product history with normalized units, tax, discounts and source invoice evidence; flag incomparable lines. |
| U006 Mobile-shop owner | Can I see profitability when product costs differ by batch? | Auditable weighted-average cost snapshots for MVP; show cost coverage and returns; disclose that FIFO is not MVP. |
| U007 Electronics retailer | Can I trace a margin alert to the source bill? | Every alert links to source document, posted lines, formula, comparison period and confidence. |
| U008 Apparel owner | Can I filter category performance without complex setup? | Simple category filters, sensible defaults, saved date ranges and clear empty states. |
| U009 Cosmetics retailer | Are repeat customers counted only when IDs are reliable? | Stable customer IDs and reviewed identity matching; anonymous/ambiguous sales excluded and coverage disclosed. |
| U010 Stationery owner | Can I start with spreadsheets instead of a new POS? | XLS/XLSX/CSV import, column mapping, preview, validation and correction; no mandatory POS integration. |

### 22.2 U011–U020 — Business operating models

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U011 Single-outlet operator | Is the overview understandable for one small shop? | Single-location defaults and concise dashboard without enterprise setup. |
| U012 Two-branch owner | Can I tell which location each metric belongs to? | Location dimension on records, filters and reports; branch-scoped permissions and consolidated view. |
| U013 Small wholesaler | Can I handle bulk purchase lines and units? | Large-line imports, pack/unit catalogue, confirmed conversions and bulk review tools. |
| U014 Distributor | Are supplier comparisons based on equivalent units? | Normalize product, pack, quantity, tax, discounts and landed-cost components; suppress invalid comparisons. |
| U015 Rural retailer | Are actions clear without advanced digital skills? | Plain language, guided steps, minimal jargon, helpful examples and recoverable workflows. |
| U016 Seasonal retailer | Can I compare periods without misleading seasonality? | Like-for-like date comparison, seasonality caveats and minimum-history checks; no unsupported seasonal forecast. |
| U017 Family-run shop | Can multiple family roles work with accountability? | Owner-configurable roles, least-privilege access, named approvals and audit history. |
| U018 Owner plus cashier | Are owner decisions separated from cashier tasks? | Role-based navigation and API authorization; cashier sees only assigned operational actions. |
| U019 Cash-and-UPI retailer | Are receipts distinct from invoices? | Separate invoice, receipt, payment and allocation records; reconcile UPI/bank imports without double counting. |
| U020 Credit-sales retailer | Are receivables distinguished from cash received? | Receivable ageing based on due dates and allocations; unpaid invoice never counted as cash. |

### 22.3 U021–U030 — Low-tech and first-time users

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U021 First-time smartphone user | Are labels and actions obvious? | Plain-language labels, one primary action per step, contextual help and undo/recovery where safe. |
| U022 Low digital-literacy owner | Can I upload and review without training? | Guided upload wizard, annotated examples, progress states and clear exception resolution. |
| U023 Non-English-first owner | Is the language simple and extensible? | Localization-ready UI, simple English baseline, locale-aware dates/numbers and translated validation messages in supported locales. |
| U024 Busy owner | Can I find the most important next action quickly? | Prioritized action inbox with impact/urgency, concise summaries and deferred follow-up. |
| U025 Older shopkeeper | Are text, contrast and tap targets comfortable? | Scalable typography, accessible contrast, large touch targets and reduced visual density. |
| U026 WhatsApp-oriented owner | Does upload feel familiar and guided? | Camera/gallery/file picker, clear upload confirmation and status; do not imply WhatsApp integration unless built. |
| U027 Spreadsheet-only user | Can I map columns correctly? | Import preview, column mapping, sample rows, type validation and reusable mapping profiles. |
| U028 Paper-bill user | Is camera capture prominent and understandable? | Guided capture, edge/blur checks, multi-page capture, retake and source-image preservation. |
| U029 Part-time owner | Can I resume unfinished review work? | Persistent draft/review queue, saved progress, reminders and safe resume after sign-in. |
| U030 New business owner | Does onboarding explain what data is needed first? | Business-type onboarding checklist, minimum viable upload sequence and feature readiness explanation. |

### 22.4 U031–U040 — Inventory-focused operators

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U031 Fast-moving goods manager | Are stock and reorder signals actionable? | Velocity, days-of-cover and reorder rationale based on posted sales and current ledger; disclose freshness. |
| U032 Slow-moving stock manager | Can I identify ageing inventory? | Ageing buckets based on traceable receipt/movement dates; distinguish estimated age where opening stock history is incomplete. |
| U033 Perishable-goods retailer | Can I track expiry and near-expiry stock? | Optional batch/lot and expiry capture, near-expiry alerts and FEFO workflow where batch data is recorded; do not infer expiry. |
| U034 Mixed-unit clerk | Are pack conversions confirmed? | Conversion setup/review with effective date and audit; block calculations when pack size is ambiguous. |
| U035 High-SKU owner | Can I find products quickly? | Search, filters, aliases, barcode field reserved/optional, pagination and duplicate-candidate review. |
| U036 Stock-count supervisor | Can I distinguish physical count from ledger balance? | Stock-count sessions, variance report, approval and adjustment movement; preserve before/after audit trail. |
| U037 Returns-heavy retailer | Are customer and supplier returns separate? | Distinct return workflows, links to original sale/purchase where available and correct inventory/financial reversals. |
| U038 Damage-prone owner | Can I record damage and wastage explicitly? | Reason-coded wastage/damage movements, quantity/cost impact, evidence and approval. |
| U039 New-product buyer | Are ambiguous catalogue matches reviewed? | Confidence-based product matching queue; no silent merge; owner confirmation and alias history. |
| U040 Multi-supplier buyer | Can I compare equivalent products across vendors? | Canonical product identity and normalized units; show non-comparable status when equivalence is unconfirmed. |

### 22.5 U041–U050 — Finance and reconciliation users

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U041 Cashbook maintainer | Are inflows/outflows based on recorded payments? | Payment/receipt/bank ledger as source of cash movement; invoices remain separate. |
| U042 UPI-heavy merchant | Can receipts be allocated without double counting? | Allocation workflow, unmatched receipt queue, idempotent import and reconciliation status. |
| U043 Bank-reconciliation user | Can I see unmatched bank transactions? | Bank import, candidate matching, manual review, partial allocation and reconciliation report. |
| U044 GST invoice user | Are tax and discounts handled fairly in comparisons? | Configurable tax/discount treatment and comparable landed/unit-cost basis; retain original values and calculation breakdown. |
| U045 Credit-control clerk | Are due invoices not shown as cash? | Receivables/payables ageing separated from cash balances and forecasts. |
| U046 Gross-profit owner | Is gross profit limited to known COGS coverage? | COGS coverage thresholds, known/estimated/unavailable labels and no net-profit mislabeling. |
| U047 Expense-book maintainer | Can I categorize and review expenses? | Expense categories, confidence, correction, duplicate candidates and audit trail. |
| U048 Finance consultant | Can I export traceable source records? | Role-controlled CSV/XLSX/PDF exports with date filters, source IDs and export audit. |
| U049 Irregular-cash-flow owner | Are forecast assumptions visible? | Scenario-based forecast with explicit assumptions, confidence and actual-versus-forecast distinction. |
| U050 Period-comparison owner | Are date ranges comparable? | Visible date range, prior-period logic, timezone and incomplete-period warnings. |

### 22.6 U051–U060 — Staff and daily operations

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U051 Cashier | Are daily tasks simple and separated from analytics? | Task-focused cashier view and least-privilege permissions. |
| U052 Store manager | Can I see assigned actions without restricted staff data? | Assignment inbox and field-level/API authorization for sensitive employee insights. |
| U053 Purchase clerk | Can I review invoice exceptions? | Supplier invoice review queue with source preview, editable fields and approval/posting separation. |
| U054 Stock clerk | Can I record movement types clearly? | Guided movement reasons for purchase, sale, return, damage, wastage, count and adjustment. |
| U055 Accountant | Can I audit corrections and postings? | Immutable audit events, reversal/correction workflow and actor/time/source references. |
| U056 Shift supervisor | Are shift/task measures contextualized? | Shift/role/time denominators and coverage warnings; compare like-for-like shifts. |
| U057 Part-time employee | Is productivity not inferred from missing shifts? | No inferred attendance; missing data state and transparent attribution rules. |
| U058 Team owner | Are permissions and approvals understandable? | Role matrix, approval thresholds, access preview and permission-change audit. |
| U059 Back-office operator | Can I correct OCR before posting? | Field-level correction with original extraction retained, confidence and validation feedback. |
| U060 Temporary-staff manager | Can access be limited and revoked? | Time-bounded/invited accounts, least privilege, session revocation and access audit. |

### 22.7 U061–U070 — Supplier and purchasing workflows

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U061 Single-supplier buyer | Can I see historical price movement? | Supplier-product timeline with invoice date, quantity, price basis and source link. |
| U062 Multi-supplier buyer | Are alternatives compared fairly? | Equivalent-product matching and normalized net unit cost; disclose non-comparable records. |
| U063 Bulk-discount buyer | Are discounts normalized? | Store gross price, discount, tax and net landed-cost components separately; expose formula. |
| U064 Variable-pack buyer | Are pack sizes confirmed? | Pack-size/unit conversion review; block ranking until confirmed. |
| U065 Lead-time buyer | Are reorder suggestions based on confirmed lead time? | Supplier/product lead-time field with source/owner confirmation, freshness and conservative fallback. |
| U066 MOQ buyer | Are reorder quantities advisory and reviewable? | Apply configured MOQ/pack multiples; show unrounded need and final suggested quantity; owner approval only. |
| U067 Supplier-returns buyer | Are returns reflected in movement history? | Supplier return record and linked reversal movement/cost treatment. |
| U068 Price-change buyer | Can I verify each alert? | Alert-to-invoice evidence, formula and comparison window. |
| U069 Substitute-product buyer | Are non-equivalent items kept separate? | Substitution groups explicitly configured by owner; never equate substitutes automatically. |
| U070 Purchase approver | Is approval required before ordering? | Recommendation-only MVP; draft/export purchase request optional; no automatic order placement. |

### 22.8 U071–U080 — Customer and complaint workflows

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U071 Repeat-customer owner | Are repeat rates based on stable IDs? | Stable customer identity and disclosed denominator/period. |
| U072 Anonymous-sales retailer | Is low identity coverage visible? | Anonymous-sale share and partial/unavailable retention state. |
| U073 Loyalty operator | Can identity matches be reviewed? | Candidate merge queue, audit trail and reversible merge policy. |
| U074 Customer-service lead | Can complaints be imported and tracked? | Complaint case intake/import, status, owner, category, resolution and source retention. |
| U075 WhatsApp-complaint owner | Does the app avoid inventing complaints? | Manual/imported case creation only; integration only when explicitly implemented and authorized. |
| U076 Returns desk | Are complaints distinct from returns? | Separate complaint and return records with optional evidence-linked relationship. |
| U077 Privacy-conscious owner | Are customer identifiers minimized? | Data minimization, masking, role-based access, retention and deletion controls. |
| U078 Low-volume complaint owner | Are small samples labeled? | Sample-size thresholds and caveats; suppress overconfident trend/sentiment claims. |
| U079 Multi-language feedback reviewer | Can classifications be checked against original text? | Preserve original text, language/confidence metadata, editable tags and translation disclosure. |
| U080 Sensitive-complaint owner | Are access and source records controlled? | Restricted case permissions, sensitive-data masking, audit and retention policy. |

### 22.9 U081–U090 — Trust, privacy and risk

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U081 Employee privacy advocate | Are staff insights role-limited and transparent? | Role-based access, team-first reporting, transparent metrics and access audit. |
| U082 False-positive-sensitive owner | Are leakage alerts investigation leads, not accusations? | Use anomaly language, evidence/confidence and owner review; never infer theft/fraud. |
| U083 Data-protection reviewer | Are export, deletion, retention and consent discoverable? | Privacy centre/settings, clear retention controls, export/delete workflows and audit. |
| U084 Audit reviewer | Can corrections and approvals be traced? | Append-only audit trail for uploads, edits, approvals, postings, exports and permissions. |
| U085 Tenant-isolation reviewer | Is each business's data isolated? | Tenant-scoped data access, object-storage authorization and automated cross-tenant denial tests. |
| U086 AI reliability reviewer | Can the assistant abstain without evidence? | Evidence-grounded responses, source links, confidence and explicit insufficient-data response. |
| U087 AI-error-conscious owner | Is human confirmation required before posting? | AI extraction remains draft; deterministic validation and authorized human approval before posting. |
| U088 Security-conscious owner | Does prototype avoid requesting secrets/payment credentials? | No real credentials in prototype; secure provider-hosted payment flow later; never store card secrets. |
| U089 Subscription-fairness reviewer | Are records preserved after downgrade? | Preserve customer data/history; apply disclosed read-only/locked policy; export remains accessible. |
| U090 Commercial-transparency reviewer | Are prices and quotas clearly unapproved? | Label plan packaging as proposed; no live charge or final pricing claim before owner approval. |

### 22.10 U091–U100 — Mobile, accessibility and edge cases

| Persona | Review question / concern | Required product solution |
|---|---|---|
| U091 Android small-screen user | Does navigation fit a narrow phone? | Responsive navigation, no clipped controls, device-width testing and reachable primary actions. |
| U092 Older Android user | Is the experience lightweight? | Performance budget, compressed assets, graceful loading and low-memory testing. |
| U093 Low-bandwidth user | Is it clear when no live service is connected? | Explicit demo/sample-data banner and clear offline, pending, failed and retry states in production. |
| U094 One-handed user | Are key actions reachable? | Thumb-reachable primary actions, sensible bottom navigation and large tap targets. |
| U095 Screen-reader user | Are controls and charts accessible? | Semantic labels, focus order, accessible names, chart text summaries and screen-reader testing. |
| U096 Keyboard-only user | Can all controls be operated without a pointer? | Keyboard navigation, visible focus, logical tab order and no keyboard traps. |
| U097 High-zoom user | Does layout avoid horizontal overflow? | Reflow at 200% zoom, responsive tables/cards and no loss of essential content. |
| U098 Web/mobile switcher | Is preview state understandable across clients? | Consistent terminology, responsive parity and clearly disclosed prototype-only local state. |
| U099 Shared-device user | Is workspace context visible without exposing real data? | Workspace/account indicator, session timeout/sign-out and privacy-safe demo data. |
| U100 Subscription-newcomer | Can I distinguish feature lock from missing data? | Separate entitlement and data-readiness states, minimum-plan explanation and setup guidance. |

### 22.11 Cross-cutting product requirements derived from the panel

1. **Usability:** Plain-language onboarding, guided upload/review, resumable work, useful defaults, localization readiness, accessible typography and predictable navigation.
2. **Inventory integrity:** Ageing/slow-moving analysis, optional batch/expiry tracking, stock counts, returns, damage/wastage and explicit movement reasons.
3. **Finance integrity:** Separate invoices from receipts/payments, bank reconciliation, partial allocations, receivable ageing and explicit forecast assumptions.
4. **Supplier/purchasing integrity:** Confirmed product equivalence, normalized units/discount/tax/landed cost, confirmed lead times/MOQs and owner-approved recommendations.
5. **Customer/staff privacy:** Stable identifiers, reviewable identity matches, role restrictions, masking, retention and no inferred attribution.
6. **AI trust:** Source-linked claims, deterministic calculations, confidence/coverage disclosure, abstention on insufficient evidence and human approval before posting.
7. **Multi-location:** Location-aware records, dashboards, consolidated views and branch-level permissions; scope and rollout sequencing to be confirmed.
8. **Mobile/accessibility:** Responsive web, Flutter device testing, keyboard and screen-reader access, zoom/reflow, low-bandwidth and shared-device handling.
9. **Commercial fairness:** Clear proposed-plan disclosure, separation of locked versus missing-data states, preservation of records after downgrade and export rights.
10. **Prototype honesty:** All sample data and local demo controls labeled; no implication of live OCR, AI, billing, database, bank or messaging integrations.

### 22.12 Scope classification and release guardrails

- **MVP/core correctness:** upload and resumable review, source traceability, ledger movements, returns, stock counts, explicit payment/receipt records, bank reconciliation basics, role/tenant security, data-readiness states, evidence-grounded AI and accessible responsive navigation.
- **MVP where needed by pilot:** category filtering, supplier price normalization, stock ageing, expense review and customer identity review.
- **Optional/phase-later:** expiry/batch/lot tracking, advanced multi-branch consolidation, advanced localization, barcode workflows, WhatsApp integrations, advanced forecast scenarios and richer staff/task analytics.
- Do not claim any item is implemented solely because it is added to this BRD. Each requires backlog work, acceptance tests and evidence.
- Commercial packaging and precise release scope remain subject to owner approval.


## 23. Account identity, authentication, business onboarding and multi-tenant workspace (required for 100,000-user target)

### 23.1 Account lifecycle and authentication
- Provide dedicated responsive sign-up, sign-in, sign-out, email verification, password reset, session-expiry recovery and account-recovery flows for web and Flutter mobile.
- Support verified email as the primary account identifier; phone verification is optional or risk/policy-driven. Never treat an unverified email/phone as verified.
- Provide secure password policy, breached-password/rate-limit protections, login throttling, CSRF protection for browser sessions, secure cookie/session handling, token revocation for mobile/API sessions, and optional MFA/passkeys as a staged enhancement.
- Do not store plaintext passwords, access tokens or authentication secrets in browser localStorage. Use a reviewed authentication framework and server-side controls.
- Allow one person to belong to multiple business workspaces, and multiple invited people to collaborate in one workspace under explicit roles and permissions.
- Provide account deletion/export request workflows, notification preferences and active-session/device management subject to retention/legal controls.

### 23.2 Personal profile versus business profile
- Keep the **person/account profile** separate from the **business/workspace profile**. One login may own or be invited to several businesses; a business may have several users.
- Personal profile fields: full name, verified email, optional verified phone, preferred language, profile image (optional), notification preferences and account recovery/security settings.
- Business profile fields: display/trading name, legal name (optional), business type/model, industry/category, address, city, state/region, postal code, country, base currency, timezone, financial year and optional tax registrations such as GSTIN/PAN where relevant.
- Collect only fields needed for product configuration and selected workflows. Mark optional fields clearly; explain why sensitive identifiers are requested; do not require tax IDs for a business that does not need them.
- Business type and industry should be configurable and extensible, not a fixed list that blocks onboarding. Support other/custom values and later editing.
- Separate business legal identity, store/branch display identity and workspace name. Do not overwrite the owner identity when business details change.

### 23.3 Business setup and progressive onboarding
- Guided setup steps: create account → verify email → create business workspace → select business type/industry → add country/currency/timezone/financial year → add first location/branch → choose data sources → upload first records → review data readiness.
- Allow save-and-resume, skip optional steps, change details later, invite team later and create another business later.
- Ask contextual questions only when a feature requires them. For example, employee analytics should ask for staff/shift data only when enabled; GST fields should be optional unless tax-specific functionality is requested.
- Provide industry-specific defaults and terminology while keeping a consistent underlying data model.
- Show setup completion, missing required information, data readiness and next recommended step without blocking access to unrelated functions.

### 23.4 Workspace, branches, teams and permissions
- Tenant/workspace isolation is mandatory: every business-owned record, upload, report, job, cache key, search result and AI context must be scoped to an authorized workspace and, where applicable, branch.
- A user may be a member of multiple workspaces with different roles. Switching workspace must update all data context and permissions safely.
- Support one or multiple branches/locations per workspace; branch-scoped inventory, users, transactions and reporting; explicit inter-branch transfers; consolidated reporting only when authorized.
- Minimum roles: Owner, Admin, Manager, Accountant, Inventory Operator and Viewer, with configurable permissions and approval limits. Enforce permissions on the server/API, not only by hiding UI controls.
- Invitation lifecycle: invite, accept, expire, resend, revoke, role change, member removal and ownership transfer; audit all security-relevant changes.

### 23.5 Settings areas
- Personal profile; business information; workspace/branches; team and permissions; login/security; language/region/preferences; notifications; subscription/billing; integrations; data export/retention/deletion; audit history.
- Provide clear separation between user-level settings and business/workspace-level settings.
- Changes to legal identity, currency, timezone, financial year and branch structure must be audited and must not silently rewrite historical financial records. Currency/timezone changes require effective-date and conversion/display rules.

### 23.6 100,000-user scale and reliability requirements
- Treat 100,000 registered users as a capacity-planning target, not a claim that a single server or current prototype can support this load. Define separate expected active users, concurrent sessions, tenant count, uploads/day, peak requests/sec and data-retention assumptions before sizing infrastructure.
- Design stateless horizontally scalable API/web application instances, managed MySQL with tested indexes/connection pooling/backup/restore, durable queue workers, object storage for source files, CDN/static asset delivery, cache isolation, rate limiting and observability.
- Use tenant-aware database constraints and query scoping; test cross-tenant access denial for every API/resource family. Never rely on a client-supplied workspace ID without membership authorization.
- Use idempotency keys for account creation, invitations, uploads and business-critical mutations; background jobs must be retry-safe and observable.
- Establish load, soak, failover, restore and tenant-isolation test gates at agreed concurrency and workload targets before production scale claims.
- Avoid collecting unnecessary personal or financial data. Define consent, purpose, access, retention, export and deletion policies and incident response before launch.

### 23.7 Prototype boundary
- The new login, profile and business-settings UI is a clickable demonstration only. Browser-local demo values are not an authentication system or authoritative business database.
- No real sign-up, password verification/reset, email delivery, user invitation, server persistence, tenant isolation, access control or production security is implemented by this prototype.
- Architecture, backlog tasks, implementation and security/load tests must be completed before enabling real customers.


## 24. Account, business profile, plans, feature access and prompt governance

See the detailed requirements in `docs/requirements/ACCOUNT_BUSINESS_FEATURE_PROMPT_REQUIREMENTS_v1.md` and additive MySQL design in `docs/architecture/G2_ACCOUNT_BUSINESS_FEATURE_PROMPT_EXTENSION_v4.sql`.

### 24.1 Account and authentication
- User account supports verified email and phone, secure password hashing, encrypted contact values with keyed lookup hashes, session/device lifecycle, logout/revocation and append-only authentication history.
- Passwords are one-way hashed (Argon2id preferred); never reversibly encrypted. OTPs are hashed, purpose-bound, expiring, single-use and rate-limited.
- Keep authentication events separate from general user activity events.

### 24.2 Business profile and addresses
- Every business has a structured profile with at least 30 fields covering legal/trading identity, business type, industry, registration/tax identifiers, geography, currency, timezone, financial year, employee/revenue bands, customer segment, channels, hours, inventory/accounting model and language.
- Business addresses are separate repeatable records for registered, office, store, warehouse, billing and shipping addresses.
- Business contacts/social links are repeatable records supporting phone, WhatsApp, email, website, YouTube, Facebook, Instagram, LinkedIn and other channels. Public visibility is explicit.

### 24.3 Plans and feature-level entitlements
- Maintain canonical feature catalogue, plan catalogue and plan-to-feature mapping with enabled state and quota.
- Support a workspace default plan and optional business-specific plan assignment; a business-specific plan overrides the workspace default for that business. Feature access is evaluated for each user + business.
- Evaluate feature access for each user + workspace + business + feature using subscription/plan, entitlement, business override, membership role, RBAC and data readiness.
- UI menu/route mapping is for presentation only; API authorization must independently enforce access. A hidden menu is not a security control.

### 24.4 Activity, communications and prompt registry
- Record login/logout/security events, meaningful user activity, redacted application errors, queued email delivery and in-app notifications.
- Support email OTP challenge lifecycle and delivery retry/idempotency.
- Store versioned platform prompts and private user/workspace-created prompts. Map approved prompt versions to feature/task keys. Prompt selection cannot bypass safety, access controls, deterministic validation or owner approval.
- Record prompt version and safe execution telemetry; do not store raw secrets, OTPs, customer documents or unnecessary PII in logs.


## 25. Provider-neutral AI and payment integration requirements
The owner-approved provider abstraction requirements are defined in `docs/architecture/PROVIDER_ABSTRACTION_CONTRACT_v1.md` and are part of the product requirements. All F1–F10 modules must use the shared AI Gateway interface rather than vendor SDKs/endpoints. Subscription and checkout workflows must use the shared Payment Gateway interface rather than gateway-specific code. Provider/model/gateway registries and routing/activation settings are centrally managed from database-backed configuration with privileged administration and audit. Secrets must be encrypted or referenced through a secret manager and remain write-only; never expose them to web/mobile clients or logs. AI routing/fallback must respect capability, privacy, data-residency and vendor-approval policies. Internal plans, subscriptions, payment attempts, transaction history and entitlements remain provider-independent so a gateway can be changed without rewriting subscription logic. This is a requirements addition, not proof of implementation; see the contract for interfaces, lifecycle, safety, testing and release gates.
