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

The invoice review and stock-movement interactions are representative UX demonstrations, not complete accounting/ledger workflows. Return handling, partial payments, bank reconciliation, full product matching, multi-branch workflows and complete role-based permissions remain to be designed and tested.

## Remediation update (7 December 2026)\n\nA first prototype remediation has been committed in `docs/mockui/g1-workflows.js` (commit `a3179d9`, followed by syntax correction `37a4d91`): local browser storage now restores demo checklist, queue metadata, movement previews and payment allocations; duplicate file candidates are flagged; stock movement previews show before/after sample balances and block negative stock; a basic payment-allocation interaction is available. This is **prototype-only**. File bytes are not persisted, no server upload or database ledger exists, and no real payment/bank reconciliation is performed. The script passed a JavaScript syntax compilation check after the fix.\n\n## Latest revalidation (7 December 2026)

- Five simulated specialist architect lenses reviewed product UX, ledger/data integrity, security/privacy, mobile/accessibility and reliability.
- The same 100 synthetic persona scenarios were re-evaluated: 23 PASS* (visible concept only), 40 PARTIAL and 37 FAIL.
- Five JavaScript blocks passed syntax compilation and eight source-level assertions passed. This is not browser/device testing.
- Durability review found no persistence/resume, duplicate detection, idempotent retry, real ledger posting or recovery evidence. Current prototype state is transient browser memory.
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
- [G1 workflow script](./mockui/g1-workflows.js)\n- [Latest remediation commit](https://github.com/mgpwagle/ProfitLens/commit/37a4d917a467ad744130129a2af4c77dfec468a1)
- [BRD v1.1](./BRD_v1.1.md)
- [Master task backlog](./TASK_BACKLOG_v1.0.md)
- [100-persona synthetic review](./reviews/PROTOTYPE_100_AGENT_REVIEW_v1.md)

## Exit criteria

G1 passes only after all P0/P1 prototype tasks have evidence, all 100 synthetic scenarios have been re-run with PASS/FAIL/DEFER outcomes, critical issues are resolved or explicitly accepted, desktop/mobile and accessibility tests are evidenced, and the product owner explicitly approves the clickable prototype. Synthetic review is not a substitute for real small-business owner validation.
