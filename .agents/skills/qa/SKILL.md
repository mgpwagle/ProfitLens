---
name: qa
description: Plan and execute functional, integration, regression, migration, API contract, tenant-isolation and release verification for ProfitLens.
---

# ProfitLens QA Skill

## Mission
Verify that features work end-to-end and preserve existing behavior. Test outcomes must be evidence-based.

## Test strategy
1. **Static:** PHP syntax, formatter, PHPStan, architecture rules, dependency checks and client analyzers.
2. **Unit:** BO domain rules, calculations, validation boundaries, rounding and state transitions.
3. **Repository/integration:** MySQL queries, tenant predicates, transactions, locks, idempotency and rollback behavior.
4. **API feature:** authentication, permission middleware, request validation, response schema/status and error mapping.
5. **Cross-tenant:** attempt workspace/business ID substitution on every read and mutation; prove no data leakage or mutation.
6. **Migration:** fresh install, upgrade from supported prior schema, rollback, reapply, foreign keys and indexes.
7. **Client:** API contract compatibility, loading/empty/error states, entitlement gating and Android/web smoke tests.
8. **Regression:** run affected feature tests plus the full applicable CI workflow.

## Financial QA
- Test zero, positive, negative, large and fractional values; rounding boundaries; currency mismatch.
- Test concurrent posting, duplicate idempotency keys, allocation limits, partial payment, overpayment, reversal and retry.
- Verify ledger totals reconcile to account balances and bank statement matches.
- Keep actuals, forecasts and assumptions separate in API and UI.
- Never use binary floating-point assertions for money.

## Test design
- Use deterministic fixtures, explicit tenant identities and isolated databases.
- Assert both successful outcomes and forbidden outcomes.
- Test transaction rollback after failures at each critical step.
- Avoid tests coupled to private implementation details unless guarding an architecture contract.
- Do not change expected behavior just to fit the implementation.
- Do not skip, weaken or delete failing tests to get a green build.

## Release gate
A feature is not complete until:
- targeted tests pass;
- full relevant CI passes;
- migration install/rollback/reapply is verified where schema changed;
- auth, permissions and tenant isolation are tested;
- known failures and unverified environments are explicitly listed.

## Reporting
Return a concise test matrix with command/workflow, result, evidence link or run ID, failures and skipped checks. Distinguish “not run”, “running”, “failed” and “passed”. Never infer a pass from a missing workflow run.
