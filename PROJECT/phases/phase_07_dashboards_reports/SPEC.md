# SPEC.md — Phase 07: Executive Dashboards, Reports, Printing & Exports

- **Phase:** `phase_07_dashboards_reports`
- **Status:** `DRAFT`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Deliver the monthly/custom-period executive dashboard, all required operational and financial reports, clean print views, and permission-gated PDF/Excel exports with audit logging.
- **In Scope:**
  - `GET /dashboard/summary`: due, collected, uncollected, disbursed, restricted orphan balance, sponsored/unsponsored counts, overdue sponsors count, orphans with pending balances.
  - Parameterized reports (`orphans`, `sponsors`, `collections`, `arrears`, `expenses`, `in-kind`) matching Section 16 of the master spec.
  - Drill-down from summary metrics to underlying records (e.g., uncollected → overdue sponsors & linked orphans).
  - Print-friendly layouts preserving numeric clarity and RTL formatting.
  - Server-side PDF & Excel export routes gated by `reports.export` and recorded in `audit_logs`.
- **Out of Scope:** Modifying transactional rules or introducing external BI platforms.

## 2. Requirements

- **R1:** Dashboard separates due, collected, uncollected, disbursed, restricted orphan balance, and association-available surplus cleanly.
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

- [ ] **AC1 (R1):** Dashboard matches underlying `receipts`, `disbursements`, `association_expenses`, and `treasury_transactions` sums exactly (e.g., `70,000` due − `61,000` collected = `9,000` uncollected).
- [ ] **AC2 (R2):** Clicking uncollected/restricted totals opens the corresponding filtered detail report.
- [ ] **AC3 (R3):** Unauthorized export returns `403`; authorized export downloads valid PDF/Excel and records `audit_logs`.
- [ ] **AC4 (R4):** Print layout is clean, RTL-aligned, with tabular numerals and no clipped UI chrome.

## 8. Required Tests & Verification

- **Feature tests:** Dashboard math accuracy against seeded data across reversed & active entries, arrears drill-down, export `403` guard, audit log written on export.
- **Manual/Visual check:** Verify dashboard and print view in both Light and Dark modes.

## 9. Review Checklist

- [ ] No N+1 query issues or unbounded report reads.
- [ ] Orphan-restricted balances never merged into association surplus.
- [ ] Quiet luxury KPI styling respected (no filler badges/captions).

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 11. Verification Log

- **Checks run:** `<pending>`
- **Verdict:** `<pending>`
- **Notes / Open items:** `<pending>`
