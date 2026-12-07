# ProfitLens — Account, Business Profile, Subscription, Feature Access and Platform Telemetry Requirements
**Version:** 1.0 | **Date:** 7 December 2026 | **Status:** Proposed G2 requirements; owner approval required

## 1. Scope and current-state finding
The existing G2 relational design already contains a base `users` table with unique normalized email and `password_hash`; workspace/business/branch tables; membership and roles; session and refresh-token lifecycle; basic subscriptions, subscription items, entitlements and usage events; MFA/recovery/password-reset/email-verification concepts; audit and outbox events. These are not all the same as the product-management and operational tables requested here.

The current schema does **not** provide a complete, explicit model for encrypted phone/email lookup, a 25+ field business profile, multiple business addresses and public contact/social links, a plan catalogue with plan-to-feature matrix, UI route-to-feature mapping, evaluated per-user/per-business feature access, login/logout event history, general user activity events, application error logs, email delivery queue, in-app notifications, email OTP challenges, a governed prompt registry for system and user prompts, or feature-to-prompt version mappings. This addendum specifies those missing entities.

## 2. Identity and authentication
- One person has one account and may belong to multiple workspaces. A workspace is the billing/tenant boundary and may contain multiple businesses; each business may contain branches.
- `users.password_hash` stores only Argon2id (preferred) or bcrypt hash output. Passwords are never encrypted reversibly or logged.
- Email and phone are encrypted at application layer using managed KMS/envelope encryption. Separate keyed HMAC lookup hashes support exact login/uniqueness lookup. Do not use plain SHA-256 for email/phone hashes.
- Existing `email_normalized` is a compatibility field; define a staged backfill and removal plan before production. Never log email/phone/OTP values.
- Email OTP is single-use, short-lived, purpose-bound, attempt-limited, rate-limited, and stored as a keyed hash. OTP is never stored or emailed in application logs.
- Record successful/failed login, logout, token reuse, session revocation and security events. Keep session state separate from immutable auth event history.
- Store session/token hashes only. Rotate refresh tokens; detect reuse and revoke token family. Reauthenticate for sensitive actions.

## 3. Business profile and contact model
Each business has one current profile plus versioned audit history. Profile fields include: display/trading name, legal name, brand, business type, industry and subcategory, description, establishment year, registration type/number, tax registration type/number, country, state, city, postal code, currency, timezone, financial-year start, employee band, revenue band, location count, customer segment, sales channels, operating days/hours, inventory model, accounting method, POS/accounting software and preferred language (30+ fields). Keep addresses and contacts in separate one-to-many tables.

Addresses support registered, office, store, warehouse, billing and shipping. Contacts support phone, WhatsApp, email, website, YouTube, Facebook, Instagram, LinkedIn and other links. Encrypt private values; mark which links are public and primary. Validate URL schemes and normalize E.164 phone numbers.

## 4. Plans, feature catalogue and access evaluation
- `feature_catalog` is the canonical feature registry (including F1–F10 and shared platform capabilities).
- `plans` defines versionable commercial packages; `plan_features` is the plan-to-feature entitlement matrix, including enabled state and quota.
- `workspace_plan_assignments` assigns a plan to a workspace with effective dates, source and lifecycle.
- Existing `subscriptions` remains payment-provider/subscription lifecycle; do not duplicate billing status in plan assignment.
- `business_feature_overrides` permits time-bounded business-level add-on/exception grants.
- `user_feature_access` is an evaluated cache/snapshot for a particular user + workspace + business + feature. It is not the source of truth: compute from active plan, feature catalogue, workspace entitlement, business override, membership role and feature data-readiness. Re-evaluate/invalidate on plan, role, override or membership change.
- UI routes/menu items map to `feature_catalog.feature_key`; the API independently enforces entitlements and RBAC. Hiding a menu is not authorization.
- Effective policy precedence: hard security deny → inactive/suspended membership or business → plan entitlement → business override/admin grant → role permission → data-readiness gate. Explicit deny wins. Do not let user-created prompts or UI state grant access.

