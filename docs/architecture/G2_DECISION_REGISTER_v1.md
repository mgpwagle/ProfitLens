# G2 Architecture Decision Register

Status: Proposed defaults for architecture completion; final owner sign-off and specialist review remain required.
Date: 7 December 2026

| ID | Decision area | Proposed baseline | Why / constraint | Status |
|---|---|---|---|---|
| D-001 | Application architecture | Laravel modular monolith | Small team, atomic posting and low operational overhead | PROPOSED |
| D-002 | Client stack | React web, Flutter Android | Owner-selected stack | CONFIRMED STACK |
| D-003 | Data store | MySQL 8 / InnoDB | Owner-selected baseline; transactional ledger | CONFIRMED STACK |
| D-004 | Tenant model | Person → many workspaces → one or more businesses per workspace → branches; membership/roles | Supports owners, partners, staff and multiple business units | ACCEPTED DIRECTION; validate during pilot |
| D-005 | Branch inventory | Inventory is branch-scoped; consolidated reporting is explicit | Prevents ambiguous shared stock | PROPOSED |
| D-006 | Authentication | Laravel Sanctum hybrid session + mobile token; protected cookie/session for web, secure token storage for Flutter | One API supports SPA and mobile; detailed CSRF/session/token design required | PROPOSED |
| D-007 | Queue | Durable queue with isolated workload classes; Redis/SQS/vendor selection deferred | Avoid long work in HTTP requests and isolate OCR cost | PROVIDER OPEN |
| D-008 | File storage | Private object storage, quarantine and immutable originals | Secure source traceability and scalable uploads | PROVIDER OPEN |
| D-009 | Costing | Moving weighted-average cost for MVP; sale-line cost snapshot | Reproducible gross profit without premature FIFO complexity | OWNER APPROVAL REQUIRED |
| D-010 | Purchase stock | Invoice and goods receipt separate; stock increases only on confirmed receipt | Invoice does not prove physical receipt | ACCEPTED PRODUCT RULE |
| D-011 | Sales stock | Itemised posted/fulfilled sale reduces stock; aggregate Z report reconciliation only | Prevents inferred SKU movements and double count | ACCEPTED PRODUCT RULE |
| D-012 | Money | Integer minor units + currency code; currency exponent versioned | Avoid floating point and currency ambiguity | PROPOSED |
| D-013 | Quantity | Fixed precision DECIMAL + unit IDs; provisional DECIMAL(20,6) | Supports fractional units and deterministic conversions | PILOT VALIDATION REQUIRED |
| D-014 | Time | UTC storage; IANA business timezone for grouping | Consistent cross-device timestamps | PROPOSED |
| D-015 | Multi-currency | Single base currency per business in MVP; foreign-currency transaction support deferred unless pilot requires it | Avoid FX accounting complexity before need | OWNER CONFIRMATION |
| D-016 | Tax/landed cost | Preserve line tax/discount/freight inputs; no landed-cost claim until allocation policy approved | Prevent false margin precision | OWNER/ACCOUNTING REVIEW |
| D-017 | Opening stock | Explicit dated opening movement, source/method and completeness status | Avoid silently assuming inventory baseline | OWNER WORKFLOW DECISION |
| D-018 | Duplicate documents | Exact SHA-256 duplicate detection; semantic candidate warning | Filename/size is insufficient | PROPOSED |
| D-019 | AI authority | AI/OCR extracts and explains only; deterministic validation + human approval before posting | Financial/inventory system of record remains deterministic | ACCEPTED PRODUCT RULE |
| D-020 | Billing | Server-side entitlements; live billing disabled until plan/pricing/provider decisions | Protect core records and avoid unapproved commercial behavior | DEFERRED |
| D-021 | Hosting/region | Select after data residency, cost, provider and legal review | No vendor/region inferred | OPEN |
| D-022 | Retention/privacy | Data inventory and configurable policy; legal hold/deletion workflow | Requires jurisdiction and business use review | OPEN |
| D-023 | Scale | 100k registered accounts is target; workload envelope is provisional | Capacity must be measured | OPEN |
| D-024 | SLO/RPO/RTO | Initial proposals in capacity document | Cost and operational commitment required | OWNER APPROVAL REQUIRED |
| D-025 | Languages | English-first pilot, locale-aware formatting; add languages after pilot | Limits OCR and support complexity | OWNER CONFIRMATION |

## Approval boundary

This register is a set of architecture proposals, not legal, tax, security or hosting advice. The accepted tenant direction is the only newly accepted structural direction from the owner’s “Good, complete pending G2” instruction; provider, commercial, accounting, privacy and service-level decisions remain open. G3 coding must not begin until the full G2 pack receives explicit owner approval and required human specialist reviews are completed.


## G2 remediation — decision register additions
The following remain OWNER / SPECIALIST DECISIONS, not silently selected defaults: no-negative-stock policy; no backdated posting in MVP; fulfilment as stock decrement event; branch transfer carrying WAC/in-transit; opening stock evidence and cost basis; WAC/tax/landed-cost/discount/supplier-return/rounding rules; workspace/business/legal-entity cardinality; workspace subscription scope; RBAC thresholds/dual control; privacy legal basis/retention/region/vendor terms; workload/SLO/RPO/RTO/budget; supported currency and languages. Supporting proposals are in G2_REMEDIATION_EXECUTION_PACK_v3.md.
