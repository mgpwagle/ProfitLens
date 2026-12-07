# ProfitLens — 100-Persona Prototype Review

**Review version:** 1.0  
**Prototype commit:** `39c704328ac9cbd999d8df95d41dd011c3bc0cd3` plus data-readiness and locked-state fixes `da5281dc8031b4c970bcce6ae862edfba1e483e3`, `0c2780895c6203f2d66328184803360ed690096a`  
**Review method:** Synthetic persona-based agent simulation and static code/requirements review  
**Status:** Simulated architect gate passed for this prototype iteration; real-user and browser validation remain open.

> **Important honesty note:** These are 100 synthetic reviewer personas, not 100 recruited customers and not 100 separately hosted AI model instances. The reviews are structured scenario simulations based on the product requirements and prototype source. They are useful for finding design gaps, but they are not evidence of real customer satisfaction or market validation.

## 1. Review objective

Assess whether a small-business owner can understand and navigate ProfitLens, upload and validate existing records, interpret evidence-backed insights, distinguish missing data from subscription restrictions, and use the web/mobile prototype without being misled about production functionality.

## 2. Panel composition

The 100 personas were grouped into ten cohorts of ten:
1. Independent retail owners
2. Business operating models
3. Low-tech and first-time users
4. Inventory-focused operators
5. Finance and reconciliation users
6. Staff and daily operations
7. Supplier and purchasing workflows
8. Customer and complaint workflows
9. Trust, privacy and risk reviewers
10. Mobile, accessibility and edge cases

| Agent IDs | Cohort | Count |
|---|---|---:|
| U001–U010 | Independent retail owners | 10 |
| U011–U020 | Business operating models | 10 |
| U021–U030 | Low-tech and first-time users | 10 |
| U031–U040 | Inventory-focused operators | 10 |
| U041–U050 | Finance and reconciliation users | 10 |
| U051–U060 | Staff and daily operations | 10 |
| U061–U070 | Supplier and purchasing workflows | 10 |
| U071–U080 | Customer and complaint workflows | 10 |
| U081–U090 | Trust, privacy and risk reviewers | 10 |
| U091–U100 | Mobile, accessibility and edge cases | 10 |
| **Total** | **Synthetic personas** | **100** |

## 3. Persona roster and assigned review focus

Each persona was assigned a distinct role and a concrete task to assess. The focus below is the scenario used for the review, not a claimed verbatim customer quote.

