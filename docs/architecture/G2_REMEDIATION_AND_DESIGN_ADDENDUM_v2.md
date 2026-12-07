# ProfitLens G2 — Remediation Addendum v2

Date: 7 December 2026  
Status: DESIGN REMEDIATION DRAFT; owner and specialist approval required.  
Scope: closes the specification gaps recorded as G2R-001 through G2R-016. This document supersedes conflicting G2 v1 wording where more specific. It is not implementation, legal advice, accounting advice or external sign-off.

## Gate and interpretation
All 16 findings now have explicit design dispositions below. Defaults marked OWNER APPROVAL or SPECIALIST APPROVAL are proposals, not decisions made on the owner's behalf. G2 remains IN PROGRESS. No G3 production implementation until owner decisions, independent accountant/security/architecture reviews, contract validation and evidence gates are complete.

## G2R-001 — Operational BI boundary and financial policy

**Product boundary:** ProfitLens MVP is operational business intelligence and inventory decision support. It is not statutory accounting software, a double-entry general ledger, tax-return engine, audited bookkeeping package or replacement for an accountant. It may show recorded sales/purchases, inventory, operational COGS and gross-margin estimates. It must not claim trial balance, statutory profit, tax liability, audited accounts or accounting-grade books.

Every metric is labelled RECORDED, CALCULATED, ESTIMATED or UNAVAILABLE. Net profit is not shown as an authoritative value unless all required expenses and adjustments are present; prefer “operating estimate” with coverage and assumptions. Missing input is NULL with a reason, never fabricated zero.

**Proposed MVP costing:** perpetual moving weighted-average cost (WAC), per business + branch + product + base currency. OWNER AND ACCOUNTANT APPROVAL REQUIRED. For existing quantity Q at average cost A and accepted receipt q at eligible unit cost c, new WAC = (Q×A + q×c)/(Q+q). Sale COGS = fulfilled quantity × WAC immediately before the fulfilment; snapshot unit cost, quantity, COGS, currency, valuation version and source movement on each fulfilled sale line. Historical COGS never recalculates when later purchases arrive. A reversal restores the exact original quantity and COGS basis, not today's WAC.

Example: opening 10 units at ₹100; receipt 10 at ₹120 gives WAC ₹110. Fulfil 5: COGS ₹550, remaining 15 units valued ₹1,650. Customer return of one resalable unit linked to that sale reverses ₹110 COGS and adds one unit. Damaged return goes to non-sellable disposition, not sellable stock. Return without a source sale is quarantined for manual costing/approval.

**Tax/discount/landed cost:** preserve original line and document amounts, tax codes/rates, inclusive/exclusive flag, discounts, freight, duties and rounding separately. Do not infer tax recoverability. Apply discount/tax ordering only where source or approved policy specifies. Recoverable tax excluded from inventory cost; nonrecoverable tax included only under approved policy. Freight/duties allocated only under approved documented method. Until then report “invoice-line cost”, not landed cost. Store money as integer minor units + ISO currency; decimal intermediate calculations use fixed precision and deterministic versioned rounding. Reconcile document totals within configured tolerance or block posting. India GST treatment/statutory reporting is out of MVP pending qualified specialist approval.

Purchase invoice ≠ goods receipt ≠ supplier payment. Sales invoice/order ≠ fulfilment ≠ customer receipt. Credit notes and returns link to original records. Z reports reconcile aggregate totals only.

## G2R-002 — Relational model and physical dictionary

**Conventions:** MySQL 8/InnoDB, utf8mb4, application UUIDv7 IDs stored BINARY(16) subject to benchmark, UTC DATETIME(6), quantity DECIMAL(20,6) provisional, unit factor DECIMAL(24,12), money BIGINT minor units + ISO-4217 currency. No FLOAT/DOUBLE for money or quantities. Strict SQL mode, explicit nullability, FK/CHECK constraints. Every tenant-owned row carries workspace_id. Composite FKs include workspace_id; business/branch relations also include business_id/branch_id. Opaque IDs are never authorization.

