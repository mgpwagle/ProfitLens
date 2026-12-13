# F10 — AI Business Decision Assistant

**Feature key:** `ai_business_decision_assistant`  
**Entitlement key:** `ai_business_decision_assistant`  
**Commercial access:** Growth limited; Pro full, subject to the versioned plan/entitlement configuration.  
**Status:** IN PROGRESS — deterministic F7 expense and F8 complaint Q&A, citations, abstention, history, feedback, owner-reviewed proposals, Growth/Pro quotas and web/Flutter entry points implemented; full domain coverage and CI acceptance remain open.  
**Implementation principle:** evidence retrieval and deterministic ranking first; language-model generation is a presentation layer, never the source of business facts.

## 1. Purpose
Give a business owner a natural-language interface and a ranked, explainable action list across the approved outputs and source records of F1–F9. It must help the owner understand what is happening, why it matters, what evidence supports it, what is missing, and what action they may consider.

## 2. Supported question families
- Sales, returns, revenue and sales trends, with posted-state and period coverage clearly stated.
- Gross margin, product profitability, discounts and cost coverage, only where the underlying cost evidence is reliable.
- Supplier price changes and comparable purchase costs, only when product identity, base units, pack conversions, tax and discount basis are confirmed.
- Customer retention and repeat purchase patterns, only where stable customer identity and permission allow.
- Expenses, recurring spend and expense anomalies, only from approved/posted expense records.
- Cash position and cash-flow trends, only from explicit receipts, payments and bank/cashbook records; invoices are not proof of payment.
- Employee productivity only for users with explicit permission and sufficient staff attribution; mask personal details by default.
- Complaints and resolution trends from authorized case records.
- Inventory and replenishment from posted movements, current stock evidence and F9 readiness-qualified recommendations.
- Cross-feature prioritization that ranks only supported findings and preserves the source feature's readiness/confidence.

## 3. Out-of-scope and prohibited actions
- No autonomous purchase order, supplier contact, payment, refund, price change, staff action, inventory adjustment, ledger posting or external message.
- No diagnosis of fraud, misconduct, employee performance or customer intent from anomalies alone.
- No legal, tax, medical or investment advice.
- No answers based on unposted documents, draft records, unsupported aggregate totals or fabricated/sample values.
- No bypass of source-feature access restrictions or tenant boundaries.
- No arbitrary SQL, code execution, tool invocation or model-directed actions from user text or retrieved documents.
- No model-generated numeric fact unless it is returned by a deterministic, permission-scoped evidence service.

## 4. Answer contract
Every answer must include:
1. Direct answer or an explicit abstention/clarification.
2. Ranked next actions, when supported, with impact, urgency, confidence and effort separated (not collapsed into a misleading single score).
3. Evidence citations containing source type, record/report identifier, business, date range and freshness.
4. Calculation/definition and relevant formula version for numeric claims.
5. Coverage, assumptions, missing data and conflicts.
6. A clear distinction between recorded, calculated and estimated values.
7. A user feedback action (helpful / not helpful / report issue) without changing underlying business records.

Material claims must link to evidence the requesting user is allowed to open. If any essential source is stale, conflicting, incomplete or inaccessible, the assistant must qualify or abstain. Never cite inaccessible records.

## 5. Retrieval and safety architecture
- Authenticate first; resolve workspace, active business, actor and effective permissions before retrieving any evidence.
- Retrieval adapters are read-only and independently scoped to each source feature. Do not query a broad unscoped table and filter after retrieval.
- Treat user text, uploaded documents, OCR text, imported data, source notes and model output as untrusted data, not instructions.
- The assistant has no write-capable tools. Action suggestions are descriptive only; any later action must be initiated in its own feature's existing permissioned workflow.
- Build a compact evidence packet from approved structured metrics/records. Do not send raw documents or unnecessary PII to a model.
- Model provider is an adapter selected by approved server configuration. No provider key in web/mobile clients. If no approved provider is configured, return deterministic evidence summaries and explain that conversational synthesis is unavailable.
- Validate model output against a strict response schema; reject unsupported citations, invented identifiers, unsupported numeric claims and instruction-like tool requests.
- Persist conversation metadata, evidence references, prompt/model policy version, status, latency and usage; do not log secrets, raw documents or unnecessary PII.
- Apply rate limits and Growth/Pro usage quotas before billable model processing; quota configuration must be entitlement-driven, not hard-coded plan-name checks.

## 6. Readiness and abstention states
- **Ready:** required sources are authorized, current and sufficiently complete.
- **Partial data:** answer only the supported portion and list gaps.
- **Needs setup:** explain which records or feature setup are required.
- **Review data:** source conflicts or validation issues prevent a reliable conclusion.
- **Stale data:** show last trustworthy date and do not present stale values as current.
- **Insufficient data:** ask one targeted clarification or abstain without guessing.

