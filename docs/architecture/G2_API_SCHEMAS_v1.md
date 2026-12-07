# G2 REST API Schemas and Error Contract

Status: Draft contract; no API implementation.
Base: `/api/v1`
Date: 7 December 2026

## 1. Envelope and conventions

Success responses use resource-specific JSON with stable identifiers. Collection responses:
```json
{
  "data": [],
  "meta": {"next_cursor": null, "has_more": false},
  "request_id": "req_opaque"
}
```

Error responses:
```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "The request could not be accepted.",
    "details": [{"field": "currency", "code": "UNSUPPORTED_CURRENCY"}]
  },
  "request_id": "req_opaque"
}
```

Never return stack traces, SQL, provider secrets, raw OCR prompt/context or sensitive source data in errors. Validation messages must not reveal whether another tenant owns an identifier.

Headers:
- `Authorization`: session cookie for first-party web or bearer token for mobile/API as configured.
- `X-Request-Id`: optional client correlation ID; server validates length/characters and generates one if absent.
- `Idempotency-Key`: required on retry-sensitive POST commands; scoped to authenticated actor + workspace + operation.
- `If-Match`: required for updates to versioned drafts/settings where concurrent edits matter.
- `Accept-Language`: optional supported locale; server fallback is explicit.

All workspace IDs are selectors only. Every request resolves active membership and permission server-side. Use cursor pagination, bounded page size, allowlisted sort keys and validated filters.

## 2. Authentication and workspace

### Register
`POST /auth/register`
```json
{"email":"owner@example.com","password":"<secret>","display_name":"Owner","locale":"en-IN"}
```
Return 202 with generic verification instruction; avoid account enumeration. Password never returned or logged.

### Verify email
`POST /auth/verify-email`
```json
{"token":"<single-use-token>"}
```
Token is short-lived, single-use, stored hashed and rate-limited.

### Create workspace
`POST /workspaces`
```json
{"name":"Northside Retail","businesses":[{"name":"Northside Stores","business_type":"retail","country":"IN","currency":"INR","timezone":"Asia/Kolkata","financial_year_start":"04-01"}]}
```
Initial design permits multiple businesses per workspace. Business creation may be a separate command to support progressive onboarding. API must not silently assume a branch or GST/tax registration.

### Invite member
`POST /workspaces/{workspaceId}/invitations`
```json
{"email":"staff@example.com","role":"inventory_operator","branch_scope":["br_opaque"],"expires_in_days":7}
```
Invitation acceptance rechecks status, expiry, workspace and role limits.

## 3. Upload and review

### Create upload intent
`POST /workspaces/{workspaceId}/uploads`
```json
{"file_name":"supplier-invoice.pdf","declared_bytes":482100,"declared_mime":"application/pdf","branch_id":"br_opaque","document_type":"purchase_invoice"}
```
Response 201: upload_id, upload_url (short-lived), required_headers, expires_at. No public object URL.

### Complete upload
`POST /workspaces/{workspaceId}/uploads/{uploadId}/complete`
```json
{"client_sha256":"64-hex-digest"}
```
Response 202: document_id, state, status_url. Server independently computes hash and MIME; client hash is only a comparison hint.

### Review exact version
`PATCH /workspaces/{workspaceId}/documents/{documentId}/review`
```json
{"version":3,"version_hash":"sha256:...","corrections":[{"field":"invoice_date","value":"2026-12-01"},{"field":"lines[0].unit","value":"piece","confirmed":true}],"reason":"Verified against original page"}
```
Response includes new review revision and remaining exceptions. Corrections retain original proposal and actor provenance.

### Approve
`POST /workspaces/{workspaceId}/documents/{documentId}/approve`
```json
{"version":3,"version_hash":"sha256:...","review_revision":5}
```
Approval is version-pinned; stale state returns 409.

### Post
`POST /workspaces/{workspaceId}/documents/{documentId}/post`
```json
{"approval_id":"uuid","expected_version":3}
```
Requires Idempotency-Key and the current approval. Posting policy is server-owned and cannot be supplied by the client. Async posting returns 202 with a durable command_id/status_url; synchronous success returns 201 only after commit. Poll the command resource for terminal state and applied policy version. See openapi-v1.yaml and G2_REMEDIATION_AND_DESIGN_ADDENDUM_v2.md §8.

