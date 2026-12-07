# ProfitLens Architecture Pack

G2 status: IN PROGRESS — initial draft documents created; decisions and independent review remain open.

## G2 deliverables
- [Architecture blueprint](./G2_ARCHITECTURE_BLUEPRINT_v1.md)
- [Logical data model](./G2_DATA_MODEL_ERD_v1.md)
- [Ledger and data integrity invariants](./G2_LEDGER_INVARIANTS_v1.md)
- [Security, privacy and tenant isolation](./G2_SECURITY_TENANCY_v1.md)
- [Initial REST API contracts](./G2_API_CONTRACTS_v1.md)
- [ADR-0001 Modular monolith](../decisions/ADR-0001-modular-monolith.md)
- [ADR-0002 Workspace tenancy](../decisions/ADR-0002-tenant-model.md)

## Review status
These are design drafts, not final approved architecture. Open decisions include pilot vertical, workspace/business cardinality, workload profile for 100,000 registered-user target, hosting/provider/region, opening stock, tax and landed-cost rules, money/quantity precision, multi-currency, privacy/retention, OCR/AI provider and SLO/RPO/RTO.

No production application code or schema migrations have been created as part of G2. Independent architect/security review is still required.
