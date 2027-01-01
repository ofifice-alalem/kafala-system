# SPEC.md — Phase 05: Association Expenses, Aggregate Salaries & Treasury Isolation

- **Phase:** `phase_05_expenses_treasury`
- **Status:** `DRAFT`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Manage configurable association expense categories, effective-dated monthly allocations, aggregate expense payments (including **aggregate salaries with zero individual employee records**), budget-overrun controls, surplus/deficit calculation, and the unified treasury ledger strictly isolating orphan-restricted vs. association-available funds.
- **In Scope:**
  - Migrations & models: `expense_categories`, `expense_category_allocations`, `association_expenses`.
  - Multiple partial expense payments per category and financial month (`BR-21`).
  - Separate `billing_year`/`billing_month` from `payment_date` (`BR-20`).
  - Overrun detection & required approver (`is_overrun`, `overrun_approved_by`) without silently inflating allocations (`BR-22`).
  - Treasury summary & append-only ledger routes (`GET /treasury`, `GET /treasury/transactions`) keeping **`sponsor_unallocated`**, **`orphan_restricted`**, and **`association_general`** strictly isolated (`BR-14`), separating physical cash flows from balanced internal transfers (`is_internal_transfer`), and verifying transfer-group balance (`SUM(in) = SUM(out)` per `transfer_group_id`). *(General treasury ledger UI belongs to Phase 05, not Phase 03 `S6`.)*
  - Non-destructive expense reversal (`POST /association-expenses/:id/reverse`).
  - React screens for categories, allocations, monthly expenses (with drill-down into partial payments), and treasury overview.
- **Out of Scope:** Individual employee records, individual salaries, or HR payroll sheets (`BR-19`).

## 2. Requirements

- **R1:** Expense categories are configurable (add/edit/deactivate) including the aggregate salaries category (`is_aggregate_salary = true`).
- **R2:** Monthly allocations are effective-dated and never retroactively modify past months (`BR-23`).
- **R3:** Recording two partial payments (`3000` + `7000`) under the same category and month reports `10000` actual spend with drill-down to both vouchers (`BR-21`).
- **R4:** Exceeding a monthly allocation triggers `is_overrun = true` and requires authorized approval (`BR-22`).
- **R5:** Surplus calculation equals `association_general inflows (from allocations + explicit sponsor donations) - association_general outflows` and **never** includes `orphan_restricted` or `sponsor_unallocated` balances (`BR-14`).
- **R6:** Zero employee names or individual salary fields exist anywhere in this module (`BR-19`).

## 3. Dependencies & Prerequisites

- **Prior phases required:** `phase_03_collections_receipts` (`DONE`).
- **Docs required:** `BUSINESS_RULES.md` (`BR-14`, `BR-18`–`BR-23`), `DATABASE.md` (tables 6, 8, 19–20), `ARCHITECTURE.md`.

## 4. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `app/`, `database/`, `routes/web.php`, `tests/Feature/` — migrations/models/services/policies/controllers for `expense_categories`, `expense_category_allocations`, `association_expenses`, `treasury` summary/ledger.
  - `resources/js/` — expenses & allocations Inertia pages, partial payment drill-down, treasury dashboard.
- **Do Not Modify:** `receipts`, `disbursements`, orphan balances, shared `FRAMEWORK/` or `DESIGN_SYSTEM/`.

## 5. Data, Security, and Contract Impact

- **Data / Schema:** `expense_categories`, `expense_category_allocations`, `association_expenses`.
- **Security:** Separate `expenses.create`, `expenses.approve_overrun`, and `expenses.reverse` permissions; immutable posted entries.
- **Routes:** `/expense-categories`, `/expense-allocations`, `/association-expenses`, `/association-expenses/{expense}/reverse`, `/treasury`.
- **UI Reuse:** `ConnectedKpiBar`, `OpenKpiStrip`, `DataTable`, `Tabs`, `Drawer`, `Dialog`, `DatePicker`, `Select`, `Alert` (`warning` for overrun), `ToastContainer`.

## 6. Execution Slices *(check off sequentially as each passes verification)*

- [ ] **S1 — Categories & Allocations:** Create `expense_categories` (including `is_aggregate_salary`) and effective-dated `expense_category_allocations`.
- [ ] **S2 — Expenses & Partial Payments:** Create `association_expenses` separating `(billing_year, billing_month)` from `payment_date`, supporting partial payments and drill-down.
- [ ] **S3 — Overrun Approval & Reversal:** Enforce `is_overrun`, `overrun_approved_by`, alert generation, and atomic `POST /association-expenses/{expense}/reverse`.
- [ ] **S4 — Treasury Summary & Bucket Isolation:** Implement authoritative treasury summary strictly isolating `orphan_restricted` from `association_general` surplus/deficit.
- [ ] **S5 — UI & Integration Verification:** Build expenses, allocations, and treasury Inertia pages; run math, isolation, reversal, and prior-phase regression tests.

## 7. Acceptance Criteria

- [ ] **AC1 (R1/R6):** Aggregate salaries category records total monthly vouchers with no employee table or field.
- [ ] **AC2 (R2):** Changing monthly allocation starting next month leaves previous months' comparisons unchanged.
- [ ] **AC3 (R3):** Two partial payments (`3000` + `7000`) sum to `10000` with `0` remaining against a `10000` allocation, showing both vouchers on drill-down.
- [ ] **AC4 (R4):** Payment causing total spend to exceed allocation requires overrun approval and flags `is_overrun = true`.
- [ ] **AC5 (R5):** Given `20000` association inflow, `17000` expenses, `435` un-disbursed orphan funds, and `200` sponsor unallocated balance, surplus is **`3000`** (NOT `3435` or `3635`).

## 8. Required Tests & Verification

- **Feature tests:** Partial payment aggregation, period vs. payment date separation, effective-dated allocation history, overrun approval guard, treasury bucket isolation (`orphan_restricted` excluded from surplus), reversal atomicity.

## 9. Review Checklist

- [ ] No HR/employee payroll fields accidentally added.
- [ ] Treasury summary strictly separates `sponsor_unallocated`, `orphan_restricted`, and `association_general` (and excludes internal transfers from net cash inflow totals).
- [ ] Audit logs recorded for allocation changes, expenses, overrun approvals, and reversals.

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 11. Verification Log

- **Checks run:** `<pending>`
- **Verdict:** `<pending>`
- **Notes / Open items:** `<pending>`
