# G2 OCR / AI Extraction Evaluation Protocol v1

Status: evaluation design only. No labelled corpus, benchmark or validated threshold exists.

## Dataset
- Build a permissioned, representative, de-identified corpus from pilot verticals: purchase invoices, itemised sales bills, daily Z reports, expense receipts and bank statements.
- Cover English, Kannada and Hindi only if confirmed by pilot samples; include mixed-language print, low-light photos, skew, blur, thermal receipts, handwriting and multi-page PDFs.
- Split by supplier/template and business, not random pages, to prevent leakage: 60% train/tune, 20% calibration, 20% locked test.
- Proposed pilot minimum: 500 documents overall and at least 100 per supported document type. These are targets, not achieved results.
- Store ground truth, annotator, adjudicator, source locator and label version. Double-label at least 20%; adjudicate disagreements.

## Field metrics
Exact match for identifiers/date/currency; normalized numeric accuracy for quantity/unit price/tax/totals; line-item precision/recall/F1; arithmetic consistency; calibration reliability diagram, Brier score and expected calibration error by field/type/language; critical error rate for supplier/currency/quantity/tax/total.

## Abstention and review
- No confidence threshold is enabled until field/type/language calibration is measured on locked test data.
- Missing/ambiguous supplier, currency, date, unit, quantity, tax or arithmetic mismatch always routes to review.
- High-impact financial fields require deterministic cross-check and human approval before posting.
- AI output is never directly posted; retain extraction version, provider/model version, prompt template version and source locator.
- Drift monitor tracks correction rate; threshold changes require a versioned benchmark.

## Acceptance gate
Owner approves supported document/language scope; privacy review approves corpus/provider processing; locked test report meets field-specific thresholds; no unresolved critical field errors; abstention/review queue capacity tested; provider outage, timeout, malformed output, prompt injection and duplicate cases tested.


## Benchmark execution package and data gate
A benchmark cannot be claimed without a permissioned, de-identified corpus and adjudicated labels. The dataset manifest must record document ID (pseudonymous), business/supplier split group, type, language, image quality, consent/authority basis, annotator IDs, adjudicator, label version and retention expiry. Never commit raw bills or personal data to GitHub.

Locked test report must break down exact match / normalized numeric accuracy / line-item precision-recall-F1 / arithmetic checks / calibration (Brier + ECE) / critical field error / abstention by document type, language and image quality. Confidence thresholds are set only from calibration data. Until a corpus and thresholds are approved, OCR must abstain to human review for all uncertain critical fields; no automatic posting.
