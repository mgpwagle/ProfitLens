# Table Business Object and Feature Business Object Architecture

## Mandatory dependency direction

Every persisted database table has exactly one table-level Business Object (Table BO).
Every independently entitled feature has exactly one Feature BO.

The only permitted call chain is:

```
API Route
  -> API Controller
      -> Feature BO (or Platform BO for shared platform endpoints)
          -> Table BO(s)
              -> Repository
                  -> MySQL
```

A feature BO must not call a repository, Eloquent model, query builder, or DB facade directly. A table BO must not issue SQL or use DB/Eloquent directly; it delegates persistence to its one repository. Controllers must not contain business rules or persistence logic.

## One-to-one ownership rules

1. Each physical table is registered once in the Table BO catalogue and has one canonical Table BO.
2. Each Table BO has one canonical repository responsible for that table. A repository may expose multiple query methods, but it must not own another table's persistence.
3. Each feature key (F1, F2, ...) has one Feature BO. That BO coordinates the Table BOs required by that feature.
4. Shared tables (users, workspaces, businesses, audit, files, entitlements, etc.) have platform Table BOs. Feature BOs may use those shared Table BOs through an explicit shared-domain interface; they must not duplicate table ownership.
5. Cross-feature workflows must call an application-level workflow/feature BO contract, never another feature's repository.
6. Read models and reporting projections must be explicitly registered as read-only Table BOs or query BOs; they do not silently bypass the chain.

## Responsibilities

### Repository
- Owns table-specific SQL/query construction and persistence.
- Enforces the table's key shape and tenant-scope strategy.
- Does not contain business policy, feature entitlement checks, or HTTP concerns.
- Uses explicit scope strategies: workspace-scoped, business-scoped, user/global, or immutable/system. Do not assume every table has `id` and `workspace_id`.

### Table BO
- Represents the table's domain-facing operations and validates table-level invariants.
- Calls exactly its corresponding repository.
- Does not call other Table BOs, feature BOs, controllers, or HTTP classes.
- Exposes typed methods/DTOs rather than leaking query builders.

### Feature BO
- Is the single application/business entry point for its feature.
- Coordinates one or more Table BOs, domain services and policy checks.
- Applies feature entitlement, workspace/business access, and feature business rules.
- Is the only BO layer called by that feature's controllers.
- Does not know table names or execute persistence queries.

### Controller
- Parses/validates HTTP input, invokes the feature BO, and maps results to HTTP responses.
- Does not access repositories, DB facade, query builder, or Eloquent persistence.

## Required catalogue and acceptance checks

For every migration-created table, maintain a mapping row containing:
- table name and owning domain/feature;
- exactly one Table BO class;
- exactly one Repository class;
- primary key and tenant-scope strategy;
- owning migration(s);
- read/write capability and lifecycle notes.

For every feature, maintain:
- feature key and exactly one Feature BO;
- list of Table BO dependencies;
- controller/action -> Feature BO operation mapping;
- entitlement and workspace authorization boundary;
- tests for the feature with all other paid features disabled.

CI must fail for:
- a migration-created table without exactly one Table BO and repository mapping;
- duplicate Table BO or repository ownership;
- a Feature BO calling a repository/DB/Eloquent directly;
- a Table BO bypassing its repository or accessing another table;
- a feature controller bypassing its Feature BO;
- tenant-scoped operations without required scope;
- unregistered tables introduced by a new migration.

## Migration strategy

Migrate domain by domain, preserving current API contracts:
1. Inventory all tables from the complete migration chain.
2. Generate and review the authoritative table-to-Table-BO-to-Repository catalogue.
3. Implement repositories and Table BOs using each table's real key and tenant model.
4. Implement one Feature BO per feature, coordinating only its mapped Table BOs.
5. Move every controller action to the corresponding Feature BO.
6. Add architecture/static checks, unit tests, tenant-isolation tests, and API regression tests.
7. Remove legacy direct persistence access only after equivalent tests pass.

Do not create generic table BOs that assume every table has `id` and `workspace_id`; identity, queue, audit, pivot, and global tables have different keys and scope. Do not claim the mapping is complete until CI verifies the full migration-derived catalogue.