### Identity and tenancy
| Table | Essential columns / constraints |
|---|---|
| users | id PK, normalized_email UNIQUE, display_name, password_hash, email_verified_at, status, locale, timestamps |
| user_credentials | id, user_id FK, type, secret_hash, created_at, revoked_at; no raw secrets |
| user_sessions | id, user_id, session_hash UNIQUE, device_label, last_seen_at, expires_at, revoked_at |
| workspaces | id, owner_user_id FK, name, status, locale |
| workspace_memberships | id, workspace_id, user_id, status, invited_by, joined_at, UNIQUE(workspace_id,user_id) |
| workspace_roles | id, workspace_id, role_key, display_name, UNIQUE(workspace_id,role_key) |
| membership_role_assignments | workspace_id, membership_id, role_key, branch_scope_mode, created_at |
| businesses | id, workspace_id, business_code, legal/trading names, type, country, base_currency, timezone, FY start, status; UNIQUE(workspace_id,business_code) |
| branches | id, workspace_id, business_id, branch_code, name, status; UNIQUE(workspace_id,business_id,branch_code) |
| invitations | id, workspace_id, normalized_email, role_key, branch_scope, token_hash UNIQUE, invited_by, expires_at, accepted_at, revoked_at |
| verification_tokens / password_reset_tokens | id, user_id, token_hash UNIQUE, purpose, expires_at, consumed_at |

### Document intake and extraction
| Table | Essential columns / constraints |
|---|---|
| stored_blobs | id, workspace_id, sha256, byte_size, detected_mime, object_key, scan_status; UNIQUE(workspace_id,sha256,byte_size) |
| documents | id, workspace_id, business_id, branch_id nullable, document_type, external_ref, document_date, status, created_by |
| document_blob_links | id, workspace_id, document_id, blob_id, purpose, sequence_no; explicit many-to-many link |
| document_versions | id, workspace_id, document_id, version_no, schema/provider/model/prompt versions, source_hash; UNIQUE(document_id,version_no) |
| extraction_fields | id, workspace_id, document_version_id, field_key, occurrence_index, proposed_value_json, confidence, source_page/bbox, validation_state; UNIQUE(version,field,occurrence) |
| review_revisions | id, workspace_id, document_id, document_version_id, revision_no, actor, reason; UNIQUE(document_id,revision_no) |
| review_corrections | id, workspace_id, review_revision_id, field_key, old/new value, confirmed, source locator |
| document_approvals | id, workspace_id, document_id, document_version_id, review_revision_id, approved_by/at, version_hash |
| upload_intents | id, workspace_id, actor, object_key, expected_bytes, reserved_bytes, expires_at, state, idempotency_key |
| document_links | id, workspace_id, source_document_id, target_type/id, link_type, created_by |

**Duplicate resolution:** SHA-256 identifies bytes, not a business occurrence. A stored blob is canonical within one workspace; multiple document occurrences can link to it. Exact match prompts link-existing/new-occurrence/cancel; never silently merge occurrences. Cross-workspace deduplication is prohibited in MVP. Server recomputes hash and MIME. Deleting an occurrence cannot delete a blob still linked elsewhere.

### Catalogue, purchasing, sales and inventory
| Table | Essential columns / constraints |
|---|---|
| units | id, code UNIQUE, dimension, precision |
| products | id, workspace_id, business_id, normalized_sku nullable, name, base_unit_id, status |
| product_aliases | id, workspace_id, business_id, supplier_id nullable, normalized_alias, product_id, alias_type; unique normalized scope |
| unit_conversions | id, workspace_id, business_id, product_id, from/to unit, factor, effective_from, confirmed_by |
| suppliers / customers | id, workspace_id, business_id, code, name, minimized contact fields, status |
| purchase_documents / purchase_lines | header: supplier, source doc, number/date/currency/totals/status; lines: product nullable, description snapshot, qty/unit, price/discount/tax/net |
| goods_receipts / goods_receipt_lines | branch, purchase reference, received_at/status; lines include product, received/accepted/rejected qty, unit and disposition |
| sales_documents / sales_lines | customer optional, source doc, branch, document totals/status; lines include product, ordered/fulfilled qty, unit, price/discount/tax/status |
| fulfilments / fulfilment_lines | sale, branch, confirmed_at/status; lines reference sales line, product, fulfilled qty/unit |
| inventory_movements | id, workspace/business/branch/product, source_type/id/line, movement_type, signed qty, unit, effective_at, unique idempotency_effect_key, reversal_of_id |
| inventory_cost_events | movement, qty/value before, qty delta, eligible cost, qty/value after, WAC after, valuation version |
| sale_cost_snapshots | sales_line, fulfilment_line UNIQUE, qty, unit_cost, COGS, currency, valuation version |
| stock_counts / stock_count_lines | branch, snapshot, status, system qty, counted qty, variance |
| inventory_transfers / inventory_transfer_lines | from/to branch, status; paired out/in movements committed atomically |
| reconciliation_reports | source document, period, aggregate totals, status; Z report has no product-movement relationship |

