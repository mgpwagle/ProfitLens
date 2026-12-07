# G2 Initial REST API Contracts

Status: Draft resource contracts; no API implementation exists yet.

## Conventions
Base path /api/v1; JSON; UTC ISO-8601 timestamps; money as integer minor units plus ISO currency; quantities as decimal strings plus explicit unit IDs. Stable machine error codes, safe messages and request correlation ID. Cursor pagination for large collections. Writes require authorization, validation and idempotency where retry-sensitive. Client workspace ID is never proof of authorization. Draft edits use version/ETag checks; posted records are immutable.

## Identity and workspace
| Method | Path | Purpose |
|---|---|---|
| POST | /auth/register | Create account and start verification |
| POST | /auth/login | Authenticate |
| POST | /auth/logout | Revoke session/token |
| POST | /auth/forgot-password | Start reset without account enumeration |
| POST | /auth/reset-password | Consume expiring single-use token |
| POST | /auth/verify-email | Verify one-time token |
| GET/PATCH | /me | Read/update personal profile |
| GET/POST | /workspaces | List/create authorized workspaces |
| GET/PATCH | /workspaces/{id} | Read/update workspace settings |
| GET/POST | /workspaces/{id}/branches | List/create branches |
| GET/POST | /workspaces/{id}/members | List/invite members |
| PATCH/DELETE | /workspaces/{id}/members/{memberId} | Change role/status or remove member |

## Document intake
| Method | Path | Purpose |
|---|---|---|
| POST | /workspaces/{id}/uploads | Create upload session |
| POST | /workspaces/{id}/uploads/{uploadId}/complete | Verify object/hash and enqueue |
| GET | /workspaces/{id}/documents | List/filter documents |
| GET | /workspaces/{id}/documents/{documentId} | Metadata and extraction versions |
| GET | /workspaces/{id}/documents/{documentId}/source-url | Authorized short-lived source URL |
| POST | /workspaces/{id}/documents/{documentId}/reprocess | Create new extraction version |
| PATCH | /workspaces/{id}/documents/{documentId}/review | Save corrections to exact version |
| POST | /workspaces/{id}/documents/{documentId}/approve | Approve reviewed version |
| POST | /workspaces/{id}/documents/{documentId}/post | Validate and atomically post |

## Business resources
Products, suppliers and customers: GET/POST/PATCH under /workspaces/{id}. Purchases and sales support list/create/detail and explicit return commands. Inventory exposes balances/movements and stock-count session create/submit/approve, plus explicit transfers. Payments/receipts, allocations, expenses and bank lines have separate resources and confirmation commands. Generic PATCH/DELETE cannot alter posted ledger facts.

## Insights and entitlements
- GET /workspaces/{id}/insights/{featureKey}?from=&to=&branchId= returns metrics, coverage, metric version, evidence refs and recommendations.
- GET /workspaces/{id}/insights/{featureKey}/evidence/{evidenceId} returns authorized source records and calculation detail.
- POST /workspaces/{id}/actions/{actionId}/acknowledge records owner decision only.
- GET /workspaces/{id}/entitlements returns server-calculated access and usage.
- Billing mutations remain disabled until commercial and provider decisions are approved.

## Required behavior
Authorization for nested source files, exports and evidence. Same idempotency key/hash returns prior result; same key with altered payload returns conflict. Long jobs return 202 with status resource. Stale version returns 409. Rate limits differ for auth, uploads, exports and general reads. Contract tests cover tenant isolation, idempotency, permission denial, validation and pagination.


## G2 remediation — canonical API contract update
The machine-readable contract is openapi-v1.yaml. It now includes explicit public login security override, auth lifecycle operations, Sanctum CSRF bootstrap, session cookie contract, resumable upload part/status/abort routes, goods-receipt draft/read/approve/post/cancel lifecycle and a CommandAccepted schema for fulfilment. This is a design draft only. Check every operation for request/response/error coverage and run OpenAPI 3.1 parser, linter and generated-client tests before approval.
