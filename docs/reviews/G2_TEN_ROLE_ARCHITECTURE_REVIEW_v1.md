# ProfitLens G2 — Ten-Role Architecture Review

Date: 7 December 2026
Review scope: G2 architecture blueprint, logical ERD, MySQL physical design, ledger invariants, state machines, API overview and schemas, tenancy/security, threat matrix, capacity/operations, decision register and BRD v1.1.
Review method: Ten separately scoped reviewer personas/lenses were applied to the same repository artefacts. These are AI-assisted simulated review roles run in this ChatGPT session, not ten independently deployed agents, external contractors or human sign-offs. Findings are design-level; no code, migration, penetration, performance or restore tests were run.
Overall verdict: **CONDITIONAL FAIL — do not approve G2 for G3 implementation yet.** The architecture direction is sound, but critical specification gaps need resolution before schema/API freeze.

## Executive decision

- **Strengths:** modular monolith is appropriate; deterministic ledger authority; source-document provenance; review-before-post; invoice/receipt/payment separation; immutable movements; tenant-aware design; idempotency/outbox; realistic statement that 100k users is not proven.
- **Critical blockers:** the proposed ledger is not yet a complete accounting/stock-costing model; transaction lifecycle and sale fulfilment rules are underspecified; tenant/branch authorization and RBAC need a complete matrix; database model is not yet implementable without key entity/constraint definitions; API schemas contain unresolved command semantics.
- **High risks:** identity/session lifecycle; object upload security and deletion lifecycle; financial precision/tax/discount/returns treatment; queue/outbox recovery semantics; privacy/provider processing; capacity assumptions are not tied to measured workloads.
- **Decision:** continue G2 remediation. Do not create production migrations, Laravel domain code or G3 infrastructure until P0 findings are closed and owner/specialist approvals are recorded.

## Ten reviewer roles and results

### A01 — Principal / Enterprise Architect
Verdict: CONDITIONAL FAIL
Findings:
1. Module boundaries are listed, but write ownership and allowed cross-module command/event contracts are not formalized. A module ownership matrix and dependency rules are needed.
2. The workspace → business → branch hierarchy is directionally useful, but billing, user ownership, workspace transfer, business separation and branch-level staff access need explicit lifecycle rules.
3. Runtime topology names Redis/SQS/vendor options as open, but the durable queue guarantee, failure domain and operational ownership are not decided.
Required actions: define module contracts, allowed dependency graph, aggregate ownership, tenancy lifecycle and queue decision criteria. Priority P1.

### A02 — Data / Database Architect
Verdict: FAIL
Findings:
1. The ERD is a logical entity inventory, not an implementable ERD: key columns, full PK/FK relationships, nullability, lifecycle/status fields, cardinalities and deletion rules are missing for many entities.
2. Several tenant-owned child tables are described as carrying workspace_id, but the exact composite FK design is not enumerated for every relationship, especially DocumentVersion, extraction/review, purchase/sale lines, payment allocations and branch-scoped movements.
3. Document UNIQUE(workspace_id, sha256) conflicts with the stated possibility of intentionally linking the same exact source file to multiple records unless a separate canonical blob/document-link model is defined.
4. ProductAlias supplier-scope uniqueness and nullable SKU behavior need concrete normalized-key strategy; collation/case/Unicode normalization is not fully specified.
5. Retention, legal hold, deletion, soft-delete and audit immutability conflict handling are not translated into table lifecycle rules.
Required actions: produce complete table-by-table data dictionary and relationship diagram; define canonical blob vs document occurrence; enumerate tenant composite FKs and delete/retention behavior. Priority P0/P1.

