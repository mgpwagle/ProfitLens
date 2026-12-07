# ProfitLens API conventions v1

**Status:** Initial platform contract. Extend and version before the first feature API is released.

## Base URL and versioning

All application endpoints are under `/api/v1`. Health endpoints are:
- `GET /api/v1/health/live` — process liveness only.
- `GET /api/v1/health/ready` — dependency readiness.

Do not treat a live response as proof that the database, queue, storage or downstream providers are ready.

## Success envelope

Successful resource responses use a top-level `data` property:

```json
{
  "data": {
    "id": "resource-id"
  }
}
```

Collections return `data` as an array. Future paginated collections must use `data` plus `meta.pagination`; do not silently change existing response shapes.

## Error envelope

API errors use a top-level `error` object:

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "One or more fields need attention.",
    "details": {
      "email": ["The email field is required."]
    }
  }
}
```

The `details` property is optional and is reserved for safe field-level validation information. Never return stack traces, SQL, internal hostnames, secrets, raw tokens or provider payloads.

Initial codes include `VALIDATION_FAILED`, `UNAUTHENTICATED`, `FORBIDDEN`, `NOT_FOUND`, `CONFLICT`, `PAYLOAD_TOO_LARGE`, `UNSUPPORTED_MEDIA_TYPE`, `RATE_LIMITED` and `INTERNAL_ERROR`.

## HTTP status conventions

- 200: successful read/update.
- 201: resource created.
- 202: accepted asynchronous work (when introduced).
- 204: successful operation with no response body (only where explicitly documented).
- 400: malformed request or missing required context.
- 401: missing, invalid, expired or revoked authentication.
- 403: authenticated but not authorized, including locked feature.
- 404: resource absent or intentionally concealed by access policy.
- 409: state conflict or idempotency conflict.
- 413: payload exceeds the configured limit.
- 415: unsupported media type.
- 422: structurally valid request with invalid fields or business validation.
- 429: rate limit exceeded.
- 5xx: unexpected server/dependency failure; response is generic.

## Client session handling

- Web client keeps the bearer token in memory only; it is not written to localStorage or sessionStorage. A full page reload requires sign-in again. Production browser auth should move behind a same-origin backend-for-frontend and Secure, HttpOnly, SameSite cookies before public launch.
- Android client stores the opaque bearer token with `flutter_secure_storage` and clears it on logout or a 401 response.
- The current API does not issue refresh tokens. Clients must not invent refresh behavior; an expired/revoked session requires a fresh login.
- Both clients can list active sessions and request per-session revocation. Do not log or expose bearer tokens.

## Tenant context

Protected workspace routes require a bearer session and the `X-Workspace-ID` header. Workspace membership is resolved server-side. Never trust a workspace, business, branch, role or entitlement supplied only in a request body or client state.

## Feature entitlements

The API uses a server-side entitlement service and fail-closed behavior. Unknown features and missing, disabled or expired workspace entitlements are denied. The current manual entitlement record is a platform foundation only; plan names, pricing, quotas and automatic subscription-to-entitlement mapping remain blocked on product/commercial approval. Do not create billing assumptions or grant features based on client-side UI state.

Feature routes must compose workspace resolution with `feature:<feature_key>` middleware. The status endpoint `GET /api/v1/workspace/features/{featureKey}` reports access but does not itself grant access.

## Compatibility

Breaking changes require a new API version or a documented migration window. Keep response contract tests for validation, authorization, missing resources and conflict cases.