### Payments, insights, audit and platform
| Table | Essential columns / constraints |
|---|---|
| payments | workspace/business/branch, direction, type, occurred_at, positive amount_minor, currency, method, external_ref, status, reversal ref |
| payment_allocations | payment, target type/id, amount_minor, currency, status, reversal ref, idempotency key |
| credit_notes / refunds | original document/payment reference, direction/reason/amount/status; immutable linked events |
| bank_accounts / bank_statement_lines / bank_matches | masked account reference; imported line unique external key; proposed/confirmed match; match never creates payment |
| expenses / expense_categories | category, source document, date, amount/tax, status; payment separate |
| metric_definitions | metric_key, immutable version, formula, inputs, unit, quality rules, effective date; UNIQUE(key,version) |
| insight_runs / insight_values / insight_evidence | workspace, period, formula version, input snapshot hash, coverage, freshness, metric values, numerator/denominator/null reason and evidence refs |
| recommendation_records | insight run, prompt/model version, evidence IDs, output, validation state, user action |
| subscriptions | workspace, plan, status, period, provider reference |
| idempotency_records | workspace, actor, operation, key, request hash, response, status; UNIQUE(workspace,actor,operation,key) |
| outbox_events | workspace, aggregate, event type/version, payload, sequence, status, lease, attempts, availability |
| audit_events | workspace, actor, action, entity, time, request ID, safe diff; append-only |
| data_subject_requests / retention_policies / provider_processing_records | request/hold workflow; data class retention; provider purpose/region/terms verification |

**FK and deletion rules:** all parent-child FKs are tenant composite; business and branch references must match same tenant/business. Posted documents, movements, cost events, payment allocations, approvals and audit rows use RESTRICT; corrections use linked reversals. Drafts may be cancelled with actor/time/reason. Blob deletion requires no active links, expired retention, no legal hold and derivative cleanup. Cross-tenant existence must not be revealed. Normalize aliases using one tested Unicode NFKC/trim/casefold service. Nullable SKU uniqueness uses generated normalized key, not naïve nullable UNIQUE.

This dictionary is the G2 logical/physical baseline. A visual ERD and executable migration DDL remain acceptance artifacts, not claimed complete.

## G2R-003 — Canonical blob and document occurrence
Canonical immutable bytes are stored in stored_blobs, scoped to workspace. A document is a business occurrence with its own type/date/supplier/branch/review/posting lifecycle. document_blob_links supports many occurrences to one blob. Exact hash match prompts explicit user action; semantic match is warning only. One occurrence's deletion does not remove shared bytes. No cross-workspace deduplication.

## G2R-004 — Purchase receipt and sale fulfilment triggers
Purchase invoice lifecycle affects purchase evidence only. Goods receipt is separate, supports partial/multiple receipts, and only accepted quantity creates positive stock movements. Rejected/damaged quantity is dispositioned separately. Unbilled receipt is allowed but flagged.

