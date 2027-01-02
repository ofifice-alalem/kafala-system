# SPEC.md — Phase 07: Executive Dashboards, Reports, Printing & Exports

- **Phase:** `phase_07_dashboards_reports`
- **Status:** `DONE`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Deliver the read-only executive dashboard, all **8** operational and financial reports with drill-down, clean RTL print views, and server-side Excel (`.xlsx`) & PDF (`.pdf`) exports gated by permissions and logged in `audit_logs`.
- **In Scope:**
  - **Executive Dashboard (`/dashboard`):** Accessible to all authenticated users; displays executive financial & operational KPIs **only** to users holding `dashboard.view` (other users see the standard welcome/role view without `403` on login). All KPIs are computed via bounded SQL aggregation (`SUM` / `COUNT` / `GROUP BY` — zero PHP loops over raw tables):
    - Sponsor unallocated balance (`ledger_balance`, `pending_reserved`, `available_to_spend`).
    - Allocated orphan entitlements, disbursed total, and restricted orphan balance.
    - Association general net balance (`association_general` only — strictly isolated from restricted buckets).
    - Actual total treasury cash (`sponsor_unallocated + orphan_restricted + association_general`, excluding internal transfers, plus `transfer_group_id` anomaly count).
    - Sponsored / unsponsored / ended orphan counts, orphans with pending disbursable balances, and active sponsorships with uncovered months (operational follow-up only, never sponsor debts per `BR-31`).
  - **8 Parameterized Reports (`/reports/{reportKey}` — paginated, bounded reads):**
    1. `orphans` — Orphans status, bracket, family, sponsorship & restricted balance summary.
    2. `sponsors` — Sponsors directory, active sponsorships count, status.
    3. `sponsor-accounts` — Sponsor unallocated `ledger_balance`, `pending_reserved`, `available_to_spend`.
    4. `allocations` — Sponsorship allocations by period, orphan & association shares.
    5. `deposits` — Sponsor cash deposit receipts by date/method/status.
    6. `uncovered-months` — Active sponsorships with uncovered calendar months (operational indicator only, zero debt).
    7. `expenses` — Association actual expenses by category and financial period (`status = 'posted' AND reversed_expense_id IS NULL`).
    8. `in-kind` — In-kind aid disbursements by year, aid type, family, and orphan.
  - **Drill-Down:** Clicking dashboard KPI cards navigates directly to the corresponding filtered report.
  - **Server-Side Exports (`GET /reports/{reportKey}/export?format=xlsx|pdf`):**
    - Uses **`openspout/openspout`** for streamed RTL `.xlsx` files, and **`barryvdh/laravel-dompdf`** + **`khaled.alshamaa/ar-php`** for Arabic RTL `.pdf` files. Printing is done directly from the exported PDF (no separate HTML print route/view).
    - Gated by `reports.export`, bounded via `chunkById` / hard row cap, and logged in `audit_logs` (`report.exported`).
- **Out of Scope:** Modifying transactional write paths, adding new database tables, or exposing `families.notes` in reports/exports to users lacking `families.view_notes`.

## 2. Owner-Approved Decisions (`2027-01-02` — FINAL)

1. **Export Stack & Printing:** `openspout/openspout` for streamed `.xlsx` files and `barryvdh/laravel-dompdf` + `khaled.alshamaa/ar-php` for Arabic `.pdf` files. Printing uses the exported PDF directly (no separate HTML print view).
2. **Dashboard Access:** `/dashboard` remains open to all authenticated users; financial/executive KPIs render only when `dashboard.view` is granted.

## 3. Requirements

- **R1 (Authoritative SQL Dashboard KPIs):** Dashboard separates `sponsor_unallocated` (`ledger_balance`, `pending_reserved`, `available_to_spend`), allocated orphan entitlements, disbursed, `orphan_restricted`, `association_general` net balance, and total actual cash cleanly using SQL aggregations (never double-counting internal transfers or treating uncovered months as debts).
- **R2 (8 Paginated Reports & Drill-Down):** All 8 reports support period/date/status filtering, server-side pagination (`paginate(25)`), and zero N+1 or unbounded queries (`FRAMEWORK/CORE/DATA_AND_SECURITY.md`).
- **R3 (Server-Side XLSX & PDF Exports + Audit):** `GET /reports/{reportKey}/export` validates `format` (`xlsx` or `pdf`), enforces `reports.export` (`403` otherwise), generates valid `.xlsx` (OpenSpout) or Arabic `.pdf` (DomPDF + `ar-php`) with bounded streaming, and writes `audit_logs` (`report.exported`).
- **R4 (Sensitive Data Protection & Print):** `families.notes` is never leaked in reports or exports; print views use clean RTL layout with tabular numerals and MIRAGE tokens (`NO_RAW_HEX`).

## 4. Dependencies & Prerequisites

- **Prior phases required:** `phase_04_entitlements_disbursements`, `phase_05_expenses_treasury`, `phase_06_in_kind_aid` (`DONE`).
- **Packages to install (in `S3` or `S1`):** `openspout/openspout`, `barryvdh/laravel-dompdf`, `khaled.alshamaa/ar-php`.
- **Docs required:** `BUSINESS_RULES.md` (`BR-12`–`BR-14`, `BR-25`, `BR-26`, `BR-31`, `BR-32`, `BR-35`, `BR-36`), `DATABASE.md`, `ARCHITECTURE.md`.

