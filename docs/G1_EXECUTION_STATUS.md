# G1 — Clickable Prototype Execution Status

**Current gate:** G1 IN PROGRESS — revalidation blockers found  
**G0:** Product owner has confirmed G0 is fine and authorized starting G1.  
**G1 approval:** NOT GRANTED  
**Production application coding:** NOT AUTHORIZED

## Objective

Deliver a clear, testable web and mobile prototype covering the complete owner journey: business setup, uploading existing records, reviewing extracted information, operational records, all ten intelligence features, plan access, evidence and owner actions.

## Work completed in this iteration

- Preserved the existing 28-page navigation and web/mobile preview switch.
- Added a G1 workflow layer in `docs/mockui/g1-workflows.js`.
- Added a guided first-time setup checklist.
- Added local file-selection simulation for PDF, images and spreadsheets. It only displays filenames; it does not transmit files.
- Added a review modal for invoice fields, confidence and pack-size confirmation.
- Added a spreadsheet column-mapping demo.
- Added an inventory movement preview with required quantity and reason.
- Added basic record-table filtering.
- Added an evidence/calculation detail panel for insight pages.
- Added a clear sample-workspace notice and explicit no-backend/no-posting behavior.

## Important limitations

This is still a static browser prototype. No OCR, AI, database, authentication, tenant security, cloud file storage, real posting, live subscription, payment gateway or bank integration is connected. Selecting a local file does not upload it. Local browser storage now preserves selected-file metadata (not file contents), checklist state, demo movement previews and payment-allocation examples. Demo actions do not change real business records or stock balances.

The invoice review and stock-movement interactions are representative UX demonstrations, not complete accounting/ledger workflows. Returns are selectable in the demo but lack source-document validation and full cost/accounting treatment. Partial/multiple payment limits, bank reconciliation, full product matching, multi-branch workflows and complete role-based permissions remain to be designed and tested.

## Remediation update (7 December 2026)

A second remediation round has been committed in `docs/mockui/g1-workflows.js`:
- Upload demo now exposes interrupted and retry-queued states; no real upload is performed.
- Inventory movement demo now shows a movement history with before/after balances, linked reversal action and reversal protection.
- Stock count adjustment accepts a physical count of zero and calculates the variance against the current demo balance.
- Local storage retains demo metadata and state across refresh; file bytes are not retained.
- Duplicate selection is only a candidate warning based on filename, size and modification timestamp, not a cryptographic content hash.
- Payment allocation remains a simple demo list; invoice outstanding balances, partial/multiple allocation limits and bank-line matching are not implemented.

Relevant commits: `1d2fab1`, `ead02ac`, `020f6bb`, `97548e9`. The current workflow script passed JavaScript syntax compilation after these changes. No real browser/device testing has been performed.

## Latest revalidation (7 December 2026)

- Five simulated specialist architect lenses reviewed product UX, ledger/data integrity, security/privacy, mobile/accessibility and reliability.
- The same 100 synthetic persona scenarios were re-evaluated: 23 PASS* (visible concept only), 40 PARTIAL and 37 FAIL.
- The initial review's five-script syntax check and eight source-level assertions were source checks only. The latest workflow script also passes JavaScript syntax compilation.
- Prototype-level persistence, duplicate-candidate warning, interruption/retry states and linked movement reversal previews have since been added. These are not server durability, content-hash deduplication, idempotent processing or real ledger posting.
- Architect recommendation: **REVISE AND RE-REVIEW; G1 is not ready to pass.** The review is a simulated desk review, not an external independent architect or real-user validation.
- Full report: [G1 architect and 100-persona revalidation](./reviews/G1_REVALIDATION_ARCHITECT_100_PERSONA_v1.md).

## G1 work remaining

1. Complete all screen-specific workflows for product/supplier/customer masters, purchases, sales, returns, expenses, payments, staff and complaints.
2. Complete feature-specific filters, evidence drill-downs, actions, empty states and data-readiness combinations for all ten intelligence features.
3. Complete plan comparison and every plan × feature × data-readiness combination, including downgrade and expiry messaging.
4. Improve mobile layout and accessibility: keyboard focus, screen-reader labels, zoom/reflow, small Android widths and low-bandwidth states.
5. Create the U001–U100 traceability matrix and connect each scenario to a screen, interaction and acceptance test or approved defer decision.
6. Run real browser interaction tests on desktop and Android Chrome. Source inspection or JavaScript syntax checks are not a substitute.
7. Conduct a walkthrough with the product owner, record feedback, remediate and repeat tests.
8. Obtain explicit written G1 approval. Only then may production application coding begin, subject to G2 architecture approval and the backlog's gate sequence.

## Evidence and links

- [Latest G1 revalidation report](./reviews/G1_REVALIDATION_ARCHITECT_100_PERSONA_v1.md)

- [Clickable prototype source](./mockui/index.html)
- [G1 workflow script](./mockui/g1-workflows.js)
- [Latest remediation commit](https://github.com/mgpwagle/ProfitLens/commit/37a4d917a467ad744130129a2af4c77dfec468a1)
- [BRD v1.1](./BRD_v1.1.md)
- [Master task backlog](./TASK_BACKLOG_v1.0.md)
- [100-persona synthetic review](./reviews/PROTOTYPE_100_AGENT_REVIEW_v1.md)

## Exit criteria

G1 passes only after all P0/P1 prototype tasks have evidence, all 100 synthetic scenarios have been re-run with PASS/FAIL/DEFER outcomes, critical issues are resolved or explicitly accepted, desktop/mobile and accessibility tests are evidenced, and the product owner explicitly approves the clickable prototype. Synthetic review is not a substitute for real small-business owner validation.


## Product-owner approval update — account and business profile screens

The product owner approved the Account & Workspace prototype screens on 7 December 2026. This approval covers the presented UI direction and the separation of personal profile, business information, workspace/branches, team/permissions, security/login and preferences/data.

Prototype source update: account/login/profile/business settings demonstration in `docs/mockui/index.html`; account script JavaScript syntax check passed after a syntax correction. Browser/device interaction testing is still pending. Demo profile values are browser-local only; no real registration, authentication, verification email, password reset, server persistence, tenant isolation or permissions are implemented.

**Scope of approval:** Account & Workspace screen design approved. This is not overall G1 approval and does not authorize production application coding. G1 remains **IN PROGRESS** pending remaining feature workflows, mobile/accessibility and browser testing, U001–U100 rerun, and full prototype gate review.


## Owner-directed G3 start — 7 December 2026

The product owner explicitly directed the project to start G3 after approving G2. This authorizes platform-foundation implementation to proceed. It does **not** retroactively change the G1 gate to PASS: the earlier G1 revalidation and remaining UX/browser/device/accessibility tasks above remain open and are carried forward. Complete the relevant UX validation before releasing the affected features or entering pilot. The prototype remains a demo, not a production client.