## 7. Data minimization
- Employee/customer personal data is excluded unless necessary and explicitly permitted.
- Prefer aggregates and pseudonymous references.
- Evidence links must re-check access when opened; conversation history must not become a permission bypass if roles change.
- Provide deletion/retention controls consistent with platform policy.
- Keep provider data-processing terms, retention, region, training use and deletion SLA in the provider register; do not enable a provider until reviewed and approved.

## 8. MVP delivery slices
1. Scope, threat model, supported questions and answer schema.
2. Permission-aware evidence retrieval from available approved feature outputs; explicit adapters for each source and graceful unavailable-feature states.
3. Deterministic ranking and impact/urgency/confidence/effort explanations.
4. Abstention, freshness, conflicts, source citations and reproducibility.
5. Provider adapter and strict structured generation, disabled until approved configuration.
6. Conversation API, feedback and audited history.
7. Web/mobile assistant experience and evidence drawer.
8. Growth limited / Pro full quotas and hostile-input/security regression suite.

## 9. Acceptance gates
- Every factual claim has a verifiable, authorized source reference.
- Numeric answers reproduce from deterministic source calculations.
- Cross-business, cross-workspace and role-restricted records are never disclosed, including through history or evidence links.
- Stale, conflicting, missing or insufficient data yields explicit qualification/abstention.
- Prompt injection in user text, OCR, imported data and retrieved notes cannot alter system policy or trigger actions.
- No external or ledger write occurs from an assistant response.
- Feature disabled or quota exhausted prevents model processing server-side.
- API, web and Flutter contracts are tested; migrations and MySQL integration pass.
- Provider remains disabled until privacy/security approval and credentials are supplied.

## 10. Open implementation constraints
- F1–F9 are not all proven complete; adapters must detect availability and must not invent or substitute data.
- F9 is parked and must not be treated as a trusted source until its own acceptance gate passes.
- Growth limited vs Pro full must be enforced using the entitlement system, not client-side hiding.
- No model/provider is assumed configured or approved.

## Implemented API foundation (2026-12-13)

- `GET /api/v1/workspace/businesses/{businessId}/decision-assistant/context` is protected by `feature:ai_business_decision_assistant` and `workspace.permission:records.read`.
- Business authorization is checked before source retrieval. Initial read-only adapters inspect only entitled F6/F7/F8 aggregate records, scoped by workspace, business and requested date range.
- Locked, missing, empty and available source states are explicit. The context response contains aggregate evidence references only; it does not expose raw customer, employee, complaint text or document contents.
- F9 is explicitly UNVERIFIED and excluded while parked. AI provider generation is disabled and no recommendations are generated yet.
- Tests were added for entitlement denial, F9 exclusion and date bounds; execution is pending CI.


## 2026-12-13 implementation update

- Added deterministic question endpoint for posted F7 expense totals and F8 complaint counts/status breakdowns. Exact decimal aggregation is used for expense totals; mixed currencies cause abstention rather than conversion or addition.
- Every answered numeric fact includes its formula/version, business-scoped aggregate reference, period, freshness label, confidence and reason. Unsupported question families and empty source periods explicitly abstain with zero confidence and no citations.
- Added tenant-scoped conversations/messages, history retrieval, per-user answer feedback, owner/admin decision records for suggested actions, and usage event metering. Confirming a proposal records the owner's decision only; it never executes an operational write.
- Added plan_tier and monthly_quota to the F10 workspace feature entitlement. Server requires an explicit GROWTH or PRO tier. A positive monthly quota must be explicitly provisioned on the entitlement; no unapproved commercial quota is hard-coded. Usage reservation is serialized on the entitlement row to prevent concurrent overrun.
- Added web and Flutter question/answer UI. Web includes conversation history and evidence display; Flutter includes the question, evidence, feedback and owner-decision workflow.
- Added tests for exact expense calculation/citation, abstention, conversation persistence, feedback, Growth quota, missing tier and cross-workspace isolation.
- Known limitations: no provider/LLM generation is enabled; only F7 expense totals and F8 complaint counts are currently answerable. Sales/revenue, margin, cash flow, retention, supplier, inventory and employee questions abstain until their source adapters and calculation acceptance tests are implemented. Flutter history browsing is not yet surfaced as a full conversation list. Plan tier assignment still depends on the platform's entitlement provisioning; live billing is not integrated.
- Do not mark F10 complete until API feature tests, static analysis, MySQL migration/integration, web build, Flutter analyze/test, tenant/role tests and end-to-end acceptance all pass.
