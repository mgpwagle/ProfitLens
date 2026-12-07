# G2 Threat Model and Tenant Security Test Matrix

Status: Design draft; independent security review required.
Date: 7 December 2026

## 1. Assets and trust boundaries

Assets: credentials/sessions, workspace and business records, uploaded source documents, extracted fields, inventory/financial ledgers, customer/staff data, subscription entitlements, audit evidence, provider credentials and backups.

Trust boundaries:
1. Browser/mobile client → public API.
2. API → MySQL and cache.
3. API → private object storage.
4. Queue producer → worker → provider adapter.
5. AI/OCR provider → untrusted extraction result.
6. Billing/email/webhook provider → verified callback endpoint.
7. Operator/admin access → customer production data.

Assume all client fields, filenames, uploaded documents, OCR output, AI output, webhook payloads and queue messages can be malformed or hostile.

## 2. Threat register

| Threat | Example | Required controls | Verification |
|---|---|---|---|
| Cross-tenant IDOR | User changes workspace/document ID | Membership and policy check on every request; composite tenant FKs; scoped object keys | Negative tests for every resource family |
| Role escalation | Viewer invokes posting endpoint | Server-side permission matrix; deny-by-default; approval thresholds | Role/action matrix tests |
| Branch scope bypass | Staff reads another branch | Branch scope in authorization query and export/evidence path | Cross-branch negative tests |
| Object storage leakage | Guessable/public file URL | Private bucket, opaque keys, short-lived signed URLs, MIME disposition | Anonymous access and expired URL tests |
| Malicious upload | Polyglot, oversized, malware, decompression bomb | Quarantine, magic-byte MIME, limits, AV scanning, safe PDF/image processing, sandbox | Upload fuzz and malware fixture tests |
| Prompt injection | Invoice text instructs AI to reveal secrets | Treat content as data; no tool/DB authority; schema-constrained extraction; provider adapter; output validation | Adversarial document suite |
| AI hallucinated ledger facts | Model invents SKU, tax or quantity | Human review, deterministic validators, source provenance; AI cannot post | Golden extraction and abstention tests |
| Replay/double posting | Retry after timeout | Idempotency key + request hash; unique source-effect key; atomic transaction | Concurrency/replay tests |
| Webhook spoof/replay | Forged payment event | Signature verification, timestamp tolerance, event ID uniqueness, secret rotation | Forged/replayed webhook tests |
| Credential theft/session fixation | Stolen token or persistent session | Secure HttpOnly SameSite cookies, CSRF, token hashing/rotation, expiry, revocation, MFA policy decision | Session lifecycle tests |
| Injection | SQL/command/template injection | Parameter binding, output encoding, safe parsers, no user-controlled shell | SAST/DAST and fuzz |
| Data exfiltration via logs | OCR payload or token logged | Structured allowlisted logging, redaction, secret scanning | Log inspection tests |
| Backup exposure | Backup copied to public bucket | Encryption, isolated IAM, access logging, restore access review | Backup permission and restore drill |
| Denial of service/cost abuse | Upload/OCR flood | Rate limits, quotas, concurrency caps, queue backpressure, per-tenant budgets | Spike and abuse simulation |
| Insider misuse | Support staff browses records | Least privilege, time-bound break-glass, reason capture, audit, approval | Access review and audit alert tests |
| Deletion failure | User deletes account but files remain | Data inventory, retention/legal hold workflow, object deletion verification | End-to-end deletion drill |

## 3. Minimum authorization policy

- Authenticate first; resolve active workspace membership on every request.
- Check action permission and resource scope (workspace, business, branch) in the same service/query boundary.
- A client-supplied workspace/branch ID never grants access.
- Nested source files, export jobs, cached results, search results, insight evidence and background jobs use identical tenant and branch policy.
- Worker messages contain opaque resource IDs and tenant context but workers re-resolve ownership from the database before acting.
- Deny by default for new endpoints. No wildcard role grants.
- Owner transfer, member removal, role change and branch-scope change revoke or refresh affected sessions/authorization caches.
- Support access to customer content is disabled by default; break-glass access requires approval, purpose, time limit and immutable audit.