## 4. Inventory and financial commands

Use explicit command endpoints rather than generic mutation of ledger facts:
- `POST /workspaces/{id}/branches/{branchId}/goods-receipts`
- `POST /workspaces/{id}/sales/{saleId}/post`
- `POST /workspaces/{id}/inventory/stock-counts`
- `POST /workspaces/{id}/inventory/stock-counts/{countId}/submit`
- `POST /workspaces/{id}/inventory/stock-counts/{countId}/approve`
- `POST /workspaces/{id}/inventory/transfers`
- `POST /workspaces/{id}/inventory/movements/{movementId}/reverse`
- `POST /workspaces/{id}/payments`
- `POST /workspaces/{id}/payments/{paymentId}/allocations`
- `POST /workspaces/{id}/bank-lines/{bankLineId}/confirm-match`

All commands require idempotency keys, permission checks, business-rule validation and audit. Posted records are read-only; correction is a linked command.

Money payloads use integer minor units and currency:
`{"amount_minor":125050,"currency":"INR"}`.
Quantities are decimal strings plus unit IDs:
`{"quantity":"2.500000","unit_id":"unit_piece"}`.
Never parse money/quantity using binary floating point.

## 5. Insights contract

`GET /workspaces/{id}/insights/{featureKey}?from=2026-11-01&to=2026-11-30&branch_id=...`

Response includes:
- `status`: AVAILABLE | PARTIAL | NEEDS_SETUP | NOT_ENOUGH_DATA;
- `period`, `business_timezone`, `generated_at`, `fresh_through`;
- `metric_version`, `formula_id`, `currency`;
- metric values with unit, coverage and quality labels RECORDED | CALCULATED | ESTIMATED;
- missing inputs, assumptions, exclusions and evidence references;
- recommendations with evidence and owner action required.

Insight evidence endpoints independently authorize every linked source record. An insight response is never a capability to read another tenant's document.

## 6. Standard status/error mapping

| HTTP | Error code | Meaning |
|---:|---|---|
| 400 | MALFORMED_REQUEST | Invalid JSON or malformed request |
| 401 | UNAUTHENTICATED | Missing/expired/revoked authentication |
| 403 | PERMISSION_DENIED | Authenticated but not authorized |
| 404 | RESOURCE_NOT_FOUND | Not found or intentionally concealed across tenant boundary |
| 409 | STATE_CONFLICT | Stale version, duplicate state transition or idempotency key reused with different payload |
| 413 | FILE_TOO_LARGE | Upload exceeds configured limit |
| 415 | UNSUPPORTED_MEDIA_TYPE | Detected media type not allowed |
| 422 | VALIDATION_FAILED | Business/data validation failed |
| 429 | RATE_LIMITED | Rate/quota limit exceeded; Retry-After where safe |
| 503 | DEPENDENCY_UNAVAILABLE | Temporary dependency outage; safe retry guidance |

## 7. Contract test requirements

OpenAPI 3.1 should be generated/maintained as the canonical machine-readable contract before implementation. CI validates schema compatibility, examples and generated client types. Tests cover authentication, role matrix, tenant IDOR, stale ETags, idempotency replay/mismatch, pagination stability, rate limits, oversized uploads, malformed MIME, error redaction and nested evidence authorization.


## G2 remediation supersession — 7 December 2026

The earlier Post example containing a client-supplied posting_policy is deprecated and MUST NOT be implemented. Canonical contract is docs/architecture/openapi-v1.yaml and the policy in G2_REMEDIATION_AND_DESIGN_ADDENDUM_v2.md §8. Post accepts approval_id and expected_version only; posting/valuation policy is server-owned and returned as read-only applied_policy_id/version metadata.

Async writes create durable command resources with ACCEPTED, RUNNING, SUCCEEDED, FAILED_RETRYABLE, FAILED_FINAL or CANCELLED states. 202 includes command_id/status_url; synchronous 200/201 is returned only after commit. Idempotency-Key same key/hash replays result; changed hash returns 409. Review corrections require If-Match and append a new immutable revision. Approval pins document version hash and review revision. The OpenAPI file is a G2 draft contract and requires schema validation/contract tests before implementation.
