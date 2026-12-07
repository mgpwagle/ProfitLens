# G2 Security, Privacy and Tenant Isolation

Status: Draft threat model and control baseline; not proof of implemented security or legal compliance.

## Trust boundaries
User identity is separate from business/workspace identity. Membership and role are checked for every API request and background job. Client workspace/branch IDs are selectors, never authorization proof. Queue jobs carry tenant context and re-resolve the referenced records. Object storage keys are opaque and tenant-scoped; downloads use short-lived authorized URLs.

## Threats and controls
| Threat | Baseline control |
|---|---|
| Cross-tenant IDOR | Central tenant-scoped access policy, composite tenant references, negative tests for every API family |
| Role escalation | Deny-by-default server-side permissions; audit role changes |
| Credential abuse | Rate limits, throttling, secure reset, suspicious-login monitoring |
| Session theft | Secure web cookies/CSRF strategy; revocable mobile tokens in platform secure storage; never localStorage for secrets |
| Malicious uploads | MIME sniffing, size/page limits, malware scan, quarantine, parser isolation |
| Prompt injection in documents | Treat OCR text as untrusted; structured extraction schema; no action/tool authority from document content |
| AI fabricated figures | AI proposals only; deterministic arithmetic, review and provenance |
| Sensitive logs | Redaction; no secrets, payment credentials or raw invoice images in logs |
| Replay/double submission | Idempotency records, request hashes, signed webhook verification |
| Backup leakage | Encryption, least-privilege restore access, retention and audit |
| Supply chain | Lockfiles, dependency scanning, patch policy and SBOM |

## Identity and authorization
Proposed roles: Owner, Admin, Manager, Accountant, Inventory Operator and Viewer. Permissions are granular and scoped by workspace and optionally branch. Staff analytics requires explicit permission. Web uses secure server-managed session/cookie and CSRF protection appropriate to deployment; mobile credentials use platform secure storage. Optional MFA/passkeys should be supported in identity architecture.

## Privacy
Collect minimum personal data needed. GSTIN/PAN optional unless a specific workflow needs them; explain purpose and restrict access. TLS in transit and managed encryption at rest for DB, object storage and backups. Define retention by data class and legal hold policy. Provide export/deletion requests with legal retention safeguards. Dev/test use synthetic or sanitized data. Review OCR/AI vendor region, retention, training use and subprocessors before sending customer documents.

## Audit and review gates
Audit security changes, membership/role changes, uploads, corrections, posting, reversals, exports, subscription changes and sensitive access. Before G3 approve threat model, auth/session design, tenant isolation and secrets/storage policy. Before G4 test quarantine, malware scanning and prompt-injection defenses. Before pilot require independent penetration test, dependency scan, restore drill, privacy review and incident exercise.


## G2 remediation — executable authorization policy
See G2_RBAC_PERMISSION_MATRIX_v1.yaml for the deny-by-default role/scope policy. Workspace membership is mandatory; business and branch are allow-listed scopes. An empty branch assignment means no branch access. Invitations must enforce inviter role ceiling and same-workspace active branch membership server-side. Owner assignment/transfer is owner-only with recent MFA. High-risk approval/post/reversal/inventory adjustment requires audit and configurable dual control. Thresholds remain unset until the owner approves them; missing threshold must not silently widen access. Every endpoint, queue job, export and object read must invoke the same authorization policy. The matrix remains proposed pending security review and endpoint test mapping.
