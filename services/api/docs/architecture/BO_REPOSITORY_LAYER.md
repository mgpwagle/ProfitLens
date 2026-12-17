# Business Object and Repository Layer
## Request flow
Route -> API Controller -> Business Object -> Repository -> MySQL.
- Controllers own HTTP concerns: request validation, authentication context, status codes and response envelopes.
- Business Objects (BOs) own use-case rules, orchestration and domain transaction boundaries. They must not depend on HTTP Request objects.
- Repositories own persistence and enforce workspace/tenant scope on every tenant-owned read/write.
- Use aggregate repositories (Product, Sales, Purchasing, CashFlow, CustomerRetention, EmployeeProductivity), not one meaningless class per table.
- Shared audit, entitlement, outbox and storage services may be injected; paid-feature BOs must remain independently operable.
## Initial vertical slice
ProductRepository maps the products table. ProductBusinessObject is the use-case boundary. ProductController is the HTTP adapter. Existing controllers are not considered migrated merely because this foundation exists.
## Completion criteria
1. Every API action maps to a BO and repository.
2. Every migration-created table maps to an aggregate repository/BO or is explicitly classified as shared infrastructure.
3. Migrated controllers contain no direct DB/Eloquent persistence.
4. Tenant-isolation, authorization, validation, transaction, entitlement and endpoint regression tests pass.
5. Container resolution and full API CI pass.