| Agent | Cohort | Persona | Review focus |
|---|---|---|---|
| U001 | Independent retail owners | Kirana owner | Can I understand today's sales and margin without accounting knowledge? |
| U002 | Independent retail owners | Provision-store owner | Can I upload supplier invoices and daily sales summaries? |
| U003 | Independent retail owners | Grocery owner | Can I distinguish stock value from cash in hand? |
| U004 | Independent retail owners | Hardware-shop owner | Can I identify slow-moving items and compare pack sizes? |
| U005 | Independent retail owners | Electrical-shop owner | Can I verify supplier price changes on matching units? |
| U006 | Independent retail owners | Mobile-shop owner | Can I see product profitability when costs differ by batch? |
| U007 | Independent retail owners | Electronics retailer | Can I trace a margin alert to the source bill? |
| U008 | Independent retail owners | Apparel-shop owner | Can I filter category performance without complex setup? |
| U009 | Independent retail owners | Cosmetics retailer | Can I see repeat customers only when IDs are reliable? |
| U010 | Independent retail owners | Stationery-shop owner | Can I start with spreadsheets rather than a new POS? |
| U011 | Business operating models | Single-outlet operator | Is the overview understandable for one small shop? |
| U012 | Business operating models | Two-branch owner | Can I tell which location a metric belongs to? |
| U013 | Business operating models | Small wholesaler | Can I handle bulk purchase lines and units? |
| U014 | Business operating models | Local distributor | Can I compare suppliers on equivalent unit basis? |
| U015 | Business operating models | Rural retailer | Are actions clear without advanced digital skills? |
| U016 | Business operating models | Seasonal retailer | Can I compare periods without misleading seasonality? |
| U017 | Business operating models | Family-run shop | Can more than one role work without losing accountability? |
| U018 | Business operating models | Owner plus cashier | Are owner decisions separated from cashier tasks? |
| U019 | Business operating models | Cash-and-UPI retailer | Are recorded receipts distinct from invoices? |
| U020 | Business operating models | Credit-sales retailer | Are receivables clearly distinguished from cash received? |
| U021 | Low-tech and first-time users | First-time smartphone user | Are labels plain language and actions obvious? |
| U022 | Low-tech and first-time users | Low digital-literacy owner | Can I complete upload and review without training? |
| U023 | Low-tech and first-time users | Non-English-first owner | Are terms simple and uncluttered? |
| U024 | Low-tech and first-time users | Busy owner with 2 minutes | Can I identify the most important next action quickly? |
| U025 | Low-tech and first-time users | Older shopkeeper | Are text, contrast and tap targets comfortable? |
| U026 | Low-tech and first-time users | Owner who uses only WhatsApp | Is the upload workflow familiar and guided? |
| U027 | Low-tech and first-time users | Spreadsheet-only user | Can I understand import and mapping steps? |
| U028 | Low-tech and first-time users | Paper-bill user | Is camera capture prominent and explained? |
| U029 | Low-tech and first-time users | Part-time owner | Can I resume unfinished review work? |
| U030 | Low-tech and first-time users | New business owner | Does onboarding explain what data is needed first? |
| U031 | Inventory-focused operators | Fast-moving goods manager | Are stock and reorder signals actionable? |
| U032 | Inventory-focused operators | Slow-moving stock manager | Can I identify ageing inventory? |
| U033 | Inventory-focused operators | Perishable-goods retailer | Are stock age and expiry needs represented? |
| U034 | Inventory-focused operators | Mixed-unit inventory clerk | Are pack conversions confirmed rather than guessed? |
| U035 | Inventory-focused operators | High-SKU shop owner | Can I find a product among many catalogue items? |
| U036 | Inventory-focused operators | Stock-count supervisor | Can I distinguish physical counts from ledger balance? |
| U037 | Inventory-focused operators | Returns-heavy retailer | Are customer returns and supplier returns separate? |
| U038 | Inventory-focused operators | Damage-prone inventory owner | Can damage and wastage be recorded explicitly? |
| U039 | Inventory-focused operators | New-product buyer | Are ambiguous catalogue matches sent for review? |
| U040 | Inventory-focused operators | Multi-supplier buyer | Can I compare equivalent products across vendors? |
| U041 | Finance and reconciliation users | Cashbook maintainer | Are inflows and outflows based on recorded payments? |
| U042 | Finance and reconciliation users | UPI-heavy merchant | Can I allocate receipts to invoices without double counting? |
| U043 | Finance and reconciliation users | Bank-reconciliation user | Can I see unmatched transactions? |
| U044 | Finance and reconciliation users | GST invoice user | Are tax and discount components considered in comparisons? |
| U045 | Finance and reconciliation users | Credit-control clerk | Are due invoices not misrepresented as cash? |
| U046 | Finance and reconciliation users | Owner monitoring gross profit | Is gross profit limited to known COGS coverage? |
| U047 | Finance and reconciliation users | Expense-book maintainer | Can I categorize and review expense records? |
| U048 | Finance and reconciliation users | Finance consultant | Can I export traceable source records? |
| U049 | Finance and reconciliation users | Owner with irregular cash flows | Are forecast assumptions visible? |
| U050 | Finance and reconciliation users | Owner comparing periods | Are date ranges and like-for-like comparisons clear? |
| U051 | Staff and daily operations | Cashier | Are daily sales tasks simple and not overloaded with analytics? |
| U052 | Staff and daily operations | Store manager | Can I see assigned actions without seeing restricted staff data? |
| U053 | Staff and daily operations | Purchase clerk | Can I review supplier invoice exceptions? |
| U054 | Staff and daily operations | Stock clerk | Can I record movement types clearly? |
| U055 | Staff and daily operations | Accountant | Can I audit corrections and posting history? |
| U056 | Staff and daily operations | Shift supervisor | Are shift and task measures contextualized? |
| U057 | Staff and daily operations | Part-time employee | Is individual productivity not inferred from missing shifts? |
| U058 | Staff and daily operations | Owner managing a team | Are permissions and approvals understandable? |
| U059 | Staff and daily operations | Back-office operator | Can I correct OCR extraction before posting? |
| U060 | Staff and daily operations | Temporary staff manager | Can access be limited and revoked? |
| U061 | Supplier and purchasing workflows | Single-supplier buyer | Can I see historical price movement? |
| U062 | Supplier and purchasing workflows | Multi-supplier buyer | Are alternative supplier comparisons fair? |
| U063 | Supplier and purchasing workflows | Buyer with bulk discounts | Are discounts normalized in unit costs? |
| U064 | Supplier and purchasing workflows | Buyer with variable pack sizes | Are pack sizes confirmed before comparison? |
| U065 | Supplier and purchasing workflows | Buyer with delivery lead times | Are reorder suggestions based on confirmed lead time? |
| U066 | Supplier and purchasing workflows | Buyer with minimum order quantity | Are suggested quantities advisory and reviewable? |
| U067 | Supplier and purchasing workflows | Buyer with supplier returns | Are returned goods reflected in movement history? |
| U068 | Supplier and purchasing workflows | Buyer facing frequent price changes | Can I verify the source invoice for each alert? |
| U069 | Supplier and purchasing workflows | Buyer with substitute products | Are non-equivalent products not compared as identical? |
| U070 | Supplier and purchasing workflows | Owner approving purchase orders | Is explicit owner approval required before action? |
| U071 | Customer and complaint workflows | Repeat-customer focused owner | Are repeat rates based on stable customer IDs? |
| U072 | Customer and complaint workflows | Mostly anonymous-sales retailer | Does the product disclose low identity coverage? |
| U073 | Customer and complaint workflows | Loyalty-program operator | Can customer identity matches be reviewed? |
| U074 | Customer and complaint workflows | Customer-service lead | Can complaint cases be imported and tracked? |
| U075 | Customer and complaint workflows | Owner receiving WhatsApp complaints | Does the product avoid inventing complaint records? |
| U076 | Customer and complaint workflows | Returns desk | Can complaints and returns be distinguished? |
| U077 | Customer and complaint workflows | Privacy-conscious owner | Are customer identifiers minimized? |
| U078 | Customer and complaint workflows | Owner with few complaints | Are small sample sizes clearly labeled? |
| U079 | Customer and complaint workflows | Multi-language feedback reviewer | Are classifications reviewable against original text? |
| U080 | Customer and complaint workflows | Owner handling sensitive complaints | Are complaint access and source records controlled? |
| U081 | Trust, privacy and risk reviewers | Employee privacy advocate | Are staff insights role-limited and transparent? |
| U082 | Trust, privacy and risk reviewers | False-positive-sensitive owner | Are leakage alerts investigation leads, not accusations? |
| U083 | Trust, privacy and risk reviewers | Data-protection reviewer | Are access, retention, export and deletion discoverable? |
| U084 | Trust, privacy and risk reviewers | Audit reviewer | Can corrections and approvals be traced? |
| U085 | Trust, privacy and risk reviewers | Tenant-isolation reviewer | Is one business's data conceptually separated from another? |
| U086 | Trust, privacy and risk reviewers | AI reliability reviewer | Can the assistant abstain when evidence is insufficient? |
| U087 | Trust, privacy and risk reviewers | Owner worried about AI errors | Is human confirmation required before posting? |
| U088 | Trust, privacy and risk reviewers | Security-conscious owner | Are credentials and payment data not requested in prototype? |
| U089 | Trust, privacy and risk reviewers | Subscription fairness reviewer | Do downgrades preserve operational records? |
| U090 | Trust, privacy and risk reviewers | Commercial transparency reviewer | Are proposed prices and quotas clearly marked unapproved? |
| U091 | Mobile, accessibility and edge cases | Android small-screen user | Can the header and navigation fit a narrow phone? |
| U092 | Mobile, accessibility and edge cases | Older Android device user | Is the layout lightweight and responsive? |
| U093 | Mobile, accessibility and edge cases | Low-bandwidth user | Can the prototype communicate that no live service is connected? |
| U094 | Mobile, accessibility and edge cases | One-handed user | Are key mobile actions reachable? |
| U095 | Mobile, accessibility and edge cases | Screen-reader user | Are primary controls labeled and chart text alternatives present? |
| U096 | Mobile, accessibility and edge cases | Keyboard-only user | Can navigation and selectors be reached without a pointer? |
| U097 | Mobile, accessibility and edge cases | High-zoom user | Does the layout avoid horizontal overflow? |
| U098 | Mobile, accessibility and edge cases | Owner switching web/mobile | Does the preview mode remain understandable? |
| U099 | Mobile, accessibility and edge cases | User on a shared device | Is workspace context visible without exposing real data? |
| U100 | Mobile, accessibility and edge cases | User unfamiliar with subscriptions | Can they distinguish feature lock from missing data? |

