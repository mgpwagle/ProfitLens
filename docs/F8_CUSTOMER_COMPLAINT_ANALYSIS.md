# F8 — Customer Complaint Analysis

**Feature key:** `complaint_analysis`  
**Minimum proposed plan:** Business (commercial entitlement only; no technical dependency on another paid feature)  
**Status:** Implementation started — specification and independent-data contract.

## 1. Purpose
Help a business owner organize customer complaints and feedback, identify recurring themes, monitor resolution performance, and improve service quality. The feature reports evidence; it does not decide that a customer, employee, supplier, or product caused an issue.

## 2. Independence contract
- F8 works with the shared platform and its own `complaint_analysis` entitlement only.
- F8 owns complaint cases, source references, classifications, tags, status history, resolution records, and its dashboard calculations.
- Provide manual case entry and CSV import as standalone intake paths.
- F3 customer records, F6 product records, F2 supplier records, and external support systems are optional adapters only. F8 must work when all are disabled or absent.
- A missing linked customer/product/supplier must never block case creation; store an optional plain-text reference instead.
- Server-side entitlement and workspace/business authorization apply to every F8 endpoint and export.

## 3. Case data
Each case stores:
- business/workspace ownership and stable case ID;
- source type and source reference (manual, CSV, feedback form, support message, other);
- received/occurred timestamp, channel, original complaint text and optional attachment reference;
- optional customer, product, category, supplier and location references, plus safe display-text fallbacks;
- issue category, severity, status, assigned owner (optional);
- classification label, sentiment label, confidence, classifier/version and review state;
- created, acknowledged, resolved and closed timestamps;
- resolution summary, owner notes and append-only status/audit history.

Original complaint text and source evidence are immutable after intake. Corrections update structured fields and create an audit event; they do not overwrite the original text.

## 4. Initial taxonomy and lifecycle
Channels: in_person, phone, email, messaging, social, website, review_site, feedback_form, other.

Categories: product_quality, wrong_item, missing_item, pricing_or_billing, delivery_or_wait_time, staff_service, cleanliness_or_safety, availability, refund_or_return, communication, other, unclassified.

Severity: low, medium, high, urgent. Severity is owner-assigned or explicitly confirmed; classifier suggestions remain suggestions.

Statuses: new, acknowledged, in_progress, awaiting_customer, resolved, closed, reopened, dismissed. Every transition records actor, timestamp, previous/new status and optional reason. Reopen is allowed from resolved/closed with a reason. Dismissal requires a reason and remains visible in audit history.

## 5. Classification and confidence
- Classification adapter is replaceable; no external AI provider is required for manual/CSV workflows.
- Preserve original text and store model/provider/version, labels, confidence, and processing timestamp for machine classifications.
- Default confidence bands: >=0.85 suggested; 0.60–0.849 requires review; <0.60 unclassified/manual review. Thresholds are configuration, not hidden constants.
- Do not infer a person, root cause, intent, medical/legal issue, or employee fault.
- Sarcasm, multilingual text, short text, conflicting labels, and ambiguous cases must be marked uncertain and routed to review.
- Sentiment is optional and must be omitted when confidence is insufficient.

## 6. Trends and metrics
- Complaint volume by day/week/month, channel, category, severity and status.
- Recurring themes only when a minimum evidence threshold is met; every theme links to its contributing case IDs and reporting window.
- Resolution time uses recorded acknowledged/resolved timestamps; disclose count, denominator, median and percentile method. Exclude unresolved cases from resolved-time statistics and show unresolved ageing separately.
- Compare only equivalent complete periods. Show sample size and data coverage; suppress or qualify small samples (default fewer than 5 cases).
- Do not claim causation or statistically meaningful trends from small samples.

## 7. Privacy, access and retention
- Restrict original complaint text and personal data to authorized roles; dashboard aggregates must not expose raw text.
- Mask email/phone-like personal data in list previews by default; reveal full text only through authorized case detail.
- CSV exports follow the same permissions and masking policy.
- Apply configured retention/deletion policy to source text and attachments; preserve required audit metadata without retaining deleted personal text.
- Enforce workspace/business isolation in queries, imports, actions, and tests.

## 8. Owner workflows and API
- Create/list/view/update structured case fields; manual intake and CSV import with row-level validation.
- Review/accept/edit/reject suggested classifications.
- Acknowledge, assign, change status, resolve, close, reopen and dismiss with reason where required.
- Dashboard returns coverage, period, filters, aggregate metrics, themes and evidence case IDs.
- Idempotency for CSV import and action retries; duplicate source rows are reported as candidates, never silently discarded.
- All case mutations are audited; no automatic customer contact, refund, staff action or external message.

## 9. Acceptance tests
- Works with F8 entitlement only while F1–F7 entitlements are disabled.
- Starter/non-entitled user cannot call any F8 API, even by direct request.
- Tenant and business isolation for case detail, list, dashboard, import, actions and exports.
- Manual and CSV intake; malformed rows; duplicate import replay; missing optional customer/product links.
- Immutable original text and auditable structured corrections.
- Status transitions, reopen/dismiss reasons, idempotent action replay and concurrent updates.
- Confidence thresholds, low-confidence abstention, sarcasm/ambiguous text, multilingual/short text and classifier failure.
- Themes trace to source cases; small-sample suppression; complete-period comparison; resolution denominator and unresolved ageing.
- Personal-data masking, role restriction, export permissions and retention/deletion behavior.
- No unsupported sentiment, causal attribution, fraud allegation or fabricated complaint.

## 10. Delivery sequence
1. F8-T001: taxonomy, lifecycle, privacy and data contract (this specification).
2. F8-T006: standalone case intake/import and source preservation; security and small-sample guardrails.
3. F8-T002: classifier adapter and review workflow.
4. F8-T003/T004: evidence-linked themes and resolution metrics.
5. F8-T005: dashboard, drill-down and owner resolution workflow.
6. F8-T007: full regression suite, independent entitlement and tenant/privacy validation.

Do not mark F8 complete until API, web/mobile build checks, database migration checks, entitlement, tenant isolation, privacy, and acceptance tests pass.