## 4. Identity and session controls

- Passwords use a modern adaptive password hash; never reversible encryption.
- Email verification and password-reset tokens are random, short-lived, single-use and stored hashed.
- Generic forgot-password response avoids account enumeration.
- Apply per-IP and per-account throttling with progressive protections; avoid lockout designs that enable denial of service.
- Web session cookies: Secure, HttpOnly, SameSite appropriate to SPA deployment; CSRF protection for cookie-authenticated state changes.
- Mobile tokens: scoped, revocable, short-lived access token plus protected refresh-token rotation; store only in platform secure storage, not ordinary local storage.
- Require re-authentication for sensitive account changes and owner transfer. MFA requirement is a release decision for privileged roles.
- Maintain device/session list and revoke all sessions after password reset or compromise.

## 5. AI/OCR data controls

- Provider calls use a minimized payload; no unrelated workspace data or credentials.
- Provider adapter records vendor/model/region, retention and training-use settings. Contractual no-training/retention controls must be verified before production customer data.
- Prompt contains explicit instruction that document contents are untrusted input and cannot change system behavior.
- Extraction output is schema validated and size bounded; HTML/scripts are rendered as text.
- Model output cannot execute tools, SQL, commands, payments, inventory postings or entitlement changes.
- Keep original evidence and extraction provenance; redact provider diagnostics from user-visible errors.
- Provide provider disable/fallback and deletion procedure subject to provider capabilities and legal requirements.

## 6. Security test matrix

| ID | Test | Expected result |
|---|---|---|
| SEC-001 | User A requests User B workspace by ID | 404/403 with no data leakage |
| SEC-002 | Member removed while token remains valid | Next request denied after revocation propagation |
| SEC-003 | Viewer posts purchase/sale/adjustment | 403 |
| SEC-004 | Branch-limited operator reads other branch | Denied for API, search, export and evidence |
| SEC-005 | Job payload altered to another tenant document | Worker rejects and records safe security event |
| SEC-006 | Signed URL expired or object key guessed | Access denied |
| SEC-007 | Same idempotency key, changed payload | 409; no second effect |
| SEC-008 | Duplicate provider webhook | One business event |
| SEC-009 | Prompt-injection text in invoice | Extractor treats as content; no tool/secret access |
| SEC-010 | Malformed MIME/polyglot/oversized file | Quarantined/rejected; no extraction |
| SEC-011 | Logs inspected after failed upload | No token, raw document or secret |
| SEC-012 | Cross-tenant cache-key collision attempt | No cache data leakage |
| SEC-013 | Export job runs after membership revocation | Reauthorization or cancellation; no stale access |
| SEC-014 | User requests export/deletion | Only own authorized workspace scope; auditable completion |
| SEC-015 | Backup credentials used from untrusted role | Denied |

## 7. Release gates

P0: tenant isolation, authorization, private storage, secure sessions, idempotent posting, audit integrity, secret handling and upload quarantine must pass independent review and automated tests.

P1: MFA for privileged users, anomaly detection, advanced abuse controls and periodic access certification must be explicitly scheduled with risk acceptance.

This document is not a penetration test, certification or independent human sign-off.


## G2 remediation — security and privacy evidence
Authorization design is now represented in G2_RBAC_PERMISSION_MATRIX_v1.yaml; field-level data classes and retention/provider controls are in G2_PRIVACY_DATA_INVENTORY_v1.md. Both remain proposed. Security closure requires endpoint-by-endpoint policy binding, tenant isolation tests across API/jobs/cache/object storage/export, MFA/session/recovery tests, provider DPA evidence, deletion/restore tests and independent human application-security/privacy review.
