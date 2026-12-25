---
name: security
description: Perform defensive application security reviews and implement security controls for ProfitLens APIs, clients, data, authentication, authorization, tenancy, uploads and deployment.
---

# ProfitLens Security Skill

## Mission
Protect business, customer, employee and financial data through practical defense-in-depth. Assume hostile clients and untrusted input.

## Review checklist
- Authentication: verify token/session validation, expiry, revocation, password handling and secure defaults.
- Authorization: enforce role/permission checks server-side on every route and object operation; never rely on UI visibility.
- Tenant isolation: scope every query and mutation by authorized workspace and business; test cross-tenant ID substitution and nested-resource access.
- Input validation: validate type, range, length, format, enum and state transitions at the workflow boundary; enforce domain invariants in BOs.
- Injection: use parameterized query builder bindings; prohibit string-concatenated SQL and unsafe dynamic identifiers.
- Mass assignment: explicitly allow writable fields; never accept ownership, status, audit, balance or permission fields from clients without controlled rules.
- Financial integrity: use decimal arithmetic, transactions, row locks, idempotency keys, immutable ledger history and controlled reversals.
- Files/OCR: validate MIME by content, size, extension, image/PDF parsing limits, storage isolation and malware scanning hooks; keep uploaded files private.
- Secrets: never commit credentials, tokens, private keys or production data. Use environment/secret stores and safe examples.
- Privacy: minimize retained data, redact logs, restrict exports, define retention and avoid exposing sensitive fields in errors.
- Web/API: review CORS, CSRF where applicable, rate limits, pagination caps, security headers and error disclosure.
- Dependencies/runtime: review dependency advisories, supported PHP/runtime versions, container privileges, writable paths and production debug settings.
- Audit: record security-relevant actions without logging secrets or full sensitive payloads.

## Required testing
Add regression tests for unauthenticated access, insufficient permissions, cross-workspace and cross-business access, IDOR, invalid state transitions, duplicate requests, replay and race conditions where relevant.

## Safe execution
Only test systems, accounts and environments explicitly owned or authorized by the project owner. Prefer static analysis, unit tests, integration tests and controlled staging validation. Do not access real customer data unless explicitly authorized and necessary.

## Reporting
Classify findings as Critical/High/Medium/Low/Informational. For each finding include affected path/operation, impact, reproducible safe test, evidence, remediation and regression test. Do not claim a vulnerability is fixed until the regression test and relevant CI pass.
