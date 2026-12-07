# G2 Privacy and Data Inventory v1

Status: proposed control inventory; privacy counsel / DPO and owner approval required. Not a legal determination or proof of compliance.

## Processing roles and principles
- ProfitLens is expected to act as processor/service provider for customer-uploaded business records and as controller for account, billing, security and product telemetry. Contractual roles must be confirmed by jurisdiction and use case.
- Workspace is the tenant boundary. Shared-model training or secondary use is disabled by default; provider terms must prohibit it unless separate explicit consent is obtained.
- Optional tax identifiers, customer contact details and employee records are off by default until a feature is enabled and purpose disclosed.
- Raw documents, bank statements, customer PII, employee data, credentials, refresh tokens, MFA seeds and recovery codes must not enter logs, analytics, crash reports or prompts except minimum necessary extraction payloads.

## Data inventory
| Data class | Purpose | Sensitivity | Access | Proposed retention trigger | Export / deletion |
|---|---|---|---|---|---|
| Account identity: email, display name, verification | Authentication/support | Personal | User; restricted support | Account lifetime + security hold | Export profile; erase/anonymize after closure and hold expiry |
| Workspace/business: name, address, timezone, optional tax IDs | Configuration/reporting | Business confidential; tax IDs sensitive | Scoped workspace roles | Workspace lifetime | Export; delete after closure subject to hold |
| Membership, roles, invitations, session metadata | Access control/audit | Personal/security | Owner/admin; user sees own sessions | Membership/session lifecycle | Revoke immediately; retain minimal evidence per approved schedule |
| Source documents and OCR text | Extraction/evidence | Financial confidential; may contain PII | Scoped roles/workers | Customer policy subject to law | Export originals; delete object versions and derived text |
| Catalogue, sales, purchases, inventory, expenses | Operational BI | Financial confidential | Role + business/branch | Workspace contract and approved schedule | Structured export; delete under hold/ledger policy |
| Payment/bank references | Reconciliation/cash flow | Financial sensitive | Owner/admin/accountant | Approved financial schedule | Tokenize; never store card credentials |
| Customer identity/contact | Retention/segmentation when enabled | Personal | Limited authorized roles | Feature-specific shortest period | Pseudonymize where possible |
| Employee/shift/task records | Productivity when enabled | Employment-sensitive | Owner/admin/authorized manager | Feature-specific shortest period | Export/delete subject to employment law |
| Complaints/feedback | Complaint analysis | May contain sensitive personal data | Restricted manager/support | Feature-specific shortest period | Redact PII; export/delete subject to obligations |
| AI/OCR provider metadata | Extraction/quality | May contain document-derived data | Restricted service roles | Minimum diagnostic window | Provider deletion per DPA |
| Audit/security/billing events | Security/disputes | Security/personal | Restricted admins | Counsel-approved schedule | Append-only while required; anonymize when lawful |
| Product telemetry | Reliability/usage | Pseudonymous where possible | Engineering/product | Short rolling window | Aggregate/anonymize; opt-out where required |

## Mandatory legal/vendor register before G2 closure
1. Confirm controller/processor roles, lawful purposes/bases, notices and customer contract.
2. Confirm India DPDP Act applicability and other jurisdiction obligations with qualified counsel; do not assume an eight-year universal retention rule.
3. Decide data residency and cross-border transfers for hosting, storage, email, OCR/AI, analytics and payments.
4. Execute DPAs; record provider region, retention, training-use, deletion, incident notice, audit and subprocessor terms.
5. Define data-subject request intake, identity verification, response deadlines and completion evidence.
6. Define legal hold and ledger exception: remove/pseudonymize personal data where lawful without silently deleting required financial/audit evidence.
7. Define backup deletion: logical deletion immediately, backup expiry by documented schedule, restore-time tombstone replay.
8. Define breach response, notification decision tree and incident evidence custody.

## Proposed retention schedule (not approved)
- Temporary upload parts/quarantine: delete within 24 hours after successful ingest or expiry; failed content maximum 7 days unless investigation hold.
- OCR intermediates/provider copies: shortest supported retention, target zero retention; verify contract and configuration.
- Application logs: 30 days hot, 90 days restricted archive; secrets/PII redacted.
- Security events: 12 months proposed, subject to legal review.
- User business documents: customer-configurable; default 7 years is a product proposal only, not legal advice.
- Backups: 35-day rolling window proposed; deletion tombstones replayed after restore.
- Product telemetry: 13 months proposed, aggregated/pseudonymized.

## Verification evidence
Field-to-purpose mapping, provider/subprocessor register, signed terms, export/correction/deletion/legal-hold tests, backup expiry evidence, tenant isolation tests, human privacy/security review and owner approval. All schedules remain proposals until approved.


## Field-level purpose and minimization addendum
The following is the minimum field-level collection baseline; each optional field requires feature activation and a customer-facing purpose notice.

| Field group | Required fields | Optional fields | Processing purpose | Default access | Default logging |
|---|---|---|---|---|---|
| Login | normalized email, password hash, verification state | display name, locale | account access and notices | user; narrowly scoped security operations | never log password/hash/token |
| Workspace | workspace ID, name, currency, timezone | address, tax identifiers | tenancy and business reporting | owner/admin; scoped staff as needed | identifiers only, no tax ID |
| Business/branch | business ID, branch ID, name, timezone | GST/tax registrations, address | ledger and branch reporting | assigned business/branch roles | no source document content |
| Invoice/bill | amount/date/currency/line data and source locator | supplier contact/tax IDs | extraction, validation and business analysis | assigned financial roles | no raw image/OCR text |
| Customer | internal ID and alias | name/email/phone/address | retention analysis only when enabled | owner/admin and explicitly granted role | redact contact data |
| Employee | internal staff ID | name, contact, payroll/shift/task data | productivity only when enabled | owner/admin and explicitly authorized manager | no personal details |
| Bank/payment | amount/date/currency/reference fingerprint | redacted description | cash-flow and reconciliation | owner/admin/accountant | no account credentials/full account numbers |
| Complaint | complaint ID, category, date, resolution state | free text/contact details | complaint trend analysis | restricted manager | redact names/contact/health/sensitive details |
| OCR provider | provider request ID, model version, field confidence | minimum necessary document fields | extraction only | service account and authorized reviewer | no raw source payload |

Legal basis, controller/processor allocation, residency, retention and provider terms are jurisdiction-specific and remain unsigned. Until approved, use synthetic data only; do not upload real customer documents to a third-party OCR/AI provider.