### A03 — Ledger / Accounting Domain Architect
Verdict: FAIL — P0
Findings:
1. InventoryMovement is described as immutable signed quantities, but no fully specified valuation subledger exists. Weighted-average cost needs dated cost layers/projections, receipt landed-cost adjustments, returns, negative-stock policy, rounding and sale-line COGS snapshots/reversal behavior.
2. The architecture uses the word ledger but does not define a balanced double-entry accounting ledger. This is acceptable only if ProfitLens explicitly remains an operational BI subledger and does not claim accounting-grade books, trial balance or statutory accounts.
3. Sales posting/fulfilment trigger is ambiguous: sale document posting vs dispatch/fulfilment vs POS close. The inventory effect and revenue recognition basis must be selected per pilot workflow.
4. Purchase invoice, goods receipt, supplier return, purchase credit note, customer return, sales credit note, discount, tax, freight, cash discount and write-off relationships are incomplete.
5. Payment allocation needs currency, direction, unapplied credit, overpayment, refund, chargeback, write-off and cross-document validation rules.
6. Tax-inclusive/exclusive prices, line-vs-document rounding, discount order, tax rounding and landed-cost allocation can materially change margin; current “preserve inputs” is not an executable policy.
Required actions: accountant-reviewed costing policy and worked examples; explicit non-accounting product boundary; posting/fulfilment policy; full return/credit-note/payment scenarios and reconciliation invariants. Priority P0.

### A04 — API / Backend Architect
Verdict: CONDITIONAL FAIL
Findings:
1. API payload examples are illustrative, not a complete OpenAPI 3.1 contract: field types, required/optional fields, enums, max lengths, pagination filters, auth responses and versioning compatibility rules are absent.
2. `POST /documents/{id}/post` includes a posting_policy supplied by the client. A client must not choose a policy that changes ledger semantics; policy should be server-side configuration and response should disclose applied policy/version.
3. Upload intent/completion flow lacks explicit checksum mismatch, expired intent, malware pending/rejected, partial multipart upload cleanup and quota reservation/release semantics.
4. Review PATCH allows generic corrections but does not define field-level permission, allowed correction schema, optimistic concurrency, or whether corrections create a new extraction version vs review revision.
5. Async command semantics are inconsistent: response 201/202 conditional wording does not define command resource, terminal state, retry endpoint or polling contract.
6. Web SPA cookie auth and mobile bearer auth need explicit guard separation, CSRF, CORS, token rotation and logout semantics.
Required actions: OpenAPI contract, server-owned policy, command resource lifecycle, precise upload/review/post schemas and auth profiles. Priority P0/P1.

### A05 — Application Security Architect
Verdict: FAIL — P0
Findings:
1. Security controls are good at principle level, but there is no complete role/action/resource matrix covering owner, admin, manager, accountant, inventory operator, viewer, branch-limited staff, invited/pending member and support break-glass.
2. Workspace and branch checks must be enforced at every query, export, notification, cache, signed URL, background job and evidence endpoint. No executable policy specification or test-to-endpoint mapping exists.
3. Sanctum is named, but session fixation, CSRF, refresh-token rotation, device revocation, MFA decision, rate limiting, password policy, recovery, owner transfer and invitation abuse controls remain incomplete.
4. Upload quarantine and malware scanning are described, but PDF parser/image decoder sandboxing, archive/decompression limits, signed URL method/content constraints and object key lifecycle need concrete rules.
5. AI provider adapter controls do not yet specify egress allowlist, secrets isolation, retention verification evidence, redaction and provider failure/fallback behavior.
Required actions: signed-off RBAC matrix, endpoint-level authorization matrix, session threat model and upload hardening design; independent security review. Priority P0.

### A06 — Privacy / Data Governance Architect
Verdict: FAIL — P0/P1
Findings:
1. Customer, employee and supplier personal data categories, purpose, lawful basis, minimization, access, export, retention and deletion schedules are not defined.
2. “Data deletion request” lacks a complete graph of originals, derivatives, extraction prompts/responses, caches, backups, logs, exports, provider copies and legal holds.
3. AI/OCR vendors may process invoice and customer/staff information. Region, retention, training-use, subprocessors, transfer and deletion terms are open; production use cannot proceed until verified.
4. Audit history retention and immutable financial evidence may conflict with user deletion requests; legal/accounting retention policy must define pseudonymization vs deletion.
Required actions: data inventory and flow map; retention schedule; deletion/hold workflow; provider DPIA/vendor checklist; jurisdiction-specific legal review. Priority P0 before real customer data.