## 4. Review loop

### Round 1 — Baseline prototype review

**Result: NOT APPROVED.** The prototype had a broad page map and sample dashboards, but lacked a visible plan-state control, feature entitlement behavior, a plan comparison surface, and a way to distinguish a feature lock from missing source data. Mobile top-bar density also needed attention. Commercial and billing state needed a stronger “proposed / no live payment” disclosure.

**Blocking findings**
- A user could not test how the ten intelligence features change across Free Preview, Starter, Growth, Pro and Business.
- “Feature not included” and “feature included but missing data” were not separately represented.
- The prototype did not visibly explain that core records, uploads, corrections, posting, exports and deletion must remain accessible across plans.
- Plan names and access rules could be mistaken for approved commercial terms.
- The mobile header had too many controls competing for limited width.
- No live browser/device or real-user test evidence existed.

### Remediation applied

1. Added a **Plan & feature access** page with five proposed plan cards.
2. Added a local **demo plan selector** so reviewers can switch plans without real billing.
3. Added entitlement previews for all ten intelligence features:
   - Starter: Supplier Price Intelligence, Product Profitability and basic Expense Leak.
   - Growth: Profit Leakage, Customer Retention, Cash Flow, advanced Expense Leak, Smart Purchasing and limited Decision Assistant.
   - Pro: full Decision Assistant.
   - Business: Employee Productivity and Complaint Analysis.
