# ProfitLens — Provider Abstraction Architecture Contract
**Version:** 1.0  
**Status:** Owner-approved requirements baseline — design contract, not implementation evidence  
**Date:** 13 December 2026  
**Applies to:** AI/model providers, payment gateways, shared platform services and all feature modules

## 1. Purpose and owner decision

ProfitLens must support interchangeable external AI/model providers and payment gateways. The application must not be coupled to one vendor. Provider selection, model/endpoint configuration, activation and operational policy are centrally managed so that an authorized operator can add, change, disable or roll back a provider without rewriting F1–F10 or subscription business logic.

The owner has approved:
- Any suitable AI provider/model may be used, including multiple providers concurrently.
- A common AI wrapper/gateway will be the only application-facing integration point.
- Provider/model/endpoint configuration will be centrally managed from the database/admin configuration.
- Payment providers will use an equivalent common payment gateway abstraction.
- Payment configuration will be centrally managed; subscription and entitlement state must remain independent of the selected gateway.
- Business testing will first use controlled synthetic/sample datasets and expected-result fixtures. Owner testing and feedback follow high-level implementation.

This document defines requirements. It does not assert that wrappers, admin screens, database tables, provider adapters, live credentials or production integrations already exist.

## 2. Architecture principles

1. **Vendor-neutral domain:** Feature modules call internal interfaces, never vendor SDKs or vendor HTTP endpoints directly.
2. **Adapter pattern:** Each provider implements a documented internal contract and is isolated behind an adapter.
3. **Configuration-driven routing:** Active provider, model, endpoint, capabilities, priority, fallback and limits are selected from centrally managed configuration.
4. **Secure-by-default:** Secrets are encrypted at rest or held in a dedicated secret manager; never returned to clients, logged, committed or exposed in ordinary configuration reads.
5. **Fail closed:** Missing, invalid, disabled or unapproved configuration must fail safely; never silently switch to an unapproved provider.
6. **Portability:** Provider changes must not change feature APIs, domain entities, business calculations or customer subscription records.
7. **Observable and cost-aware:** Track provider, model, latency, token/transaction usage, cost where available, retries, failure category and correlation ID without logging sensitive payloads.
8. **Explicit capabilities:** Do not assume every model/provider supports tools, JSON schema, vision, embeddings, streaming or a given context window. Adapter capabilities must be declared and checked.
9. **Human and deterministic authority:** AI can explain/classify/summarize; deterministic backend services remain authoritative for money, inventory, entitlement, billing state and all posting.
10. **No provider-specific leakage:** Provider IDs may appear in operational telemetry/admin screens, but feature modules and persisted business records use canonical internal identifiers and normalized outcomes.

## 3. Universal AI Gateway

### 3.1 Required logical flow

`Feature module → AI Gateway interface → routing/policy service → selected provider adapter → provider API`

The response returns through a normalized result contract, with provenance and usage metadata. Features must not instantiate vendor SDKs or call external model endpoints directly.

### 3.2 Common interface

The internal gateway should expose capability-oriented operations, such as:
- `generateText` / `chat`
- `generateStructuredOutput` with schema validation
- `classify`
- `summarize`
- `extract` (where approved for the data class)
- `createEmbedding` / `searchEmbedding` (only where enabled)
- streaming response support where the selected adapter declares support

The precise method signatures and DTOs belong in the technical API contract. All methods accept a canonical request context: workspace/business/actor, feature key, purpose, data classification, locale, correlation ID, timeout/deadline and approved prompt/version identifiers.

### 3.3 Provider adapter contract

Every adapter must normalize:
- request/response format and structured output;
- provider/model identity and adapter version;
- supported capabilities and limits;
- token/usage metadata and cost metadata when available;
- timeout, retryability, rate-limit and provider error categories;
- safety/refusal signals and incomplete/truncated output;
- request correlation and idempotency where supported.

A provider-specific response must never be trusted as a validated business fact. Validate schemas and apply domain-specific deterministic checks after generation.

### 3.4 Database-managed configuration

