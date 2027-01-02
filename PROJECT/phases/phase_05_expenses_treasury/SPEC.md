# SPEC.md — Phase 05: Association Expenses & Treasury Overview

- **Phase:** `phase_05_expenses_treasury`
- **Status:** `DONE`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Provide a **simple actual-expense recording and reporting system** for the association's operational expenses (including aggregate salaries with zero individual employee records), strictly reusing the existing three-bucket treasury ledger (`association_general` only). This is **not** a budgeting, financial-planning, or financial-control system.
- **In Scope:**
  - **General Expense Categories (`expense_categories`):** Create, edit, activate, and deactivate reusable general categories (e.g., rent, salaries, electricity & water, internet & communications, maintenance, office supplies). Categories are not tied to any month or year.
  - **Independent Actual Expense Recording (`association_expenses`):** Record each actual payment as an independent record containing a server-generated unique `voucher_number`, category, financial period `(billing_year, billing_month)`, actual payment date (`payment_date`), payment method (`payment_method_id`), amount (`<= available association_general balance`), optional description (`notes`), recording user (`created_by`), and automatic recording timestamp (`created_at`).
  - **Repeated Category/Month Entries (`BR-21`):** Multiple independent expense records for the same category and financial month are explicitly allowed without linking records together.
  - **Three Distinct Historical Dates (`BR-20`):** Preserve `(billing_year, billing_month)`, `payment_date`, and `created_at` separately so historical reports never confuse the expense period with the payment or recording date.
  - **Non-Destructive Expense Reversal (`BR-18`):** `POST /association-expenses/{expense}/reverse` preserves the original row (`status = 'reversed'`), creates a linked reversal row (`UNIQUE reversed_expense_id`), posts a compensating `treasury_transactions` entry (`direction = 'in'`, `fund_bucket = 'association_general'`, `transaction_type = 'expense_reversal'`, `is_internal_transfer = false`), requires a reason, prevents duplicate/invalid reversals, and writes `audit_logs`.
  - **Simple Monthly & Annual Expense Reports:** Aggregate active posted (`status = 'posted'`, non-reversed) expense records to show monthly totals, totals grouped by category (and record count where helpful), annual total per category, and overall annual total.
  - **Treasury Overview (`GET /treasury`, `GET /treasury/transactions`):** Read-only view reusing `treasury_transactions` to display the three isolated fund buckets (`sponsor_unallocated`, `orphan_restricted`, `association_general`), separating physical cash flows from balanced internal transfers (`is_internal_transfer`), and showing `association_general` net balance without ever mixing restricted funds (`BR-12`–`BR-14`).
  - **Minimal Forward Migration:** Add `UNIQUE (reversed_expense_id)`, `CHECK (amount > 0)`, `CHECK (reversed_expense_id IS NULL OR reversed_expense_id <> id)` (with SQLite triggers), and reporting index `(billing_year, billing_month, expense_category_id, status)` on existing table `association_expenses`. **Never recreate existing tables** and **never add a unique constraint on `(expense_category_id, billing_year, billing_month)`**.
- **Explicitly Out of Scope (v1):**
  - Monthly or annual budgets, category allocations, or spending limits (`expense_category_allocations` table remains unused in v1; `BR-22`/`BR-23`/`Workflow H` excluded per Amendment `2027-01-02`).
  - Allocated, spent, and remaining balance calculations.
  - Budget overrun detection, alerts (`budget_overrun`), or overrun approval workflows (`is_overrun` and `overrun_approved_by` remain unused defaults `false` / `NULL`).
  - Partial-payment workflows linking multiple payments to one expense.
  - Separate financial balances for individual expense categories.
  - Donation management, charitable-work workflows, or donation transfers outside existing Phase 03 sponsor dispositions.
  - Individual employee profiles, HR tables, or per-employee salary records (`BR-19`).
  - A separate treasury-management system or duplicate treasury ledger.

## 2. Requirements

