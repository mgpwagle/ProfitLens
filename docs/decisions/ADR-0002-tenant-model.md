# ADR-0002: Workspace-scoped multi-tenancy

Status: Proposed; owner confirmation required for workspace/business cardinality.
Date: 7 December 2026

## Context
A person may manage multiple businesses and a business may have multiple staff and branches. Cross-tenant leakage is a critical risk.

## Decision
Use workspace as primary tenant/security boundary. Users join workspaces through memberships and roles. A workspace may contain one or more business profiles; businesses contain branches. Tenant-owned records, jobs, cache keys and object storage are tenant-scoped. API resolves membership on every request. Composite constraints and negative authorization tests prevent cross-workspace references.

## Consequences
Supports shared users and multiple workspaces, but branch reporting requires explicit scope. Separate database per tenant is deferred until scale or regulatory requirements justify it.
