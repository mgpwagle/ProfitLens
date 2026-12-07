# G2 Workspace / Business / Branch Lifecycle v1

Status: proposed owner decision. Cardinality and migration rules require product-owner approval.

## Proposed cardinality
- User may belong to many workspaces.
- Workspace is tenant and subscription/entitlement boundary.
- Workspace may contain one or more business profiles.
- Business belongs to exactly one workspace; branch belongs to exactly one business.
- Membership is workspace-scoped; branch assignments are explicit allow-lists. No assignment means no branch access.
- Subscription is workspace-scoped in MVP; one plan covers all businesses/branches subject to quotas. Separate billing per business is deferred.

## Lifecycle
- Workspace: PENDING_VERIFICATION -> ACTIVE -> SUSPENDED -> CLOSING -> CLOSED.
- Business: DRAFT -> ACTIVE -> ARCHIVED.
- Branch: DRAFT -> ACTIVE -> TRANSFER_PENDING -> CLOSED.
- Membership: INVITED -> ACTIVE -> SUSPENDED -> REVOKED.
- Invitation: PENDING -> ACCEPTED / EXPIRED / REVOKED.
- Owner transfer: REQUESTED -> CONFIRMED_BY_CURRENT_OWNER -> ACCEPTED_BY_NEW_OWNER; recent MFA required on both sides.

## Rules
- Workspace cannot close while posted records, legal holds, unresolved payments, active invitations or pending commands exist. Export/retention workflow must complete first.
- Business/branch closure blocks new transactions but preserves historical reports, audit and ledger.
- Branch transfer uses paired source/destination movements at carrying cost, with in-transit state and reconciliation.
- Branch cannot move to another business/workspace by changing parent FK. Use controlled migration with owner approval and audit.
- Removing a member revokes sessions and invitations immediately; historical actor references remain as minimal audit snapshots.
- Owner departure requires confirmed transfer; no orphan workspace.
- Suspension blocks writes/uploads but permits owner/admin export and billing/security access.
- Downgrade/expiry never deletes source data or ledger records; premium insight execution stops or becomes read-only.

## Unresolved owner decisions
Pilot vertical; whether workspace can host multiple legal entities; branch stock/pricing policy; subscription scope; owner recovery; export timing; closure retention and business identity verification.