- **R1 (Categories):** Authorized users can create, edit, activate, and deactivate general `expense_categories` (including the aggregate salaries category `is_aggregate_salary = true` with zero employee fields per `BR-19`). Deactivated categories remain visible in historical records/reports but cannot be selected for new expenses.
- **R2 (Independent Actual Expenses, Three Dates, Validation & Concurrency-Safe Balance Guard):** Recording an expense validates server-side that `amount > 0` (`DECIMAL(12,2)` BCMath), `billing_year >= 2000`, `billing_month` is `1..12`, `expense_category_id` is active (`is_active = true`), and `payment_method_id` is active (`is_active = true`). Inside a single `DB::transaction()`, it acquires `lockForUpdate()` on a dedicated `system_settings` anchor row (`treasury_association_general_lock`, created if absent via safe upsert/seed) to serialize concurrent deductions from `association_general`, computes available balance (`SUM(in) - SUM(out)` for `fund_bucket = 'association_general'`) with BCMath, and rejects with HTTP `422` if `amount > available balance` (preventing any negative balance under concurrency). On success, it generates a unique server-side `voucher_number` (with bounded unique-collision retry), creates one `association_expenses` row (`status = 'posted'`, `reversed_expense_id = NULL`) preserving `(billing_year, billing_month)`, `payment_date`, and `created_at` (`BR-20`), allows repeated `(expense_category_id, billing_year, billing_month)` entries (`BR-21`), and atomically posts one `treasury_transactions` outflow (`direction = 'out'`, `fund_bucket = 'association_general'`, `transaction_type = 'expense'`, `is_internal_transfer = false`, `reference_type = 'association_expense'`, `reference_id = expense.id`) + `audit_logs` (`BR-25`, `BR-35`).
- **R3 (Non-Destructive Single-User Reversal):** Any user holding `expenses.reverse` (including the user who recorded the expense; no second-user approval required) may reverse a posted expense inside a single `DB::transaction()` locking the target expense row (`lockForUpdate()`). Rejects already-reversed rows (`status !== 'posted'`) or reversal rows (`reversed_expense_id !== null`) with HTTP `409`. Creates a linked reversal row (`status = 'posted'`, `reversed_expense_id = original.id`, `UNIQUE`, copying `expense_category_id`, `payment_method_id`, `billing_year`, `billing_month`, `payment_date`, and `amount` from the original with a server-generated `voucher_number` and mandatory `reversal_reason`), marks the original `status = 'reversed'`, posts a compensating `treasury_transactions` entry (`direction = 'in'`, `fund_bucket = 'association_general'`, `transaction_type = 'expense_reversal'`, `is_internal_transfer = false`, `reference_type = 'association_expense'`, `reference_id = reversal.id`), and writes `audit_logs` (`BR-18`, `BR-25`).
- **R4 (Monthly & Annual Reports):** Aggregate **strictly** `association_expenses WHERE status = 'posted' AND reversed_expense_id IS NULL` (excluding both reversed originals and reversal rows) by `(billing_year, billing_month)` and `expense_category_id` using exact BCMath/SQL decimal sums (`BR-35`), presenting a monthly/annual matrix (categories × months × annual category total + monthly totals + grand annual total, plus optional entry counts).
- **R5 (Treasury Isolation):** Read-only treasury overview and ledger strictly separate `sponsor_unallocated`, `orphan_restricted`, and `association_general` (`BR-14`), distinguish physical cash flows from internal transfers (`BR-13`), and compute `association_general` net balance exclusively from `association_general` entries.
- **R6 (Authorization & Audit):** Every route and action enforces server-side permission-based RBAC (`BR-26`, `BR-36`) and writes immutable `audit_logs` (`BR-25`) on category changes, expense creation, and expense reversal.

## 3. Dependencies & Prerequisites

- **Prior phases required:** `phase_03_collections_receipts` (`DONE`).
- **Existing base tables reused (migrated in `phase_00` / amended in `phase_03`):** `expense_categories` (`000006`), `association_expenses` (`000019`), `treasury_transactions` (`000020` + `2027_01_02_000004`), `payment_methods` (`000003`), `audit_logs` (`000024`).
- **Docs required:** `BUSINESS_RULES.md` (`BR-12`–`BR-14`, `BR-18`–`BR-21`, `BR-25`, `BR-26`, `BR-35`, `BR-36`, Amendment `2027-01-02`), `DATABASE.md` (tables 6, 19, 20), `ARCHITECTURE.md`.

