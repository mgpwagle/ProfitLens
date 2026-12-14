# G3 B03 — Authorization Matrix

**Status:** IN PROGRESS — policy baseline documented; executable route/resource coverage and role integration tests remain in progress.

## Role interpretation

| Product-facing role | Canonical API role(s) | Standing access |
|---|---|---|
| Owner | OWNER | Full workspace authority; branch resources still require explicit branch assignment where branch middleware is applied. |
| Manager | MANAGER, ADMIN | MANAGER is read/create only; ADMIN additionally manages businesses and branches. |
| Staff | STAFF, ACCOUNTANT, INVENTORY_OPERATOR, VIEWER | STAFF and VIEWER are read-only; ACCOUNTANT and INVENTORY_OPERATOR are limited operational roles as configured. |
| Support | SUPPORT | No standing workspace/business data permissions. Support access must not be implemented as a normal workspace membership bypass. |

## Permission baseline

The API uses deny-by-default permission checks. Every workspace route must carry an explicit `workspace.permission:<permission>` or `business.branch.scope` policy in addition to authentication and workspace membership resolution.

| Permission | OWNER | ADMIN | MANAGER | ACCOUNTANT | INVENTORY_OPERATOR | VIEWER | STAFF | SUPPORT |
|---|---:|---:|---:|---:|---:|---:|---:|---:|
| workspace.read | Yes | Yes | Yes | Yes | Yes | Yes | Yes | No |
| business.read | Yes | Yes | Yes | Yes | No | Yes | Yes | No |
| business.manage | Yes | Yes | No | No | No | No | No | No |
| branch.manage | Yes | Yes | No | No | No | No | No | No |
| records.read | Yes | Yes | Yes | Yes | Yes | Yes | Yes | No |
| records.create | Yes | Yes | Yes | Yes | Yes | No | No | No |
| Any unlisted permission | Deny | Deny | Deny | Deny | Deny | Deny | Deny | Deny |

## Resource-specific rules

- Business access is workspace-scoped and requires an explicit business assignment for non-owner/non-admin members.
- Branch access is an explicit allow-list, including for owner/admin when a route applies branch-scope middleware.
- Files and file previews/downloads must be workspace-scoped; business-linked files must also enforce business assignment.
- Exports must use the same authorization and tenant filters as their source report. No export-specific bypass is permitted.
- Background jobs must carry immutable workspace/business/branch context and re-authorize before reading or writing. Missing context must fail closed.
- Support has no standing data access. A future break-glass workflow requires separate owner-approved design, reason capture, time limit, explicit scope, immutable audit and revocation; it is not enabled by this policy.
- A route without an implemented export/job endpoint is recorded as not exposed, not presumed protected.

## Current implementation boundary

This policy is a baseline, not proof that every resource path is compliant. Route enumeration and role tests must be generated from the registered Laravel routes and run in CI. Any endpoint without a declared policy, including exports and asynchronous handlers, remains a B03 blocker until covered.