### A07 — Mobile / Web Client Architect
Verdict: CONDITIONAL FAIL
Findings:
1. Flutter offline capture/upload is mentioned but conflict resolution, local encryption, retry queue, logout data purge, device loss and stale approval handling are not specified.
2. Web accessibility, keyboard navigation, responsive behavior, localization, time zone and currency display rules are not acceptance-tested.
3. Review UI must expose source page/region, field confidence, corrections, stale version conflicts and a safe way to compare original vs extracted values.
4. Large file uploads, poor network, app termination, camera permissions, duplicate capture and upload resumption need concrete client/server contract.
Required actions: offline/upload client state model, accessibility acceptance criteria, localization and review-screen interaction contract. Priority P1.

### A08 — AI / Data Science Architect
Verdict: CONDITIONAL FAIL
Findings:
1. OCR/extraction provenance is directionally correct, but confidence scores are not calibrated or comparable across providers/fields. Define confidence semantics and abstention thresholds using a labeled evaluation set.
2. Product/supplier matching, alias creation and pack-size conversion need candidate ranking, ambiguity thresholds and human confirmation policy.
3. Insight metric registry needs versioned formulas, source snapshots, coverage denominator, null/zero distinction, freshness, late-arriving corrections and reproducibility.
4. AI recommendations need bounded evidence, citation links, prompt/version provenance, output validation, deterministic metric inputs and explicit human action; no recommendation quality or hallucination benchmark is defined.
Required actions: extraction evaluation dataset and thresholds; metric registry contract; matching and recommendation evaluation plan. Priority P1.

### A09 — DevOps / SRE / Scale Architect
Verdict: CONDITIONAL FAIL
Findings:
1. The 100k-user scenarios are clearly labeled assumptions, but peak RPS, concurrency, uploads/day and mean file size are not derived from product telemetry or a workload model.
2. Availability, latency, RPO and RTO proposals have no service dependency budgets, measurement method, error budget, incident severity, or support coverage.
3. Queue technology, DLQ replay ownership, poison-job handling, outbox publisher lease/locking, worker idempotency, ordering and retention are not specified sufficiently.
4. Object storage and MySQL backup consistency is recognized, but restore orchestration, versioned object recovery and reconciliation after partial restore need an executable runbook.
5. Laravel deployment/migrations need expand-contract compatibility, queue worker restart/versioning, rollback safety and secrets rotation procedures.
Required actions: workload model, queue/outbox operational design, restore runbook, deploy/migration strategy and test harness. Priority P1.

### A10 — QA / Reliability / Test Architect
Verdict: FAIL — P0/P1
Findings:
1. Test scenarios are listed but not mapped to requirements, endpoints, database constraints, automation layer, test data and pass/fail thresholds.
2. No formal test pyramid or release evidence model exists for unit, property-based, integration, contract, tenant-isolation, concurrency, end-to-end, accessibility, security and performance tests.
3. Financial invariants need property tests and golden examples: movement sum, weighted average, sale COGS, reversal, returns, payment allocation, tax/rounding and duplicate posting.
4. Migration tests need fresh install, upgrade from previous schema, rollback/forward recovery, large dataset, lock duration and backup restore.
5. No production-readiness checklist or defect severity acceptance policy is defined.
Required actions: traceability matrix, test architecture, golden financial fixtures, concurrency/security automation and release evidence gates. Priority P0/P1.

## Consolidated priority register

