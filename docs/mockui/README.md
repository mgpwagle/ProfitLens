# ProfitLens P1 — Responsive Clickable UI Prototype

Open [index.html](./index.html) in a modern browser. No build tools, backend or credentials are required.

## Preview modes
Use the Web / Mobile switch in the top bar. Web mode shows the desktop navigation and dashboard. Mobile mode presents a narrow phone-like layout with a bottom navigation bar. The layout also responds to actual narrow browser widths.

## Coverage
- Workspace: overview, business setup, upload centre, review & validation.
- Records: product catalogue, suppliers, customers, purchases, sales, inventory ledger, expenses, cash/payments, employees/shifts, complaints.
- Intelligence: all ten BRD v1.1 feature workspaces.
- Control: alerts/approvals, reports/exports, audit history, settings/access.

## Prototype notes
- All data is illustrative sample data.
- Buttons show demo feedback only. No records are saved and no backend/API is connected.
- This is a navigation/layout prototype for P1 review, not production software or final approval.
- Screen-specific flows, edge states, visual polish and accessibility should be iterated with product-owner feedback.

## Important product guardrails represented
Invoice != payment; aggregate Z reports do not create item-level stock movements; customer retention needs stable IDs; employee analysis needs explicit staff/shift attribution; complaint insights require recorded cases; leakage alerts are not proof of misconduct; reorder suggestions require owner approval; the decision assistant must ground answers in authorized evidence.


## Plan and data-state review
- Use the **Demo plan** selector in the top bar to switch between Free Preview, Starter, Growth, Pro and Business.
- Use the **Demo data** selector to simulate available or missing source records.
- Locked intelligence features show a preview, required data, minimum plan and plan comparison action.
- Included features with missing data show **Needs setup**, not an upgrade paywall.
- The Plan & feature access page explains that plan names and entitlements are proposed only; no prices, billing or payments are live.
- All plan switching is local prototype behavior. Core records and data actions are intended to remain available across plans.

## Review evidence
See [100-persona prototype review](../reviews/PROTOTYPE_100_AGENT_REVIEW_v1.md). The panel is synthetic scenario simulation, not real customer research. Browser/device testing and product-owner approval are still pending.


## G1 workflow iteration
The prototype now includes local demo interactions for guided setup, file selection, invoice-field review, spreadsheet column mapping, inventory movement preview, table filtering and evidence details. These controls do not connect to a backend or post records. See [G1 execution status](../G1_EXECUTION_STATUS.md) for limitations and remaining gate criteria.
