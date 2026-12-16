# API Documentation

The Laravel API is the authoritative runtime contract.

- [API endpoint and boundary review — 16 December 2026](API_ENDPOINT_REVIEW_2026-12-16.md): current route inventory, middleware boundaries, review findings and acceptance checklist.
- [API conventions v1](API_CONVENTIONS_v1.md): response envelopes, status codes, authentication and tenant context.

**OpenAPI status:** `docs/architecture/openapi-v1.yaml` remains a G2 draft and is not yet synchronized with the registered Laravel routes. Do not generate clients from it until the API endpoint review checklist records that it has been reconciled.

Keep versioned endpoint contracts and examples aligned with `services/api/routes/api.php` and the controller-level business/tenant checks.
