# ProfitLens — Project Plan
**Version:** 1.0  
**Status:** Proposed execution plan  
**Repository:** mgpwagle/ProfitLens  
**Companion:** BRD_v1.0.md

## 1. Project objective
Build ProfitLens as an affordable, AI-assisted business intelligence product for small businesses. Owners upload records they already have—photos/scans, PDFs and spreadsheets—and receive reliable visibility into sales, inventory, product profitability, supplier prices, expenses and practical next actions.

**Design-first rule:** complete and review a clickable prototype before production implementation. No production coding begins until the prototype is explicitly approved.

## 2. Intended MVP outcome
A pilot business owner can:
1. Create a business workspace and configure basic settings.
2. Upload purchase invoices, itemised sales bills, daily summaries and spreadsheets.
3. Review extracted information with links to original documents.
4. Correct uncertain information before posting.
5. View products, suppliers, purchases, sales and stock movements.
6. Understand product margins where cost data is adequate.
7. Identify supplier price changes and slow-moving stock where data supports it.
8. Receive explainable, evidence-backed recommendations.
9. Export business data and inspect an audit trail.

## 3. Scope

### MVP
- Business onboarding, authentication and tenant isolation.
- Upload centre for images, PDFs, XLS/XLSX and CSV.
- Document extraction, validation and human review.
- Product and supplier catalogue with alias matching.
- Purchase and itemised sales records.
- Inventory movement ledger and weighted-average cost.
- Expense records and basic categorisation.
- Dashboard, product profitability and supplier price intelligence.
- Aggregate sales reconciliation without invented item quantities.
- Basic reorder suggestions and explainable recommendations.
- Audit history and data export.

### Later releases
Customer retention (when stable customer IDs exist), employee/shift analytics, complaint insights, advanced forecasting, multi-branch support, FIFO costing and external integrations.

### MVP non-goals
- Replacing POS, ERP or accounting software.
- Requiring integration with existing customer software.
- Making manual entry of every item the default workflow.
- Treating aggregate Z reports as itemised sales.
- Automatically placing orders or making payments.
- Claiming net profit when expenses and adjustments are incomplete.

## 4. Delivery principles
- Design and validate before production coding.
- Deliver in small milestones with acceptance gates.
- Deterministic backend calculations; AI assists extraction and explanation only.
- Uncertain data must be reviewed before posting.
- Preserve source-document traceability and audit history.
- Never invent missing quantities, costs, payments or customer identities.
- Enforce tenant isolation, least privilege, encryption and secure file handling.
- Control storage, OCR, AI and hosting costs.
- Use separate development, staging and production environments.
- Start with a modular Laravel monolith, not premature microservices.

## 5. Phases and acceptance gates

### Phase 0 — Product baseline and repository setup
**Tasks**
- Review and approve BRD v1.0 and this plan.
- Confirm first pilot business type and representative document formats.
- Confirm terminology, currency, timezone and reporting assumptions.
- Establish documentation, prototype, application and test folders.
- Start a product decision log.

**Deliverables:** approved BRD and plan, repository README, decision log.

**Exit gate:** MVP scope, non-goals and inventory/reconciliation rules are agreed.

### Phase 1 — UX research and clickable prototype
**Purpose:** prove the product is simple for a non-technical shop owner before production coding.

**Screens and flows**
1. Welcome, sign-up and business setup.
2. Main dashboard and business summary.
3. Upload centre and processing progress.
4. Document preview and extraction review.
5. Duplicate warning and reconciliation.
6. Purchase list and purchase detail.
7. Sales list and sales detail.
8. Product catalogue and product detail.
9. Inventory overview, stock movements and stock count.
10. Profitability and margin analysis.
11. Supplier comparison and price history.
12. Expense overview.
13. Smart purchasing and reorder suggestions.
14. Business assistant and recommendation detail.
15. Notifications, roles and settings.
16. Export and audit history.

**Prototype requirements**
- Clickable navigation and realistic end-to-end sample workflows.
- Responsive web dashboard and mobile-friendly upload/review experience.
- Clearly labelled demo data.
- Empty, loading, success, error, low-confidence and duplicate states.
- Demonstrate correction of extracted invoice data before posting.
- Demonstrate that aggregate-only Z reports reconcile totals but do not deduct item-level stock.
- Use plain language and avoid unnecessary accounting jargon.

**Deliverables:** screen map, user flows, clickable browser prototype, UI reference and review/change log.

**Exit gate:** founder has tested the key flows, P0 usability blockers are fixed, and explicit approval is recorded.

**STOP GATE: No production application coding before Phase 1 approval.**

### Phase 2 — Technical design and data architecture
**Tasks**
- Define modular Laravel application boundaries.
- Design MySQL schema, relationships, indexes and tenant ownership.
- Define REST API conventions, validation and error responses.
- Define file storage, metadata lifecycle and retention.
- Define OCR/AI provider adapter, queue and retry strategy.
- Specify inventory ledger, weighted-average costing and transactional posting.
- Specify duplicate detection and idempotency.
- Define authentication, roles, authorization and audit events.
- Define backup, restore, export and deletion.
- Create threat model and security checklist.