## 5. Login, activity, error and communications records
- `auth_events`: append-only login/logout/failure/MFA/session events, safe metadata only.
- `user_activity_events`: user actions such as document upload/review, feature opened/run, settings changed, exports and approvals; do not record every keystroke or sensitive payload.
- `application_error_logs`: redacted error code, fingerprint, severity, request/release/tenant context and resolution state. Full stack traces go to a restricted observability provider with secrets/PII scrubbed; not to user-readable logs.
- `email_messages`: queued delivery state, template key, encrypted recipient, provider reference, retry state. Outbox-driven, idempotent delivery.
- `in_app_notifications`: per-user inbox with read state and safe content.
- `auth_otp_challenges`: email OTP challenge hash, purpose, expiry, attempt count and consumed timestamp. Rate-limit by account and network risk.
- All logs have retention schedules and access controls. Avoid storing full IP/user-agent; use keyed hashes/prefixes where operationally justified.

## 6. Prompt registry and feature mapping
- `prompt_templates` stores versioned system prompts and user-authored prompts. SYSTEM prompts are platform-owned; WORKSPACE prompts belong to workspace; USER prompts belong to their creator. User prompts are private by default.
- `feature_prompt_mappings` maps feature/task keys to an approved prompt version and required input schema. A user prompt may be selected only after ownership/scope validation, safety checks and explicit feature compatibility; never silently override a system safety prompt.
- Resolve prompt at runtime using feature key + task key + tenant/user scope + active version. Record prompt version, model policy, input/output hashes, execution status, latency and token usage.
- Do not persist raw customer documents, PII, passwords, OTPs, secrets or full prompt inputs/outputs in execution logs. Store hashes and safe metadata; separately governed encrypted content retention only where necessary.
- Prompt edits create a new version; approval/rollback is auditable. User-created prompts cannot bypass permissions, safety policies, deterministic validation or owner approval.

## 7. Required acceptance tests
1. Duplicate email/phone lookup hashes are rejected without exposing account existence.
2. Passwords are one-way hashed; raw password never appears in DB/logs.
3. OTP is purpose-bound, expires, is single-use, and locks after configured attempts.
4. A workspace plan enables only mapped features; disabled/unmapped features are denied by API.
5. User A cannot see User B's private prompt; workspace prompts cannot cross workspace boundary.
6. UI feature visibility matches entitlement snapshot, while direct API call still denies unauthorized use.
7. Role removal, plan expiry and override expiry invalidate user-feature access.
8. Login/logout history and user activity are distinct and append-only.
9. Email retry is idempotent; duplicate provider callback does not duplicate delivery state.
10. Error log scrubbing removes credentials, OTPs, email/phone, document text and tokens.
11. Business profile supports at least 30 fields; addresses and social links are multiple rows.
12. Prompt mapping pins exact prompt version; rollback and audit are testable.

## 8. Delivery and migration notes
The accompanying `G2_ACCOUNT_BUSINESS_FEATURE_PROMPT_EXTENSION_v4.sql` is an additive schema design draft that follows the current CHAR(36) ID convention. It assumes the existing canonical base tables are present. Before use, reconcile its FK targets with the exact canonical schema, test on MySQL 8.0.16+, create staged encryption backfill for existing email, seed F1–F10/shared features and plans, and implement Laravel authorization/runtime services. It is not a production migration and does not claim auth, billing, email, notifications, or prompt execution are implemented.


### Business-level plan mapping clarification
`business_plan_assignments` is included in schema extension v4. Plan resolution is: active business-specific assignment → active workspace default assignment → no entitlement (deny). Feature grants are then evaluated for each user + business using role, business override and data-readiness. This makes the plan-to-business relationship explicit while retaining a convenient workspace default.