## 4. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `database/migrations/` — one minimal forward migration adding constraints/indexes to `association_expenses` only.
  - `app/Models/` — `ExpenseCategory`, `AssociationExpense` (reuse existing `TreasuryTransaction`).
  - `app/Policies/`, `app/Http/Requests/`, `app/Http/Controllers/`, `app/Services/` — `AssociationExpenseService` (record + reverse) and lightweight read queries for expense reports & treasury overview; reuse `AuditLogger`.
  - `routes/web.php`, `database/seeders/RoleSeeder.php` (seed `expenses_officer` role and granular Phase 05 permissions), `database/seeders/SystemSettingSeeder.php` (seed `treasury_association_general_lock` anchor key), `tests/Feature/`.
  - `resources/js/` — Inertia React pages for Expense Categories, Actual Expenses, Monthly/Annual Expense Report, and Treasury Overview (reusing MIRAGE `DESIGN_SYSTEM/`).
- **Do Not Modify:** `receipts`, `sponsorship_allocations`, `ReversalService` (the non-negative `association_general` guard applies to Phase 05 expense posting; any future balance check on Phase 03 allocation reversal is outside Phase 05 scope), `disbursements`, orphan/sponsor balances, `expense_category_allocations` (unused in v1), historical migrations, or shared `FRAMEWORK/` / `DESIGN_SYSTEM/`.

## 5. Data, Security, and Contract Impact

- **Data / Schema:** Reuse `expense_categories`, `association_expenses`, `treasury_transactions`; one minimal forward migration on `association_expenses` (`UNIQUE reversed_expense_id`, `CHECK amount > 0`, `CHECK reversed_expense_id <> id`, reporting index). No new tables; no `DELETE` routes.
- **Permissions (`BR-26`, `BR-36`):**
  - `expense_categories.view`, `expense_categories.manage`
  - `expenses.view`, `expenses.create`, `expenses.reverse`
  - `treasury.view`
- **Routes:**
  - `GET /expense-categories`, `POST /expense-categories`, `PATCH /expense-categories/{expenseCategory}`
  - `GET /association-expenses` (paginated), `POST /association-expenses`, `POST /association-expenses/{expense}/reverse`
  - `GET /association-expenses/reports` (monthly & annual category report)
  - `GET /treasury`, `GET /treasury/transactions` (paginated)
- **UI Reuse:** `ConnectedKpiBar`, `OpenKpiStrip`, `DataTable`, `Tabs`, `Drawer`, `Dialog`, `DatePicker`, `Select`, `Alert`, `ToastContainer`.

## 6. Owner-Approved Phase 05 Decisions (`2027-01-02` — FINAL)

1. **`voucher_number`:** Server-generated automatically (unique sequence with bounded collision retry, matching receipts and disbursements).
2. **`association_general` balance sufficiency:** Strictly enforced — reject any expense exceeding the available `association_general` balance (`SUM(in) - SUM(out)` for `fund_bucket = 'association_general'`). Negative `association_general` balances/deficits are not permitted.
3. **Reversal authorization (`expenses.reverse`):** Single-user permission-based — any user holding `expenses.reverse` (including the creator of the expense) may reverse it without requiring a second user.

## 7. Execution Slices *(check off sequentially as each passes verification)*

- [x] **S1 — Categories, Forward Migration, Expense Recording & Reversal:** Minimal forward migration on `association_expenses`, `ExpenseCategory` & `AssociationExpense` models/policies, `AssociationExpenseService` (record actual expense + atomic `association_general` outflow + non-destructive reversal + `audit_logs`), routes, and feature tests.
- [x] **S2 — Monthly/Annual Expense Reports & Treasury Overview Backend:** Simple monthly/annual expense aggregation query (grouped by category & month, including entry counts) and read-only three-bucket treasury overview/ledger queries (`GET /treasury`, `GET /treasury/transactions`), with feature tests for three-date separation, repeated category/month aggregation, and bucket isolation.
- [x] **S3 — Inertia React UI & Full Verification:** Build clean UI screens for Expense Categories, Actual Expenses (create/list/reverse), Monthly & Annual Report table, and Treasury Overview reusing `DESIGN_SYSTEM/`; run full PHPUnit, TypeScript, Vitest, build, and prior-phase regression checks.

