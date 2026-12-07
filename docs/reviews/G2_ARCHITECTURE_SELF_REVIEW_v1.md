# G2 Architecture Review — Internal Multi-Lens Self-Review

Date: 7 December 2026
Review type: Internal document-level review using architecture, data/ledger, security/privacy, API, operations and product lenses.
Independence: NOT independent. No external human architect, security professional, accountant or real pilot customer participated.
Status: CONDITIONAL — suitable for owner review as a completed design pack; not production approval.

## Scope reviewed
- Architecture blueprint and modular boundaries.
- Logical and physical data model guidance.
- Ledger invariants and posting/reversal rules.
- Upload/review/post state machines.
- REST API and error contracts.
- Tenant/security threat model and verification matrix.
- Capacity, deployment, observability and disaster-recovery model.
- Decision register and remaining owner choices.

## Findings and disposition

| ID | Lens | Finding | Severity | Disposition |
|---|---|---|---|---|
| REV-001 | Architecture | Modular monolith fits current product stage; module write ownership needs CI enforcement later | Medium | Documented; G3 architecture tests |
| REV-002 | Data | Workspace/business cardinality and branch stock policy are explicit but need pilot validation | High | Recorded in decision register |
| REV-003 | Ledger | Invoice/receipt/payment separation and Z-report non-stock rule are consistently carried through | Critical control | Retain as non-negotiable invariant |
| REV-004 | Ledger | Weighted-average costing, tax and landed-cost policies need accounting owner review | High | No exact profit claim until approved |
| REV-005 | API | Initial endpoint list was too broad; detailed payload/error/idempotency contract added | Medium | Added G2_API_SCHEMAS |
| REV-006 | Security | Tenant checks must include jobs, cache, exports and evidence, not only controllers | Critical | Explicit threat matrix and negative tests added |
| REV-007 | Security | Sanctum selection does not by itself solve CSRF, token storage, MFA or session revocation | High | Explicit design requirements; human review required |
| REV-008 | AI | Uploaded documents and model output are untrusted; no AI write authority | Critical control | Prompt injection and deterministic validation controls added |
| REV-009 | Operations | 100k registered users is not a capacity result; actual concurrency and OCR workload unknown | High | Provisional test envelopes, no capacity claim |
| REV-010 | Reliability | DB and object storage do not share a transaction; recovery consistency must be tested | High | Backup/restore and outbox recovery requirements added |
| REV-011 | Privacy | Retention, region, provider training/retention, staff/customer data policy need jurisdictional review | High | Remain open; no invented compliance claim |
| REV-012 | Product | First pilot vertical and representative documents remain unspecified | High | Owner decision required before schema finalization |

## Review outcome

The document pack is internally coherent enough to move to owner review and to prepare G3 planning. It is NOT a final signed architecture and does not authorize implementation. No browser/device tests, security penetration test, database migration test, load test, failover or restore drill has been run.

## Required human reviews before G2 closure
1. Independent software architect: module boundaries, tenancy, schema, transactions, API, deployment.
2. Independent application security reviewer: auth/session, tenant isolation, upload handling, provider boundary, privacy controls.
3. Accounting/domain reviewer: costing, tax, returns, payment allocation, opening stock and profit definitions.
4. Product owner: pilot vertical, branch model, workload, hosting/region, retention, SLO/RPO/RTO and unresolved decision register.

## Owner sign-off checklist
- [ ] Pilot vertical and representative documents accepted.
- [ ] Tenant/business/branch cardinality accepted.
- [ ] Costing, opening stock, tax and landed-cost rules accepted.
- [ ] Currency, precision and language scope accepted.
- [ ] Hosting, region, object storage and queue approach accepted.
- [ ] Privacy, retention and OCR/AI provider terms accepted.
- [ ] Capacity envelope and SLO/RPO/RTO accepted.
- [ ] Independent architecture/security/accounting findings accepted or resolved.
- [ ] Explicit G2 approval recorded before G3 production code.