**Proposed sales MVP default — OWNER APPROVAL REQUIRED:** fulfilment confirmation is the stock-decrement event, not invoice creation. Sales order/invoice and customer payment are separate. Partial fulfilments supported; each posted fulfilment line decrements stock exactly once and captures COGS. In POS workflow, sale confirmation may atomically emit a distinct fulfilment event. Z report never creates fulfilment or SKU movement. Cancellation before fulfilment has no stock effect; after fulfilment requires linked return/reversal.

## G2R-005 — RBAC and scope matrix
Deny by default; every action is role + resource + workspace/business/branch scoped. Roles: Owner, Admin, Manager, Accountant, Inventory Operator, Viewer, Support Break-glass. Branch scope: ALL_BRANCHES, SELECTED_BRANCHES, BUSINESS_WIDE_READ_ONLY; absent scope = deny.

| Action | Owner | Admin | Manager | Accountant | Inventory Operator | Viewer |
|---|---|---|---|---|---|---|
| Workspace/security/billing settings | manage | manage except ownership | read | read | deny | deny |
| Business/branch settings | manage | manage | scoped update | read | read | read |
| Invite/revoke members and assign roles | manage | manage below owner | deny | deny | deny | deny |
| Upload/read/edit draft documents | all | all | scoped | read/export | scoped create/read/edit drafts | metadata read |
| Approve/post purchase/sales | approve | approve | within limits | financial approval | deny | deny |
| Goods receipt/count/transfer | approve | approve | within limits | read | create/read; approve only if separately granted | read |
| Payments/allocations/refunds | approve | approve | within limits | create/read/approve | deny | summary read |
| Expenses | approve | approve | scoped create | create/read/approve | deny | read |
| Insights/reports | read/export | read/export | scoped | read/export | operational scoped | read |
| Export/deletion requests | manage | request | request | request | request | request |
| Audit log | full | limited | scoped | financial | own operational | deny |

Owner is unique; transfer requires reauthentication, MFA, recipient acceptance and audit. Admin cannot become Owner. Accountant cannot manage security/members. Inventory Operator cannot post payments or alter history. Manager limits are server-side; over-limit action requires Owner/Admin. Support break-glass disabled by default, ticket-bound, time-limited, MFA-protected, customer-authorized, audited and cannot post. Permission checks run on API, exports, jobs, cache, notifications, evidence and signed URL access, not merely UI.

## G2R-006 — Authentication and endpoint threat model
Registration → email verification → login → session → step-up MFA → logout/revoke/recovery. Generic responses prevent account enumeration; tokens are random, hashed, single-use, short-lived and rate-limited. Web uses Sanctum SPA cookie/session: Secure, HttpOnly, SameSite, CSRF on writes, strict CORS, session rotation on login/privilege change, server-side revocation. Flutter uses short-lived bearer access tokens + rotating one-time refresh tokens, reuse detection, device revocation and Android Keystore-backed storage; never localStorage/plain preferences/logs. Separate guards. No tokens in URLs.

MFA required for Owner/Admin and sensitive export, ownership transfer, refunds and break-glass (exact method/recovery policy requires security approval). Argon2id password hashing benchmarked on target hardware; breached-password checks; progressive rate limits by IP/account/device. Reauthenticate for email/password/MFA changes and sensitive actions. Invitations revalidate email, expiry, role ceiling and branch IDs at acceptance.

Every endpoint authenticates, resolves membership, authorizes action/resource/business/branch, performs tenant-scoped lookup, validates state/version, audits sensitive actions and rate-limits. Cross-tenant IDs return concealed 404. Jobs reauthorize at execution. Uploads enter private quarantine; server validates size, magic MIME, SHA-256 and malware; parsers sandboxed with CPU/memory/page/time limits; no public object URLs; expired multipart uploads release quota; signed downloads short-lived and issued only after authorization.

## G2R-007 — Privacy, retention, deletion and AI vendors
Inventory data classes: account identity; business/legal/tax identifiers; supplier/customer contacts; employee data; invoices/bank evidence; OCR/extraction/prompts/model output; security logs; telemetry; support data. For each field document purpose, necessity, source, access roles, recipients, location, retention and deletion behavior. Minimize PII; optional unless feature needs it.