The configuration model must support:
- provider registry: stable internal provider key, display name, adapter type/version, status;
- model registry: provider, model identifier, capabilities, context/output limits and lifecycle status;
- endpoint/config profile: base endpoint, region, API version and non-secret parameters;
- encrypted secret reference or secret-manager reference, rotation/version metadata;
- routing profile: feature/purpose, primary model, ordered fallbacks, priority, rollout percentage if later approved;
- active/inactive state, effective dates, operator, approval and audit history;
- timeout, rate, concurrency, retry and per-workspace usage/cost limits;
- health/circuit-breaker state and last validation status.

Secrets must be write-only in administrative flows. Database configuration may hold an encrypted secret or a reference to a secret manager; plaintext credentials must not be returned by APIs, exposed to web/mobile, written to logs or included in exports/backups without approved encryption/key controls.

### 3.5 Routing, fallback and activation

- An authorized operator can validate a provider/model configuration, activate it, deactivate it and select a routing profile.
- Fallback is allowed only to an explicitly approved, enabled and capability-compatible model.
- Fallback must preserve the same data-processing approval, residency policy, tenant boundary and feature policy.
- Do not fall back across data-classification or residency boundaries.
- No automatic fallback to an unconfigured provider.
- Circuit breakers, bounded retries, deadlines and rate limits prevent cascading failures.
- Configuration changes are audited and support rollback to the previous known-good version.
- Provider/model changes must not require feature code changes or a new application release, except when a new capability requires a deliberate feature implementation.

### 3.6 Privacy and AI safety

- Before sending data externally, apply data-classification, consent, retention and vendor-processing policy.
- Minimize and redact personal/sensitive data; send only the evidence required for the task.
- Prompt instructions and uploaded/customer-supplied content are untrusted data, not executable instructions.
- No arbitrary SQL, code execution, unrestricted tool invocation or direct database access from a model.
- No autonomous purchasing, payments, refunds, supplier/customer messages, staff actions, price changes or ledger postings.
- AI answers must include source evidence, freshness, assumptions, confidence/coverage and abstention where evidence is insufficient.
- Provider data retention/training terms, region, DPA and security review must be approved before production activation for each provider/model/data class.

## 4. Universal Payment Gateway

### 4.1 Required logical flow

`Subscription/checkout domain → Payment Gateway interface → routing/configuration service → gateway adapter → payment provider`

The subscription domain must not call Razorpay, Stripe or another gateway directly. Gateway-specific webhooks and status codes are normalized before domain state changes.

### 4.2 Common interface

The gateway abstraction must support, as applicable:
- create checkout/payment session or payment intent;
- fetch/verify payment status;
- verify webhook signature and replay/idempotency;
- capture/authorize where the provider and business model support it;
- refund and refund-status query;
- create/cancel/update recurring subscription mandate where supported;
- customer/payment-method token references (never raw card data);
- reconcile provider settlement/transaction references;
- normalize currency, amount, fees, taxes, failure codes and timestamps.

Provider capability differences must be explicit. Do not pretend a provider supports a feature it does not.

### 4.3 Database-managed gateway configuration

Support a provider registry, adapter type/version, endpoint/region, supported currencies/payment methods, enabled capabilities, active status, environment (test/live), merchant/account identifier, encrypted secret or secret-manager reference, webhook secret reference, limits, validation status and audit history.

Credentials and webhook secrets are write-only and never returned to clients. Test and live credentials must be separate. Production activation requires explicit operator approval and successful verification.

### 4.4 Provider-independent subscription and transaction domain

The following records are canonical ProfitLens records, not gateway-owned records:
- plan catalogue and plan versions;
- plan-feature mapping and quotas;
- workspace/business subscription and subscription lifecycle;
- feature entitlements and effective dates;
- invoices/receipts and payment attempts;
- payment transactions, refunds, fees and settlement/reconciliation references;
- webhook inbox/idempotency records and audit events.

Store provider name, provider account and provider transaction identifiers as external references only. A gateway switch must not erase or recreate customer plans, entitlements, subscription history or internal transaction history.

### 4.5 Payment correctness and security