**Deliverables:** architecture decisions, ER diagram, data dictionary, API specification, security model, deployment plan and test strategy.

**Exit gate:** inventory/financial posting rules are unambiguous; schema, tenant security and API design are reviewed and approved.

### Phase 3 — Engineering foundation
**Tasks**
- Set up Laravel backend, React web app and Flutter mobile foundation.
- Set up MySQL 8, migrations, seed data and Docker environment.
- Implement authentication, business workspaces and membership/roles.
- Enforce tenant scoping in services and data access.
- Add secure file storage abstraction.
- Add queue workers, job status, retries and failure handling.
- Add structured logs, health checks and audit foundation.
- Add automated formatting, static checks and CI tests.

**Deliverables:** reproducible development environment, authenticated app shells, tenant isolation, CI pipeline and baseline tests.

**Exit gate:** users can access only their own business data; clean migrations and automated checks pass.

### Phase 4 — Upload, extraction and review
**Tasks**
- Implement image, PDF, XLS/XLSX and CSV upload.
- Validate file type/size and safely store originals.
- Add document metadata and processing status.
- Implement OCR/AI provider adapter.
- Extract document type, dates, invoice number, parties, line items, quantities, units, rates, discounts, taxes and totals when present.
- Run deterministic arithmetic checks and confidence scoring.
- Build review queue with source-document preview and correction.
- Detect likely duplicates and make posting idempotent.

**Deliverables:** upload centre, extraction results, review queue, duplicate safeguards and extraction test set.

**Exit gate:** low-confidence fields require review; corrections are audited; retries and repeated uploads cannot double-post.

### Phase 5 — Core records and inventory
**Tasks**
- Implement product catalogue, aliases and confirmed unit conversions.
- Implement supplier catalogue and matching.
- Implement purchase and itemised sales records.
- Implement returns, expenses and stock counts.
- Implement auditable inventory movement ledger.
- Implement weighted-average cost.
- Implement opening stock and adjustment approvals.
- Implement aggregate Z-report reconciliation only.
- Implement exports and record audit history.

**Deliverables:** purchase/sales management, product/supplier management, inventory ledger, expense records and reconciliation.

**Exit gate**
- Approved purchases create correct stock movements.
- Approved itemised sales create correct stock deductions.
- Aggregate-only reports never create item-level movements.
- Returns, damage and adjustments are distinct movement types.
- Stock balances can be reconstructed from the ledger.
- Weighted-average costing passes agreed examples and edge cases.

### Phase 6 — Dashboard and intelligence
**Tasks**
- Build dashboard with sales, stock and data coverage.
- Build product/category sales and profitability.
- Distinguish known versus estimated costs and margins.
- Compare supplier prices using normalized units and pack sizes.
- Identify slow-moving stock where history supports it.
- Show expense trends and potential anomalies.
- Add date filters, drill-downs and exports.
- Link insights to supporting source records.

**Deliverables:** dashboard, profitability, supplier intelligence, expense and stock insight screens.

**Exit gate:** metrics reconcile to posted records; incomplete cost data is disclosed; supplier comparisons are normalized; every insight is traceable; no unsupported net-profit claims.

### Phase 7 — Recommendations and business assistant
**Tasks**
- Generate reorder suggestions using sales velocity, available stock, lead time and safety stock.
- Add configurable thresholds and exclusions.
- Rank recommendations and attach evidence.
- Explain assumptions and data gaps in plain language.
- Capture owner feedback.
- Ensure recommendations never execute purchases or payments.

**Deliverables:** smart purchasing screen, recommendation cards/detail and business assistant.

**Exit gate:** each recommendation explains its basis; uncertain data suppresses or qualifies suggestions; owner approval is required for action.

### Phase 8 — Quality, security and operational readiness
**Tasks**
- Run unit, integration, API, UI and end-to-end tests.
- Test tenant isolation and authorization.
- Test file upload security and limits.
- Test concurrency, duplicate handling and transaction integrity.
- Test backup, restore, export and deletion.
- Performance-test realistic document batches and catalogue sizes.
- Review accessibility and usability.
- Evaluate OCR quality using representative, permissioned documents.
- Measure storage, OCR, AI and hosting costs.
- Prepare monitoring, support and operational runbooks.

**Deliverables:** test report, defect register, security review, performance/cost report, restore evidence and pilot checklist.

**Exit gate:** no unresolved critical/high-severity defects; tenant isolation and data integrity pass; restore is demonstrated; pilot costs are understood.

### Phase 9 — Controlled pilot and release
**Tasks**
- Select a small pilot cohort and obtain consent for document processing.
- Onboard businesses and confirm opening-stock method.
- Provide support and collect structured feedback.
- Track corrections, processing time and usefulness of insights.
- Investigate misleading recommendations immediately.
- Prioritize fixes and validate before expanding.
- Finalize pricing and support policy using measured costs.