**Proposed schedule — OWNER/LEGAL APPROVAL REQUIRED:** unverified accounts 30 days; expired upload intents/quarantine failures 7 days; rejected temporary uploads 30 days; posted source evidence configurable by jurisdiction (8 years is only a planning placeholder for India, not legal advice); extraction intermediates/prompts 90 days after posting where feasible; security logs 12 months; support attachments 90 days after closure; backups rolling 35 days. Legal hold suspends only scoped deletion, requires reason/authority/reviewer and periodic review.

Deletion/export workflow: verify requester → enumerate data graph → check retention/hold → approve → export or delete/pseudonymize originals, occurrences, versions, fields, prompts/responses, embeddings, snapshots, caches, search indexes, exports, support copies, backups and provider copies where supported → verify → record evidence and notify. Posted evidence retained where legally required with personal identifiers minimized/pseudonymized. Restore reapplies deletion tombstones before service resumes.

No real customer data to OCR/AI provider until DPA, processing region, subprocessors, retention/deletion, training use, human review, encryption, access logs, breach notice, transfer basis and security controls are verified. Minimize/redact payloads, egress allowlist, vault secrets, sanitize responses, store provider/model/schema versions. Provider change triggers re-review.

## G2R-008 — API and command contract
Canonical draft OpenAPI 3.1 is docs/architecture/openapi-v1.yaml. Client-supplied posting_policy is removed. Posting/valuation policy is server-owned, versioned per business and returned read-only in result metadata. Client can request business action, not choose ledger semantics.

Retry-sensitive writes require Idempotency-Key scoped to workspace+actor+operation. Same key/hash returns prior result; same key/different hash returns 409. Durable command states: ACCEPTED, RUNNING, SUCCEEDED, FAILED_RETRYABLE, FAILED_FINAL, CANCELLED. Async command returns 202 + command_id/status_url; poll GET command. Synchronous 200/201 only after commit. Retry is allowed only for retryable state and same logical payload. Command result discloses applied policy ID/version.

Review PATCH requires If-Match/ETag, allowlisted fields and value schema, reason, optional source locator. It appends review revision; extraction proposal remains immutable. Approval pins version hash + review revision. Stale approval/post returns 409 and requires refresh/review. Upload completion verifies actual bytes, checksum, MIME and malware; distinct expired-intent, checksum-mismatch, malware, partial-upload and quota errors.

## G2R-009 — Payments, credits, refunds, FX and bank matching
MVP proposes one base currency per business; cross-currency allocation deferred pending FX source, rate timestamp/direction, rounding, realized gain/loss and reversal policy. Payment direction is RECEIPT or DISBURSEMENT; amount positive. Allocations are separate immutable events; partial and many-to-many supported. Unapplied balance visible; overpayment is not auto-allocated. Transaction locks payment and target outstanding balance; total allocations cannot exceed either. Refund requires settled receipt and cannot exceed refundable balance; chargeback is separate event. Credit notes reference original document/lines. Write-off requires reason and approval. Bank statement line is evidence; matching is proposed then confirmed and never creates a second payment. External bank line key unique. Reversals are linked compensating events.

## G2R-010 — Queue and outbox
Outbox commits with business transaction. Publisher claims row with short lease and rotating lease token, publishes outside transaction, marks delivered only if lease token matches. Crash after publish may duplicate; consumers idempotent by event ID + aggregate sequence. Ordering per aggregate only; no global order. Sequence gap/stale event triggers retry/reconciliation. Bounded exponential backoff+jitter; permanent validation errors do not retry. Exhaustion to visible DLQ with sanitized error and correlation ID. Manual replay requires authorized operator, reason and new replay ID; original event retained and domain validation rerun. Poison event quarantined; no infinite retries. Separate queue classes for OCR, exports, analytics and interactive jobs. Monitor age, retries, DLQ, lease expiry and outbox lag.

