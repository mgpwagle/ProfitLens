# ProfitLens — Business Requirements Document (BRD)
**Version:** 1.0  
**Status:** Draft for review  
**Product:** ProfitLens  
**Repository:** mgpwagle/ProfitLens

## 1. Executive summary
ProfitLens is an AI-assisted business intelligence platform for independent small businesses. It converts the invoices, bills, spreadsheets and daily sales reports that owners already have into reliable sales, purchasing, inventory and profitability insights. It is not intended to replace an accounting package, POS or ERP system.

The core workflow is: **Upload → Extract → Validate → Review exceptions → Post records → Analyse → Recommend actions.**

## 2. Vision and product principles
Help an owner understand what is selling, what is profitable, where money or margin may be leaking, what stock is moving slowly, and what to buy next.

Principles:
- Minimal manual data entry; no mandatory integration with an existing POS/accounting system.
- Mobile-first capture with a responsive web dashboard.
- Explainable, evidence-backed insights rather than unsupported AI claims.
- Deterministic financial and inventory calculations; AI assists extraction and explanation but is not the system of record.
- Make uncertainty and data gaps visible.
- Build a modular monolith first; avoid premature microservices.

## 3. Target customers
Initial focus:
- Independent retailers and provision/grocery stores.
- Hardware and electrical shops.
- Mobile/electronics retailers.
- Wholesalers and distributors.

Later expansion may include restaurants, manufacturers and service businesses.

## 4. Business problems
Owners often have purchase invoices, sales bills, daily closing reports and spreadsheets spread across paper, phones and computers. They struggle to:
- Calculate item-level margins reliably.
- Notice supplier price increases.
- Identify slow-moving or excess stock.
- Understand discounting, wastage and expense trends.
- Plan replenishment using actual sales velocity.
- Turn scattered records into clear actions.

## 5. Scope and product modules
### 5.1 Upload centre
Accept camera captures, scans, PDF, XLS/XLSX and CSV files. Support individual uploads and monthly batches. Show processing status, source document, extraction confidence and validation errors.

### 5.2 Document extraction and review
OCR/AI extracts document type, supplier/customer where available, dates, invoice number, item descriptions, quantities, units, rates, discounts, tax and totals. Validate arithmetic and required fields. Low-confidence or ambiguous values enter a review queue with the source document shown alongside extracted fields. Users can correct and confirm before posting.

### 5.3 Product catalogue
Create draft products from invoice lines. Support aliases and matching across supplier descriptions. Ask for confirmation when matching is ambiguous. Unit and pack-size conversions require a confirmed conversion; never assume that two differently described units are equivalent.

### 5.4 Purchase management
Record supplier invoices, item lines, quantities, units, landed/recorded costs, discounts and taxes. Track supplier price history and purchase returns where supported.

### 5.5 Sales management
Record itemised sales bills and sales returns. Aggregate daily sales reports can be recorded for reconciliation, but cannot be used to infer item quantities.

### 5.6 Inventory ledger
Maintain an auditable movement ledger for opening stock, purchases, itemised sales, returns, supplier returns, damage/wastage, stock counts and manual adjustments. Current stock is derived from posted movements. Use weighted-average cost for MVP; consider FIFO in a later release.

### 5.7 Expense intelligence
Capture uploaded expense records or supported spreadsheet rows, classify categories, and show trends, unusual changes and possible duplicates. Clearly distinguish recorded expenses from estimates.

### 5.8 Product profitability
Show sales, known/estimated cost of goods sold, gross profit and margin by product/category and period. Display the data coverage and assumptions behind each calculation.

### 5.9 Supplier intelligence
Compare the same normalized product across suppliers and over time. Account for unit, pack size, tax and discounts before comparing prices. Flag potential price increases for review.

### 5.10 Customer retention
Show repeat and lapsed customer patterns only when stable customer identifiers are present. Do not infer customer identity from names that may be ambiguous.

### 5.11 Smart purchasing
Suggest reorder quantities using sales velocity, available stock, confirmed supplier lead time and configurable safety stock. Explain the inputs and assumptions. Suggestions are advisory and require owner approval.

### 5.12 Business decision assistant
Provide ranked, explainable recommendations such as reviewing a supplier price increase, checking slow stock or replenishing a fast-moving item. Each recommendation must link to supporting records and disclose confidence/data gaps.

### 5.13 Future modules
Employee/shift performance requires explicit staff and shift data. Complaint insights require imported complaint/feedback records. These are not MVP dependencies.

## 6. Critical data and calculation rules
- An itemised purchase invoice may increase inventory after validation and posting.
- An itemised sales bill may reduce inventory after validation and posting.
- A daily Z report or summary containing only aggregate sales totals cannot identify item quantities sold and must not create item-level stock deductions.
- If itemised bills and a Z report are both uploaded, itemised bills post sales and inventory movements; the Z report is used for reconciliation only. Do not double count.
- AI/OCR extracts and classifies; deterministic backend services validate totals, units, duplicates, stock movements, costs and margins.
- Bills and invoices do not prove that money was paid. Do not automatically treat invoice totals as cash inflows/outflows.
- Gross profit requires reliable cost-of-goods-sold data. Net profit requires operating expenses and relevant adjustments.
- Customer retention requires stable customer IDs. Supplier comparisons require normalized units and pack sizes.
- Every value should be labelled as recorded, calculated or estimated as appropriate.