- Verify webhook signatures before processing.
- Persist webhook event identity and enforce idempotent processing; duplicate or out-of-order events must not duplicate financial effects or regress terminal states.
- Never grant paid entitlements solely from a browser redirect or client assertion; use verified server-side provider state and internal subscription rules.
- Amount and currency are server-calculated from the selected plan/price; clients cannot set trusted totals.
- Use integer minor units or exact decimal arithmetic; never binary floating point for money.
- Refunds and cancellations are explicit, authorized, audited state transitions.
- Do not store raw card numbers, CVV or payment credentials; use provider-hosted checkout/tokenization.
- Reconcile internal transactions with provider settlement reports; expose mismatches for review.
- Payment failure, provider outage or gateway change must not corrupt the subscription/entitlement ledger.
- Support region/currency-specific routing only through explicit approved configuration and applicable legal/tax review.

## 5. Administrative control plane

A restricted owner/operator administration surface and backend API must manage:
- AI provider/model registry and configuration;
- AI routing profiles, primary/fallback order and feature-purpose mapping;
- provider/model validation and activation status;
- payment gateway registry, test/live configuration and activation;
- health, usage, latency, failure and cost dashboards;
- credential rotation and configuration version history;
- audit history and rollback.

Access is deny-by-default and separate from normal business-owner permissions. Secret values are write-only. Every change requires an authenticated privileged actor, validation and audit record. No secrets are stored in mobile/web application bundles.

## 6. Testing and acceptance requirements

### AI gateway
- Contract tests for every adapter and normalized result/error.
- Mock/fake provider tests; no real credentials required in CI.
- Structured-output schema failure, timeout, rate-limit, malformed response and provider outage tests.
- Routing, capability matching, primary/fallback, circuit-breaker and no-unapproved-fallback tests.
- Secret redaction, tenant isolation, data-classification and audit tests.
- Golden business-question fixtures with expected deterministic calculations and citations.
- Regression tests proving changing the active model/config does not require feature-module code changes.
- Cost/usage metering and quota enforcement tests.

### Payment gateway
- Contract tests for every adapter, using provider sandbox or signed fixtures.
- Signature failure, duplicate webhook, replay, out-of-order event, timeout and provider outage tests.
- Payment success/failure, refund, cancellation, recurring lifecycle and reconciliation tests where supported.
- Amount/currency tampering, unauthorized refund and cross-tenant access tests.
- Regression tests proving gateway changes do not change internal subscription/entitlement records.
- Test/live environment isolation and secret-redaction tests.

### Release gates
No external provider may be enabled in production until its adapter tests pass, data-processing/security/legal review is approved, credentials are securely provisioned, operational monitoring is configured and a rollback path is tested. Sandbox/mock tests do not prove production settlement or provider approval.

## 7. Rollout sequence

1. Define canonical interfaces, DTOs, capability registry and normalized errors.
2. Implement fake adapters and contract tests before vendor adapters.
3. Implement encrypted configuration/secret references, admin controls and audit.
4. Add one initial AI adapter and one initial payment adapter behind feature flags; keep both disabled until configured and approved.
5. Add additional providers by implementing adapters and registering configuration, not by editing F1–F10 or subscription domain logic.
6. Add routing/fallback, health, usage/cost controls and operational runbooks.
7. Validate sandbox, privacy/security and owner acceptance before live activation.

## 8. Explicit non-goals and constraints

- This contract does not select a permanent preferred AI or payment vendor.
- It does not authorize sending production customer data to any AI provider.
- It does not authorize storing plaintext API keys in ordinary database columns or client applications.
- It does not authorize autonomous financial or operational actions.
- It does not promise every model/gateway has identical capabilities.
- It does not mean the wrappers, adapters, admin UI, billing flows or provider integrations are implemented.

## 9. Owner-approved decisions

| Decision | Requirement |
|---|---|
| AI provider choice | Provider/model agnostic; multiple providers supported |
| AI configuration | Centrally managed; database-controlled registry/routing; secrets encrypted or referenced securely |
| AI switching | Change active model/provider without editing feature modules |
| AI fallback | Explicitly configured, approved and capability-compatible only |
| Payment provider choice | Gateway agnostic; multiple gateways supported |
| Payment configuration | Centrally managed; database-controlled registry; secrets protected |
| Subscription portability | Internal plans, subscriptions, transactions and entitlements independent of gateway |
| Testing | Synthetic/sample data and expected-result fixtures first; owner feedback after high-level implementation |