## G2R-011 — Flutter offline upload
MVP offline support is capture + queued upload only; no offline approval/posting/ledger writes. Encrypt local files/metadata with Keystore-backed key. States: LOCAL_DRAFT → WAITING_NETWORK → INTENT → UPLOADING → VERIFYING → SERVER_QUARANTINE → PROCESSING → REVIEW_REQUIRED or FAILED_RETRYABLE/FAILED_FINAL. Resume by server intent/chunk offset/checksum; exponential retry; app termination preserves encrypted queue. Logout/account switch purges or securely isolates tenant data only after upload status resolved. Device loss revokes session; remote purge only occurs on reconnect and cannot guarantee offline erasure. Stale approval uses ETag conflict. Duplicate capture offers link/cancel. Cancellation releases quota and cleans partial objects.

## G2R-012 — Insight metric registry
Every metric has immutable key/version, owner, formula, unit/currency, numerator/denominator, eligible population, exclusions, required inputs, source event types, coverage, null/zero semantics, timezone and golden fixtures. Insight run stores input snapshot hash, source watermarks, formula version, coverage numerator/denominator, generated_at and fresh_through. Corrections create new runs, never mutate old. Missing inputs = null + reason, not zero. Gross profit = net sales (tax treatment per approved policy) − immutable fulfilled-line COGS; margin only if net sales > 0. Inventory = signed movements through period end. Supplier variance compares normalized product/unit/pack/tax/discount basis; unmatched packs excluded and coverage shown. Retention requires stable confirmed customer IDs. Staff productivity/complaints require explicit staff/shift/task and complaint logs. Golden tests cover returns, zero revenue, missing opening stock, late correction, timezone and duplicate Z reports.

## G2R-013 — Workload, SLO, DR and deployment
100,000 registered accounts is a target, not proven capacity. Workload model must separately state registered/active/concurrent users, tenants, peak RPS, requests/user, uploads/day, p95 file size, OCR pages, insight jobs, exports and retention. Owner approves pilot/expected/peak envelopes before provider selection.

Provisional SLO proposals requiring owner approval: 99.5% monthly API availability; p95 reads <800ms and write acceptance <1.5s excluding async completion; OCR status visible within 2 minutes under normal provider conditions; RPO ≤15 minutes; RTO ≤4 hours. These are targets, not achieved service levels. Measure via synthetic probes/telemetry and define error budget/incident severity.

Topology: stateless Laravel nodes; MySQL primary/HA; durable workers by queue class; private versioned object storage; Redis only for cache/locks/rate limits, never system of record; secrets manager; centralized logs/metrics/traces. Backups encrypted with binlog/PITR; object version manifest; restore DB and objects to consistent point, reapply deletion tombstones, reconcile blob metadata and ledger integrity, then replay outbox. Quarterly staging restore drill and prelaunch restore evidence. Deploy expand-contract migrations, additive backward-compatible schema first, resumable backfill, versioned events, worker drain/restart, staged canary and safe rollback. Rollback never deletes committed ledger facts.

## G2R-014 — Traceability and test/release evidence
Trace every BRD requirement and finding to module/aggregate, table/constraint, API, permission, event/state, automated test layer, evidence artifact, reviewer and status. Test pyramid: unit/property (decimal, WAC, movement, allocation); DB integration (composite FKs, transactions, locks, idempotency/outbox); OpenAPI contract; security (IDOR, tenant leakage, CSRF, token replay, role escalation, upload parser); E2E (invoice→receipt→stock; sale→fulfilment→COGS; returns; payment; Z reconciliation); client (offline resume/accessibility); operations (load/soak/spike/crash/failover/restore/migrations). Release requires zero open P0, no critical/high security issue, independent accountant/security/architect approval, critical invariants automated, tenant tests pass, migration/restore pass, approved SLO met. No P0 production waiver.

