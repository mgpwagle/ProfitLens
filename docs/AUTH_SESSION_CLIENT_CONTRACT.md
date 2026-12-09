# Authentication Session Client Contract

**Status:** API contract for future web and Android clients. This document does not claim that either client has implemented the behavior.

## Server policy

- A login creates an opaque bearer session. The API returns `expires_at` (30-day absolute expiry).
- Sessions are also subject to a 7-day idle timeout. Authenticated requests refresh `last_used_at` at most once every five minutes.
- An idle or absolutely expired session is rejected with HTTP 401 and error code `UNAUTHENTICATED`; an idle session is revoked server-side.
- Logout revokes the current session.
- Password reset revokes all active sessions for that account.
- `POST /api/v1/auth/sessions/revoke-others` revokes all other active sessions but preserves the calling session.
- `GET /api/v1/auth/sessions` lists active sessions. `DELETE /api/v1/auth/sessions/{sessionId}` revokes one session belonging to the authenticated user.

## Required client behavior

1. Store bearer tokens only in platform-appropriate secure storage. Do not put tokens in URLs, analytics, crash reports, logs, or ordinary preferences.
2. On HTTP 401 with `UNAUTHENTICATED`, clear the stored token and selected workspace context, stop authenticated retries, and send the user to sign-in. Do not silently loop/replay the failed request.
3. Treat `expires_at` as an absolute upper bound, not as proof that the session is still valid; the server's idle timeout can expire it earlier.
4. On explicit logout, call the logout endpoint when possible, then clear local credentials regardless of network outcome.
5. After password reset, clear local credentials and require sign-in again because all sessions have been revoked.
6. Present session listing and revoke controls only after the client has a valid authenticated session. Refresh the list after a revoke operation.
7. Android must use Android Keystore-backed secure storage; web must use the approved secure session-storage strategy from the web security review. Do not invent a local-storage bearer-token fallback.
8. Do not implement refresh-token rotation until a separate design specifies token families, rotation, reuse detection, concurrency behavior, and revocation semantics.

## Release verification still required

- Web implementation and browser tests for 401 handling, logout, and revoke-other-sessions.
- Android secure-storage and lifecycle tests, including process restart and 401 handling.
- Replay and concurrent revocation tests against MySQL.
- Owner-run browser and Android emulator/device walkthrough.

Until these are complete, AUTH-02 remains in progress even when the API CI workflow is green.
