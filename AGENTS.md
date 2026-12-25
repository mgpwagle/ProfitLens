# ProfitLens Repository Agent Instructions

## Project principles
- Build a secure, low-operations-cost, multi-tenant small-business analytics product.
- Backend uses PHP/Laravel conventions and MySQL; clients include Android and web.
- Preserve independently purchasable feature boundaries and existing API contracts.
- Keep changes focused; avoid speculative abstractions and unnecessary documentation.

## Architecture contract
Use Controller → HTTP Workflow Handler → Feature Business Object → Dedicated Repository → MySQL.

- Controllers are thin.
- Workflow handlers own request validation, auth context and HTTP mapping.
- Business Objects own domain rules only; no HTTP, DB facade, Eloquent, query builder, SQL or transactions.
- Repositories own SQL, tenant scoping, joins, locks and transactions.
- Scope every tenant-owned operation by authorized workspace and business.
- Use decimal-safe money arithmetic and transactional, idempotent financial posting/reversal.

## Skill activation
Use the relevant skill in `.agents/skills/` whenever the task matches:
- `architect`: architecture, design, schema ownership, scalability or layer-boundary changes.
- `security`: defensive security review, auth, authorization, privacy, uploads or hardening.
- `qa`: test planning, regression, migration checks, release gates or CI verification.
- `ethical-hacker`: authorized red-team assessment of ProfitLens-owned code and environments only.

For cross-cutting feature work, combine architect + security + QA. Add ethical-hacker review for security-sensitive features or when explicitly requested.

## Change discipline
1. Inspect existing implementation, routes, middleware, migrations, tests and mappings before editing.
2. Preserve backward compatibility unless an explicit API/schema change is approved.
3. Add regression tests for defects and tenant-isolation risks.
4. Never weaken or delete tests to make CI pass.
5. Do not claim tests, security checks, migrations or CI passed unless execution evidence exists.
6. Report changed files, commit SHA, test status and remaining risks.
7. Owner preference: commit directly to `main`; do not create pull requests unless explicitly requested.