| ID | Priority | Finding / required resolution | Owner role | Exit evidence |
|---|---|---|---|---|
| G2R-001 | P0 | Define operational BI vs accounting-ledger product boundary; complete costing/COGS/returns/tax worked examples | Product + Accounting | Approved domain policy and golden examples |
| G2R-002 | P0 | Complete ERD/data dictionary, cardinalities, tenant composite FKs and deletion rules | Data Architect | Reviewed schema specification |
| G2R-003 | P0 | Resolve exact duplicate blob/document occurrence model | Data + Document Intake | Unique constraints and duplicate-link lifecycle |
| G2R-004 | P0 | Define sale posting/fulfilment stock-effect event and purchase receipt workflow | Product + Ledger | Approved state transitions and examples |
| G2R-005 | P0 | Publish complete RBAC and workspace/business/branch authorization matrix | Security + Product | Role/action/resource matrix and mapped tests |
| G2R-006 | P0 | Complete auth/session/invitation/recovery and API authorization threat model | Security + Backend | Reviewed auth sequence and security tests |
| G2R-007 | P0 | Define privacy inventory, retention, deletion, legal hold and AI vendor data terms | Privacy + Legal | Approved data lifecycle and vendor checklist |
| G2R-008 | P0 | Freeze command semantics: server-owned posting policy, review versioning, async command resources | API Architect | OpenAPI 3.1 with contract tests |
| G2R-009 | P1 | Define payment/credit/refund/overpayment/FX and bank matching workflows | Ledger + Accounting | Scenario matrix and invariants |
| G2R-010 | P1 | Define queue/outbox ordering, lease, retry, DLQ replay and poison-message policy | SRE + Backend | Operational design and fault tests |
| G2R-011 | P1 | Define mobile offline/upload recovery and client state machine | Mobile Architect | Client/server sequence and UX tests |
| G2R-012 | P1 | Define insight metric registry, coverage, formula versions and reproducibility | AI/Data + Product | Metric contract and golden datasets |
| G2R-013 | P1 | Define workload model, SLO measurement, DR and deploy/migration strategy | SRE | Load model, runbooks and test plan |
| G2R-014 | P1 | Define requirements-to-tests traceability and release evidence gates | QA | Traceability matrix and CI test plan |
| G2R-015 | P1 | Define module ownership/dependency enforcement and lifecycle operations | Principal Architect | Module contract/dependency matrix |
| G2R-016 | P1 | Define calibrated OCR confidence, abstention and product/pack matching thresholds | AI/Data | Labeled evaluation protocol |

## Review scorecard

| Review role | Result |
|---|---|
| Principal architecture | Conditional fail |
| Data/database | Fail |
| Ledger/accounting | Fail — critical |
| API/backend | Conditional fail |
| Application security | Fail — critical |
| Privacy/data governance | Fail — critical for production data |
| Mobile/web | Conditional fail |
| AI/data science | Conditional fail |
| DevOps/SRE/scale | Conditional fail |
| QA/reliability | Fail |

Score summary: 0 PASS, 5 CONDITIONAL FAIL, 5 FAIL. This is a qualitative design review, not a statistical score or independent certification.

## What passed conceptually
- Modular monolith is appropriate for current stage.
- React/Flutter clients over one versioned API are a coherent baseline.
- AI/OCR is explicitly prevented from directly posting financial/inventory facts.
- Invoice vs receipt vs payment distinctions are consistent and important.
- Aggregate Z reports do not infer item-level stock movements.
- Tenant isolation is recognized across API, jobs, storage, cache, exports and evidence.
- 100k accounts is not presented as tested capacity.

## Gate recommendation

**G2 remains IN PROGRESS.** Resolve all P0 items, revise the architecture pack, then rerun these ten role-based reviews. Obtain actual independent human architecture, application-security and accounting reviews before final G2 approval. No G3 production implementation is authorized by this report.

## Limitations

This review inspected repository documentation only. It did not inspect or execute Laravel/React/Flutter application code, migrations, infrastructure, CI, cloud configuration or vendor contracts. The ten reviewer roles are simulated within one AI review process; they are not ten separate running agents or independent human reviewers.