**Deliverables:** onboarding guide, pilot report, prioritized backlog and MVP release decision.

**Exit gate:** pilot owners complete core workflows with limited assistance; reliability and data quality meet agreed thresholds; no critical security/data-integrity issue remains; release is approved.

## 6. Milestone tracker

| ID | Milestone | Status | Approval |
|---|---|---|---|
| M0 | BRD and project plan baseline | In review | Required |
| M1 | Clickable prototype complete | Not started | Required |
| M2 | Prototype approved | Not started | Required |
| M3 | Architecture and schema approved | Not started | Required |
| M4 | Engineering foundation ready | Not started | Required |
| M5 | Upload/extraction/review ready | Not started | Required |
| M6 | Core records and inventory ready | Not started | Required |
| M7 | Dashboard and intelligence ready | Not started | Required |
| M8 | Recommendations ready | Not started | Required |
| M9 | Quality/security gate passed | Not started | Required |
| M10 | Pilot and release decision | Not started | Required |

Use only evidence-backed status values: Not started, In progress, Blocked, In review, Approved or Complete. Do not mark a milestone complete merely because code has been written.

## 7. Priority framework
- **P0 Critical:** tenant isolation, secure access, data integrity, upload/posting and inventory correctness.
- **P1 MVP essential:** review queue, product/supplier matching, dashboard, profitability coverage, reconciliation and exports.
- **P2 Follow-up:** richer recommendations, customer retention, advanced expense intelligence and multi-branch support.
- **P3 Later:** employee analytics, complaint intelligence, advanced forecasting and integrations.

Security and data integrity are release blockers, not optional backlog items.

## 8. Testing strategy

**Calculation/data tests**
- Invoice totals, discounts, tax and rounding.
- Unit conversions and pack sizes.
- Weighted-average cost.
- Returns, supplier returns, wastage and adjustments.
- Stock reconstruction from movement ledger.
- Aggregate reconciliation and prevention of double counting.
- Duplicate and idempotent posting.
- Missing or partial cost/expense coverage.

**Workflow tests**
- Image/PDF/XLS/XLSX/CSV upload.
- Low-confidence extraction and correction.
- Duplicate warning and resolution.
- Failed extraction retry.
- Purchase approval and stock update.
- Itemised sale approval and stock deduction.
- Z-report reconciliation only.
- Export and audit history.

**Security/reliability tests**
- Cross-tenant access denial.
- Role/permission enforcement.
- Unsafe/oversized file rejection.
- Queue retry and recovery.
- Transaction rollback and concurrent posting.
- Backup and restore.

## 9. Key risks and mitigations

| Risk | Impact | Mitigation |
|---|---|---|
| Poor photo/OCR quality | Incorrect records | Confidence thresholds, review queue, source preview |
| Inconsistent supplier item names | Duplicate products / bad comparisons | Alias matching and owner confirmation |
| Aggregate sales treated as itemised | Incorrect stock | Z-report reconciliation-only rule |
| Incomplete cost information | Misleading margins | Coverage indicators and qualified metrics |
| Duplicate uploads | Inflated records | Fingerprints, duplicate checks and idempotency |
| AI extraction errors | Bad decisions | Deterministic validation and human approval |
| High OCR/AI costs | Weak unit economics | Quotas, batching, compression and provider abstraction |
| Cross-business data exposure | Severe security failure | Tenant isolation tests, least privilege and audit |
| Scope expansion | Delay | MVP boundaries and change log |

## 10. Decisions to resolve
Track owner, date, options, decision and impact for each:
1. First pilot business type and representative invoice formats.
2. Opening stock method: manual entry, import or stock count.
3. Tax-inclusive/exclusive display and costing conventions.
4. Supported languages and regional document layouts.
5. Owner/staff roles and approval permissions.
6. Hosting region, data retention and deletion policy.
7. Initial upload/page limits and pricing model.
8. Pilot success thresholds for extraction quality and usefulness.

## 11. Governance and change control
- BRD defines product requirements; this plan defines delivery sequence.
- Maintain a decision log in docs/DECISIONS.md.
- Each milestone requires deliverables, tests and approval evidence.
- Changes affecting inventory, costing, reconciliation, privacy or security require explicit review.
- Never commit production credentials or customer documents to Git.
- Use pull requests and review before merging to main.
- Keep development, staging and production configuration separate.

## 12. Immediate next actions
1. Review this plan and BRD together.
2. Confirm the first pilot business type and sample document set.
3. Create the screen map and end-to-end user flows.
4. Build the clickable browser prototype using clearly labelled sample data.
5. Walk through the prototype and record feedback.
6. Fix usability blockers and obtain explicit prototype approval.
7. Only then begin Phase 2 technical design.

## 13. Definition of success
A small-business owner can upload existing records, correct only exceptions, and confidently use the resulting information to make better purchasing, inventory and margin decisions—without learning complex accounting software or manually recreating their entire business history.