## 5. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `composer.json` / `composer.lock` — add `openspout/openspout`, `barryvdh/laravel-dompdf`, `khaled.alshamaa/ar-php`.
  - `database/seeders/RoleSeeder.php` — grant `dashboard.view`, `reports.view`, `reports.export` to `management_auditor` (preserving existing roles & permissions).
  - `app/Services/` (`DashboardSummaryService`, `ReportQueryService`, `ReportExportService`), `app/Http/Controllers/` (`DashboardController`, `ReportController`), `resources/views/reports/` (Blade PDF template), `routes/web.php`, `tests/Feature/`.
  - `resources/js/` — `Dashboard/Index.tsx`, `Reports/Index.tsx`, `Reports/Print.tsx`, and nav link in `AppShell.tsx`.
- **Do Not Modify:** Transactional write paths (`receipts`, `sponsorship_allocations`, `disbursements`, `association_expenses`, `in_kind_aid`), existing migrations, or shared `FRAMEWORK/` / `DESIGN_SYSTEM/`.

## 6. Data, Security, and Contract Impact

- **Data / Schema:** None (read-only aggregation layer over existing tables).
- **Permissions (`BR-26`, `BR-36`):** `dashboard.view`, `reports.view`, `reports.export`.
- **Routes:**
  - `GET /dashboard` (authenticated; executive KPIs gated by `dashboard.view`)
  - `GET /reports` / `GET /reports/{reportKey}` (`permission:reports.view`)
  - `GET /reports/{reportKey}/export` (`permission:reports.export`)
- **UI Reuse:** `AppShell`, `PageHeader`, `StatCard`, `Card`, `Tabs`, `DataTable`, `Pagination`, `Button`, `FormField`, `Input`, `Select`, `StatusBadge`, `EmptyState`, `Alert`.

## 7. Execution Slices *(check off sequentially as each passes verification)*

- [x] **S1 — Dashboard KPIs, 8 Report Queries & Reconciliation Tests:** Implement `DashboardSummaryService` and `ReportQueryService` (strict SQL aggregations + `paginate(25)`, zero N+1), `DashboardController`, `ReportController` (`index`/`show`), `RoleSeeder` permissions, routes, and Feature tests reconciling dashboard/report figures against active & reversed transactions.
- [x] **S2 — Dashboard & Reports Hub React UI:** Build `Dashboard/Index.tsx` (permission-gated executive KPIs + drill-down links), `Reports/Index.tsx` (8 report tabs + filters + pagination + Excel/PDF export buttons), and `AppShell.tsx` nav link.
- [x] **S3 — Server-Side XLSX (OpenSpout) & PDF (DomPDF + ar-php) Exports & Full Verification:** Install packages, implement `ReportExportService` + Blade Arabic PDF template + `GET /reports/{reportKey}/export` (`403` guard + `audit_logs` `report.exported`), write export tests, and run full PHPUnit, `tsc`, Vitest, `npm run build`, and `NO_RAW_HEX`.

## 8. Acceptance Criteria

- [x] **AC1 (R1):** Dashboard matches underlying `receipts`, `sponsorship_allocations`, `sponsor_account_transactions`, `sponsor_balance_dispositions`, `disbursements`, `association_expenses`, and `treasury_transactions` sums exactly (actual cash = `sponsor_unallocated + orphan_restricted + association_general`, internal transfers net to `0.00`).
- [x] **AC2 (R2):** All 8 reports return accurate, paginated, filterable data; clicking dashboard KPIs opens the corresponding filtered report; uncovered months are never labeled as sponsor debts (and detect `AMENDMENT-2027-02` rate-rise shortfalls).
- [x] **AC3 (R3):** Unauthorized export returns `403`; authorized `.xlsx` (OpenSpout) and `.pdf` (DomPDF + `ar-php`) exports return valid downloadable files and write `audit_logs` (`report.exported`).
- [x] **AC4 (R4):** Arabic PDF export/print layout is clean and RTL-aligned with `NO_RAW_HEX` on UI; `families.notes` is never leaked in reports or exports.

## 9. Required Tests & Verification

- **Feature tests:** Dashboard math reconciliation across active & reversed entries, all 8 reports & filters, uncovered-months zero-debt check, `dashboard.view` / `reports.view` / `reports.export` permission guards (`403`), valid `.xlsx` and `.pdf` export downloads + `audit_logs` verification, zero `families.notes` leakage.
- **Verification commands:** `php artisan test`, `npx tsc --noEmit`, `vitest`, `npm run build`, `NO_RAW_HEX`.

## 10. Review Checklist

- [x] All dashboard and report queries use SQL aggregations / bounded reads (`paginate` / `limit` / `chunkById`).
- [x] `sponsor_unallocated` and `orphan_restricted` balances never merged into `association_general`; uncovered months never labeled as debts.
- [x] `families.notes` excluded from reports and exports.
- [x] Every export writes an `audit_logs` entry (`report.exported`).
- [x] No raw hex colors and zero changes to transactional write services.

## 11. Completion Conditions

Phase may be marked `DONE` only when all acceptance criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 12. Verification Log

- **Checks run (`2027-01-02`):**
  - `php artisan test`: `155/155` passed (`2,323` assertions) + `DashboardAndReportsTest` re-run (`3/3`, `164` assertions) after PDF header fix.
  - `npx tsc --noEmit`: `0` errors; `vitest`: `18/18` files (`46/46` tests) passed; `npm run build`: passed; `NO_RAW_HEX=OK`.
- **Verdict:** `PASS` (`0 Critical / 0 Major / 0 Minor` open findings)
- **Notes / Open items:** None. Phase 07 closed; all v1 phases (`00`–`07`) are now `DONE`.
