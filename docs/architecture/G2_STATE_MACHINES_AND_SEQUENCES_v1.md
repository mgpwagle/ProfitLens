# G2 State Machines and Transaction Sequences

Status: Architecture draft for review — not implementation evidence.
Date: 7 December 2026

## 1. Document lifecycle

`CREATED → UPLOADING → QUARANTINED → STORED → QUEUED → EXTRACTING → VALIDATING → REVIEW_REQUIRED → APPROVED → POSTING → POSTED`

Terminal/exception states: `UPLOAD_FAILED`, `REJECTED`, `DUPLICATE_BLOCKED`, `EXTRACTION_FAILED`, `VALIDATION_BLOCKED`, `POST_FAILED_RETRYABLE`, `ARCHIVED`.

Rules:
- The original object is immutable after successful storage. A replacement upload creates a new document or explicitly linked version; it never overwrites evidence.
- `QUARANTINED` is not readable by normal application flows. Malware/type validation must pass before extraction.
- Every extraction attempt creates a new immutable DocumentVersion with provider, model/version, prompt/schema version, timestamp and source provenance.
- Reprocessing never edits an approved or posted version. Approval pins the exact extraction version and its content hash.
- Low-confidence, conflicting, missing or non-normalized values remain in review. No silent defaulting of pack sizes, tax treatment, branch, supplier or product identity.
- A failed provider call can be retried with bounded exponential backoff and jitter. Retry exhaustion moves to a visible failed state and dead-letter queue; user can retry after inspecting the failure.
- Exact duplicate SHA-256 within a workspace is blocked or linked to the existing source. Semantic similarity is a warning requiring user decision. Filename/size alone is not a duplicate proof.

## 2. Upload command sequence

1. Client requests an upload intent with declared size, media type, optional branch and idempotency key.
2. API authenticates user, resolves workspace membership, checks upload permission and quota, and creates an expiring intent.
3. Client uploads to a private quarantine location using a short-lived signed URL or API streaming endpoint.
4. Completion command verifies actual byte count, detected MIME, SHA-256, malware scan and workspace quota.
5. On success, immutable object key and metadata are committed; outbox event requests extraction.
6. Worker claims the event, verifies tenant/document state, performs OCR/AI via provider adapter, and stores a versioned extraction proposal.
7. Deterministic validation checks arithmetic, date, currency, tax, unit, counterparty and duplicate candidates.
8. Review UI displays original page plus field-level provenance, confidence and validation errors.
9. Approval records actor, exact version/hash, corrections and timestamp. A stale version returns conflict.
10. Posting command revalidates approval, authorization, business rules and idempotency before atomic posting.

## 3. Posting state machine

`DRAFT → VALIDATED → REVIEWED → POSTING → POSTED`

Failure states: `BLOCKED` (business rule), `RETRYABLE_FAILURE` (transient infrastructure), `REVERSED` (a later compensating event exists).

The `POSTING` transition is a short MySQL transaction. It:
- locks the source aggregate and relevant inventory/cost/balance rows in a stable order;
- verifies current state/version and the approval hash;
- checks idempotency key + canonical request hash;
- writes posted header/lines and immutable ledger movements;
- writes cost snapshots and payment allocations only when explicitly requested;
- writes audit and outbox rows;
- stores the idempotent response;
- commits once.

If any validation or write fails, the transaction rolls back completely. External OCR, AI, email, storage scanning and webhook calls never run inside this transaction. Consumers use at-least-once delivery and idempotent handlers.

## 4. Correction and reversal

Posted facts are never edited or deleted through generic update endpoints. A correction command references the original posting, requires a reason and permission, and creates compensating movements plus a replacement document where appropriate. Original and reversal remain queryable. A reversal itself is idempotent and cannot be applied twice. Period-close policy and approval thresholds are configuration decisions.

## 5. Inventory movement rules

- Purchase invoice: creates payable/purchase evidence; no stock movement until goods receipt is confirmed and posted.
- Goods receipt: positive branch/product movement, linked to purchase line and received quantity.
- Itemised sales: negative movement when the configured fulfilment/posting event is approved.
- Aggregate Z report: reconciliation record only; never creates item movements.
- Customer return: positive movement only after physical acceptance and disposition; damaged/non-resalable units go to a non-sellable disposition.
- Supplier return, wastage and damage: reason-coded negative movement.
- Stock count: immutable system snapshot + physical count; approved variance creates adjustment movement.
- Transfer: linked source-branch negative and destination-branch positive movements under one transfer aggregate.
- Opening stock: dated, approved, source/method tagged movement with completeness disclosure.
- Negative stock is blocked by default; any override is explicit, permissioned, time-bounded and audited.

## 6. Payment allocation lifecycle

`UNALLOCATED → PARTIALLY_ALLOCATED → FULLY_ALLOCATED`; reversal returns the allocation amount to available balance through a compensating allocation event. Allocation command locks payment and target document rows, validates same currency (or approved FX record), and checks both remaining payment and document outstanding amounts in one transaction. Bank-line matching is a separate proposed/confirmed workflow and must not create a second payment.

## 7. Outbox and worker recovery

Outbox rows are committed with the business transaction. A dispatcher publishes pending rows and marks delivery; crash between publish and mark may cause duplicate delivery, so consumers must be idempotent. Retry policy uses bounded exponential backoff, jitter, maximum attempts, dead-letter visibility and manual replay with correlation ID. Worker leases expire safely; stale workers cannot commit state transitions without checking the current version/lease token.

## 8. Required sequence and concurrency tests

- Two clients complete the same upload or post command simultaneously: one durable result.
- Same idempotency key + same canonical payload: prior result returned.
- Same key + different payload: 409 conflict.
- Worker crashes after extraction provider response but before DB commit: retry does not create duplicate versions or postings.
- Dispatcher crashes after publish before acknowledgement: consumer safely ignores duplicate event.
- Concurrent sales against limited stock: no oversell under default policy.
- Concurrent allocations: cannot over-allocate payment or receivable/payable.
- Branch transfer is all-or-nothing.
- Z report reconciliation never writes product movements.
- Reprocessing cannot mutate a posted version.
- Reversal can happen once and retains source linkage.
- Every state transition is tenant-scoped and auditable.


## G2 remediation — resumable upload and receipt/fulfilment command contracts
Upload proposal: CREATED → UPLOADING → VERIFYING → ACCEPTED / REJECTED / EXPIRED / ABORTED. Upload intent records expected byte size and checksum policy; parts are 8 MiB with per-part SHA-256; GET status returns accepted part numbers; retries with same part number and checksum are idempotent; changed checksum for an accepted part conflicts; completion verifies ordered parts, total bytes, whole-object hash, detected MIME and malware/quarantine result. Abort/expiry deletes temporary parts under retention policy. Client stores upload_id and local source pointer securely and can resume after process/device restart. Flutter must not post offline.
Goods receipt: DRAFT → APPROVED → POSTING → POSTED; DRAFT may be CANCELLED. Approval alone creates no movement. Posting accepted quantities creates movements atomically. Posted receipt correction requires linked reversal, never editing/deletion.
Fulfilment: request accepted as durable command; server locks sale lines and branch/product stock, validates available quantity and policy, then atomically writes fulfilment and stock movements. 202 returns CommandAccepted with command_id/status_url/request_id; command status is authoritative. Repeated key + same payload returns original command; same key + changed payload conflicts.