4. Locked features now show a preview, required source data, minimum plan and a plan-comparison action; their sample metrics are hidden in the locked state.
5. Added a local **demo data readiness** selector. When an included feature has missing data, the page shows **Needs setup**, explains required inputs and links to Upload Centre rather than showing an upgrade paywall.
6. Added explicit guardrails that core operational data actions remain available and that plans/prices/quotas are not approved; no payment integration exists.
7. Tightened the mobile header and selector layout.

### Round 2 — Re-review after remediation

**Result: PASS for static prototype scope.** The 100 synthetic personas were re-run against the same scenario set. The main plan/data-state confusion identified in Round 1 is now represented in the prototype.

| Review dimension | Round 1 | Round 2 |
|---|---|---|
| Understandable navigation | Partial | Pass by source inspection |
| Ten intelligence feature discoverability | Pass | Pass |
| Plan-aware locked preview | Fail | Pass by source inspection |
| Included-but-missing-data state | Fail | Pass by source inspection |
| Core-record access guardrail | Not visible | Visible on Plan & feature access |
| Proposed commercial terms disclosed | Partial | Pass |
| Mobile header density | Needs work | CSS mitigation added; device test pending |
| Real user validation | Not run | Not run |
| Browser/device interaction test | Not run | Not run |

## 5. Architect review

**Simulated architect verdict: PASS for the current clickable-prototype iteration, with conditions.**

The prototype now expresses the correct product-level separation:
- Navigation and intelligence feature discovery are not hidden.
- Subscription entitlement and data readiness are separate states.
- Missing data is a setup problem, not a paywall.
- Core operational records are not intended to be subscription-hostage.
- Sample metrics and non-production behavior are disclosed.
- Purchase, cash-flow, retention, employee and complaint insights retain their source-data prerequisites.
- No live billing, payment, database, OCR or AI execution is implied.

### Architect conditions still open

These are not waived by a simulated review:
1. Open the prototype in current Chrome on desktop and Android Chrome; test every navigation item and all five plan states.
2. Test narrow widths, text zoom, keyboard navigation and a screen reader.
3. Validate all plan/data-state combinations manually, including switching plans while on a locked feature.
4. Conduct moderated sessions with actual small-business owners before treating the design as validated.
5. Obtain product-owner approval of the clickable prototype before production application coding.
6. Keep the proposed plan names, prices, quotas and entitlements unapproved until commercial decisions are made.
7. Treat server-side entitlements and tenant authorization as mandatory architecture requirements; front-end demo gating is not security.

## 6. Static technical checks performed

- Retrieved the updated prototype from the public GitHub repository.
- Parsed all four embedded JavaScript blocks with the JavaScript runtime using syntax compilation: **4/4 passed**.
- Confirmed the ten feature IDs, Plan & feature access page, plan selector and Needs setup state are present.
- Confirmed the prototype remains a static HTML demo with illustrative sample data.

**Not performed:** actual browser rendering, automated end-to-end clicks, Android device testing, accessibility audit, backend/API tests or real-user interviews. Do not interpret syntax checks as full QA.

## 7. Final decision

**Prototype iteration status: READY FOR OWNER REVIEW.**  
**Simulated architect gate: PASS WITH CONDITIONS.**  
**G1 product-owner approval: PENDING.**  
**Production coding: NOT AUTHORIZED until the owner approves the clickable prototype.**

The next meaningful validation is a real visual walkthrough on desktop and Android, followed by feedback from a small pilot group of actual shop owners. The synthetic panel should not be presented as a substitute for that research.