## 8. Acceptance Criteria

- [x] **AC1 (R1):** General reusable categories can be created, edited, activated, and deactivated; aggregate salaries category records expenses with zero employee tables or fields (`BR-19`).
- [x] **AC2 (R2):** Recording two independent expenses under the same category and financial month (e.g., Electricity `300.00` on Jan 5 and `200.00` on Jan 25) succeeds without linking them, generates unique server-side `voucher_number`s (`EXP-YYMMDD-NNN`), posts two `association_general` outflows, and totals `500.00` (`BR-21`); attempting an expense exceeding available `association_general` balance (or using an inactive category/payment method) is rejected (`422`) with zero DB/treasury writes, serialized via the `treasury_association_general_lock` anchor.
- [x] **AC3 (R2):** Recording a January expense paid on Jan 28 and entered on Feb 5 preserves `billing_year/month = Jan`, `payment_date = Jan 28`, and `created_at = Feb 5`, and reports it under January (`BR-20`).
- [x] **AC4 (R3):** Reversing a posted expense (by any user holding `expenses.reverse`, including the creator) preserves the original row (`status = 'reversed'`), creates one reversal row (`UNIQUE reversed_expense_id`), posts a compensating `expense_reversal` (`in`, `association_general`) entry, writes `audit_logs`, excludes the reversed amount from monthly/annual totals, and rejects duplicate or reversal-of-reversal attempts (`409`).
- [x] **AC5 (R4/R5):** Monthly and annual reports aggregate strictly `status = 'posted' AND reversed_expense_id IS NULL` rows by category and month (never counting reversal rows); treasury overview strictly isolates `sponsor_unallocated`, `orphan_restricted`, and `association_general` and excludes internal transfers from physical cash inflow/outflow totals (`BR-13`, `BR-14`).
- [x] **AC6 (R6):** Unauthorized requests are rejected server-side (`403`), and all category updates, expense postings, and reversals write `audit_logs` (`BR-25`, `BR-26`, `BR-36`).

## 9. Required Tests & Verification

- **Feature tests:** Category CRUD/deactivation, repeated independent expenses in the same category/month, three-date preservation (`billing_year/month` vs. `payment_date` vs. `created_at`), monthly/annual report totals, atomic reversal & duplicate-reversal rejection, three-bucket treasury isolation (`orphan_restricted` and `sponsor_unallocated` never affected by expenses), RBAC enforcement, and audit log assertions.
- **Verification commands:** PHPUnit full suite, TypeScript check, Vitest, `npm run build`, and MariaDB migration verification.

## 10. Review Checklist

- [x] Zero budgeting, category allocation, spending-limit, or overrun-approval code/UI introduced.
- [x] Zero HR/employee payroll fields or tables introduced.
- [x] No unique constraint blocks repeated `(expense_category_id, billing_year, billing_month)` rows.
- [x] Three distinct dates (`billing_year`/`billing_month`, `payment_date`, `created_at`) preserved and used accurately in reporting.
- [x] Treasury overview strictly separates `sponsor_unallocated`, `orphan_restricted`, and `association_general` and reuses `treasury_transactions`.
- [x] Audit logs recorded for category changes, expense postings, and reversals.
- [x] No `DELETE` routes for posted expenses.

## 11. Completion Conditions

Phase may be marked `DONE` only when all acceptance criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 12. Verification Log

- **Checks run (`2027-01-02`):**
  - `php artisan test`: `146/146` passed (`2,054` assertions) after SQL aggregation & bounded-reads refactoring across Phases `00`–`05`.
  - Phase 05 suite after `EXP-YYMMDD-NNN` & MariaDB trigger fix: `13/13` passed (`141` assertions).
  - MariaDB `2027_01_05_000001_harden_association_expenses_table`: `migrate` → `rollback` → `migrate` passed cleanly; `RoleSeeder` & `SystemSettingSeeder` passed.
  - `npx tsc --noEmit`: `0` errors; `npm run build`: passed; `vitest`: `17/17` files (`43/43` tests) passed; `NO_RAW_HEX=OK`.
- **Verdict:** `PASS` (`0 Critical / 0 Major / 0 Minor` open findings)
- **Notes / Open items:** None. Phase 05 closed.
