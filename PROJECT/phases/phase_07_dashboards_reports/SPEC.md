# SPEC.md — Phase 07: Executive Dashboards, Reports, Printing & Exports

- **Phase:** `phase_07_dashboards_reports`
- **Status:** `DRAFT`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Deliver the monthly/custom-period executive dashboard, all required operational and financial reports, clean print views, and permission-gated PDF/Excel exports with audit logging.
- **In Scope:**
  - `GET /dashboard/summary`: sponsor unallocated balance (`ledger_balance`, `pending_reserved`, `available_to_spend`), allocated orphan entitlements, disbursed, restricted orphan balance, association-available surplus, actual total cash (3-bucket sum excluding internal transfers, verifying balanced `transfer_group_id` groups), sponsored/unsponsored counts, sponsors with uncovered months (operational follow-up, never debts), orphans with pending balances.
  - Parameterized reports (`orphans`, `sponsors`, `sponsor-accounts`, `allocations`, `deposits`, `uncovered-months`, `expenses`, `in-kind`) matching approved business rules (`BR-12`–`BR-14`, `BR-31`–`BR-32`).
  - Drill-down from summary metrics to underlying records (e.g., uncovered months → sponsors & linked orphans for operational follow-up).
  - Print-friendly layouts preserving numeric clarity and RTL formatting.
  - Server-side PDF & Excel export routes gated by `reports.export` and recorded in `audit_logs`.
- **Out of Scope:** Modifying transactional rules or introducing external BI platforms.

## 2. Requirements

- **R1:** Dashboard separates sponsor unallocated balance, allocated orphan entitlement, disbursed, restricted orphan balance, association-available surplus, and total actual cash cleanly (never double-counting internal transfers or treating uncovered months as debts).
- **R2:** Reports support date/period filtering and pagination (bounded reads).
- **R3:** PDF/Excel exports respect user permissions and write an `audit_logs` record (`report.exported`).
- **R4:** Sensitive orphan/family data obeys role permissions in both screen views and exported files.

## 3. Dependencies & Prerequisites

- **Prior phases required:** `phase_04_entitlements_disbursements`, `phase_05_expenses_treasury`, `phase_06_in_kind_aid` (`DONE`).
- **Docs required:** `BUSINESS_RULES.md`, `DATABASE.md`, `ARCHITECTURE.md`, `DESIGN_SYSTEM/DOCUMENTATION/`.

## 4. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `app/`, `routes/web.php`, `tests/Feature/` — read-only query/report services, export generators (PDF/Excel), dashboard controller.
  - `resources/js/` — dashboard Inertia page, reports hub with `Tabs`, print views, export triggers.
- **Do Not Modify:** Transactional write paths (`receipts`, `disbursements`, `association_expenses`), shared `FRAMEWORK/` or `DESIGN_SYSTEM/`.

## 5. Data, Security, and Contract Impact

- **Data / Schema:** None (read-only aggregation layer over existing tables).
- **Security:** `dashboard.view`, `reports.view`, `reports.export` enforced server-side; audit log every export.
- **Routes:** `/dashboard`, `/reports/{reportKey}`, `/reports/{reportKey}/export`.
- **UI Reuse:** `StatCard`, `ConnectedKpiBar`, `OpenKpiStrip`, `Tabs`, `DataTable`, `Pagination`, `Drawer` (filters), `DatePicker`, `Button`, `AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`.

## 6. Execution Slices *(check off sequentially as each passes verification)*

- [ ] **S1 — Report Query Layer:** Define authoritative read-only queries for dashboard summary and all 6 reports (preventing N+1 and unbounded reads).
- [ ] **S2 — Accuracy Verification:** Write tests reconciling dashboard/report figures against raw active and reversed transactions.
- [ ] **S3 — Dashboard & Reports UI:** Build executive dashboard (quiet KPIs) and reports hub with `Tabs`, `Drawer` filters, drill-downs, and `Pagination`.
- [ ] **S4 — Print, PDF & Excel Exports:** Add print-ready views and permission-gated PDF/Excel export routes logging `report.exported` in `audit_logs`.
- [ ] **S5 — Final Regression & Visual Check:** Run full test suite + verify Light/Dark and print layouts cleanly.

## 7. Acceptance Criteria

- [ ] **AC1 (R1):** Dashboard matches underlying `receipts`, `sponsorship_allocations`, `sponsor_account_transactions`, `sponsor_balance_dispositions`, `disbursements`, `association_expenses`, and `treasury_transactions` sums exactly (actual cash = `sponsor_unallocated + orphan_restricted + association_general`, internal transfers net to `0.00`).
- [ ] **AC2 (R2):** Clicking uncovered/restricted/unallocated totals opens the corresponding filtered detail report.
- [ ] **AC3 (R3):** Unauthorized export returns `403`; authorized export downloads valid PDF/Excel and records `audit_logs`.
- [ ] **AC4 (R4):** Print layout is clean, RTL-aligned, with tabular numerals and no clipped UI chrome.

## 8. Required Tests & Verification

- **Feature tests:** Dashboard math accuracy against seeded data across reversed & active entries, uncovered-months drill-down (zero debt), export `403` guard, audit log written on export.
- **Manual/Visual check:** Verify dashboard and print view in both Light and Dark modes.

## 9. Review Checklist

- [ ] No N+1 query issues or unbounded report reads.
- [ ] `sponsor_unallocated` and `orphan_restricted` balances never merged into association surplus; uncovered months never labeled as sponsor debts.
- [ ] Quiet luxury KPI styling respected (no filler badges/captions).

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 11. Verification Log

- **Checks run:** `<pending>`
- **Verdict:** `<pending>`
- **Notes / Open items:** `<pending>`