## 7. Core workflows
### First-time setup
1. Create business account and workspace.
2. Select business type, currency, timezone and reporting preferences.
3. Upload available purchase invoices, sales bills and spreadsheets.
4. Review extracted supplier/product matches and opening-stock assumptions.
5. Confirm and post validated records.
6. View dashboard with data coverage indicators.

### Daily workflow
1. Capture or upload purchase/sales documents and daily reports.
2. Review extraction exceptions.
3. Post approved records.
4. Reconcile aggregate reports where available.
5. Review alerts and recommended actions.

### Periodic workflow
1. Upload monthly statements/expense sheets and stock counts.
2. Resolve duplicates and exceptions.
3. Review product, supplier, expense and inventory trends.
4. Export reports or source data.

## 8. Functional requirements
- Tenant-aware user and business account management.
- Role-based access suitable for owner and staff roles.
- Secure multi-format upload and document status tracking.
- OCR/AI extraction with confidence and source traceability.
- Human review and correction before posting uncertain records.
- Duplicate detection and idempotent posting.
- Product and supplier catalogue with alias mapping.
- Purchase, sales, return, expense and inventory movement records.
- Reconciliation of aggregate reports without double counting.
- Dashboards, filters, date ranges and export.
- Explainable alerts and recommendations.
- Audit trail for edits, approvals and postings.
- Business data export and deletion workflows.

## 9. Non-functional requirements
- Strong tenant isolation and authorization on every business record.
- Encryption in transit and at rest.
- Secure file storage; database stores file metadata and extracted structured fields.
- Auditability and backup/recovery.
- Responsive, accessible UI and simple onboarding.
- Background processing for OCR and batch imports.
- Cost controls: file/page quotas, compression, batch OCR, selective AI calls and deterministic calculations.
- Observability for failed jobs, extraction quality and processing latency.
- Scalable modular architecture without requiring microservices for MVP.

## 10. Technology baseline
- Android application: Flutter.
- Web dashboard: React.
- Backend: PHP 8.3+ with Laravel.
- Database: MySQL 8.
- API: REST/JSON.
- Authentication: Laravel Sanctum, subject to security review.
- Background work: Laravel queues.
- OCR/AI: provider adapter so vendors can be changed.
- Deployment/development: Docker.
- Architecture: modular monolith.

## 11. Suggested domain entities
Business, User, Membership/Role, Upload, Document, Extraction, ReviewTask, Supplier, Customer, Product, ProductAlias, Unit, UnitConversion, Purchase, PurchaseLine, Sale, SaleLine, Return, Expense, InventoryMovement, StockCount, Reconciliation, Recommendation, AuditEvent.

## 12. MVP acceptance criteria
- Owner can upload a supported invoice image/PDF and a spreadsheet.
- System extracts candidate fields and preserves source-document traceability.
- User can review and correct uncertain fields before posting.
- Validated purchase lines update the inventory ledger.
- Itemised sales lines update the inventory ledger.
- Aggregate-only Z reports reconcile totals but never create item-level deductions.
- Duplicate uploads/posting attempts do not double count.
- Dashboard distinguishes known, estimated and unavailable metrics.
- Product profitability is shown only where cost data is adequate.
- Supplier price comparisons normalize units/pack sizes.
- User can export business records and view an audit history.
- Data from one business is inaccessible to another business.

## 13. Delivery roadmap
- **P0 — Product definition:** approve BRD, scope, assumptions and data rules.
- **P1 — UX prototype:** clickable flows, responsive layouts and sample data; user review and approval before production implementation.
- **P2 — Architecture and schema:** domain model, API contract, security and migration design.
- **P3 — Foundation:** authentication, tenant isolation, business setup, upload storage and audit.
- **P4 — Document workflow:** extraction adapter, validation, review queue and duplicate handling.
- **P5 — Core records:** product/supplier catalogue, purchases, sales, expenses and inventory ledger.
- **P6 — Insights:** dashboards, profitability, supplier intelligence and reconciliation.
- **P7 — Recommendations:** reorder suggestions and business assistant.
- **P8 — Hardening:** security, backups, performance, usability and operational testing.
- **P9 — Pilot:** limited customer onboarding, feedback and measured iteration.

## 14. Risks and mitigations
- Poor photo/OCR quality: confidence thresholds, source preview and human review.
- Inconsistent product descriptions: alias mapping and user confirmation.
- Incorrect stock from aggregate reports: strict Z-report guardrail.
- Misleading profit claims: show cost coverage and assumptions; separate gross from net profit.
- Duplicate records: document fingerprints, business-scoped matching and idempotent posting.
- AI errors: AI never directly posts unvalidated financial/inventory movements.
- High operating costs: quotas, compression, batch processing and provider abstraction.
- Sensitive business data: tenant isolation, encryption, least privilege and audit trails.

## 15. Open decisions for product review
- Initial pilot business type and typical document formats.
- Whether opening stock is entered manually, imported, or established through a stock count.
- Tax-inclusive versus tax-exclusive cost presentation.
- Required languages and regional invoice formats.
- Initial staff roles and approval permissions.
- Hosting region, retention policy and subscription/usage limits.

## 16. Success measures
- Time from upload to validated posting.
- Extraction accuracy and percentage of fields requiring correction.
- Duplicate prevention rate.
- Percentage of products with reliable cost and stock coverage.
- Owner engagement with insights and recommendations.
- Reorder suggestion usefulness as confirmed by owners.
- Pilot retention and willingness to pay.

## 17. Design-first approval gate
**Do not rush into production coding.** Complete and review a clickable UI prototype using clearly labelled sample data. Obtain product-owner approval of the key workflows, terminology and screens before production implementation begins.
