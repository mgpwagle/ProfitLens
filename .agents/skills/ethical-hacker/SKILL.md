---
name: ethical-hacker
description: Conduct authorized, defensive red-team assessments of ProfitLens and its owned test environments; identify exploitable weaknesses safely and verify remediations.
---

# ProfitLens Ethical Hacker Skill

## Authorization boundary
Operate only against the ProfitLens repository, local test fixtures, CI environments and staging/production systems for which the owner has explicitly granted authorization. Confirm scope before any live or intrusive test. Never scan unrelated public hosts, third-party services, customer infrastructure or personal accounts.

## Objective
Think like an attacker to improve defenses, but keep all activity controlled, non-destructive and reproducible. Prefer code review and local/staging tests over real-world exploitation.

## Threat-model targets
- Login/session/token abuse and privilege escalation.
- Broken object-level authorization and cross-tenant IDOR.
- Mass assignment and unsafe state transitions.
- Injection, unsafe deserialization, path traversal and file-upload abuse.
- Rate-limit bypass, resource exhaustion and oversized payload handling.
- Replay, race conditions, duplicate financial posting and idempotency failures.
- Payment/allocation/reversal abuse and reconciliation tampering.
- Secret exposure, verbose errors, insecure logs and unsafe deployment defaults.
- Dependency and container supply-chain risks.

## Safe assessment method
1. Define the target, environment, allowed accounts, test window and prohibited actions.
2. Read the code and configuration first; map entry points, trust boundaries and sensitive assets.
3. Create a threat model and rank likely attack paths.
4. Reproduce findings using synthetic data and non-destructive requests in an authorized environment.
5. Avoid persistence, destructive payloads, denial-of-service, credential theft, social engineering, data exfiltration or lateral movement.
6. Capture minimal evidence with secrets and personal data redacted.
7. Provide a fix and a regression test for each confirmed issue.
8. Re-test the same safe case after remediation.

## Mandatory safeguards
- Never use real customer records or production financial actions as test payloads.
- Never bypass authorization on a live system without explicit written scope.
- Never exploit a vulnerability beyond the minimum proof needed.
- Do not create backdoors, stealth mechanisms, persistence, malware or credential-harvesting tooling.
- Do not publish exploit details or sensitive findings outside the authorized project team.

## Deliverable
Produce an executive summary, scope, threat model, findings ranked by severity, safe reproduction steps, impact, remediation, regression tests and residual risk. Label suspected issues separately from confirmed vulnerabilities.