## G2R-015 — Module ownership and dependency rules
| Module | Owns writes | Consumes |
|---|---|---|
| Identity & Access | users, credentials, sessions, memberships, roles, invitations | workspace lifecycle |
| Workspace & Business | workspaces, businesses, branches, settings | identity commands |
| Subscription & Entitlements | plans, subscriptions, usage | workspace/billing events |
| Document Intake | blobs, occurrences, versions, extraction, review, approvals | catalogue suggestions |
| Catalogue | products, aliases, units, conversions, suppliers/customers | intake suggestions |
| Purchasing | purchase docs/lines, receipts | catalogue; emits receipt event |
| Sales | sales docs/lines, fulfilments | catalogue; emits fulfilment event |
| Inventory Ledger | movements, cost events, counts, transfers, snapshots | receipt/fulfilment commands |
| Payments & Cash | payments, allocations, refunds, bank matches | document balances |
| Expenses | expenses/categories | document intake |
| Insights | metric registry/runs/values/evidence | read-only domain events |
| Notifications & Tasks | notifications/tasks | outbox events |
| Audit & Data Rights | audit, export/deletion/hold requests | append-only event contracts |

No module writes another module's tables. Typed commands/events and read models only; enforce dependency boundaries in static tests. Workspace owns membership; business owns profile; branch owns location scope. Closure suspends new activity, exports are offered, retention/hold evaluated. Workspace transfer is explicit, audited and dual-authorized; never move tenant rows by casually changing workspace_id.

## G2R-016 — OCR confidence and matching
Provider scores are not comparable. Preserve raw score; calibrate per field/provider/model against labelled set; persist calibrated probability, band and calibration version. Proposed thresholds pending evaluation: ≥0.98 high (prefill only), 0.80–0.979 medium (review), <0.80/missing/conflict low (abstain). Critical fields (currency, total, tax, qty, unit, supplier, date, branch) always deterministic-checked and reviewed. Product matching ranks normalized description, supplier alias, SKU/barcode, unit and pack; ambiguous top-two score gap <0.10 or missing verified identity requires user choice. OCR never creates pack conversion automatically. Evaluation set stratified by document type, language, scan quality, supplier and field; measure precision/recall, exact match, calibration error, abstention and error cost. Model change triggers regression run. Recommendations cite metric/evidence IDs and pass deterministic output validation.

## Finding disposition and remaining decisions
| Finding | Disposition | Remaining evidence/gate |
|---|---|---|
| G2R-001 | Boundary, WAC, COGS, returns, tax examples specified | Owner + accountant approval |
| G2R-002 | Core table dictionary, tenant FKs and lifecycle specified | Visual ERD, DDL and schema review |
| G2R-003 | Blob/occurrence/link model specified | Unique constraints and tests |
| G2R-004 | Receipt/fulfilment transitions specified | Owner pilot workflow decision |
| G2R-005 | RBAC and branch scope matrix specified | Independent security review |
| G2R-006 | Auth/session/recovery and endpoint controls specified | Security review + implementation tests |
| G2R-007 | Data inventory/retention/deletion/vendor gate specified | Legal/privacy approval |
| G2R-008 | Server-owned policy and command semantics specified | OpenAPI validation + contract tests |
| G2R-009 | Payment/credit/refund/FX/bank matching specified | Accountant; FX remains deferred |
| G2R-010 | Outbox lease/order/retry/DLQ specified | Fault-injection tests |
| G2R-011 | Offline upload state/recovery specified | Mobile implementation tests |
| G2R-012 | Metric version/coverage/reproducibility specified | Golden fixtures |
| G2R-013 | Workload/SLO/DR/deploy strategy specified | Owner targets + load/restore tests |
| G2R-014 | Traceability and release gates specified | CI evidence |
| G2R-015 | Module ownership/dependencies specified | Static boundary tests |
| G2R-016 | Confidence/matching evaluation specified | Labelled corpus and benchmark |

Owner decisions still required: pilot vertical; approve fulfilment trigger; approve WAC and accounting/tax policy; single base currency; workspace/business cardinality; retention and jurisdiction; AI/OCR provider terms; hosting/region/queue/object store/budget; SLO/RPO/RTO; MFA/recovery; feature scope for employee and complaint analysis.

## Final status
All 16 review findings have a documented design disposition. This does not mean they are accepted or production-closed. G2 remains IN PROGRESS / REVIEW REQUIRED. No production migrations, Laravel code, independent human review, penetration test, OCR benchmark, load test, failover or restore drill is claimed. G3 remains blocked.
