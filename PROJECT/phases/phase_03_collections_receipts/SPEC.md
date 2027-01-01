# SPEC.md — Phase 03: Sponsor Accounts, Deposits, Explicit Allocations, Reversals & Treasury

- **Phase:** `phase_03_collections_receipts`
- **Status:** `DONE` *(Closed & verified `2027-01-01`: `S1`–`S6` + `AMENDMENT-2027-02` [`AM2-S1`–`AM2-S3`], `AC1`–`AC7`, `AM2-AC1`–`AM2-AC6`; independent `REVIEW = PASS WITH MINOR NOTES`, `0 Critical / 0 Major / 1 Minor [m-2 accepted v1 limitation]`, commit `872d748`)*
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Implement independent sponsor unallocated financial accounts with an append-only ledger and pending balance reservations, actual cash deposit receipts with server-generated numbering, explicit internal allocations to eligible orphans and full calendar billing months using historical age brackets and effective-dated rates, safe Unallocate-First reversals, explicit residual balance dispositions (`refund` / `donation` / `pending`), and balanced three-bucket treasury integration (`sponsor_unallocated`, `orphan_restricted`, `association_general`) grouped by `transfer_group_id`.
- **In Scope:**
  - Forward migrations only (reusing all existing 25 base tables — **zero recreation, zero edits to historical migrations**):
    - New tables: `sponsor_account_transactions` (table 26), `sponsorship_allocations` (table 27), `sponsor_balance_dispositions` (table 28).
    - Forward amendments to existing tables: `receipts` (nullable share totals, `UNIQUE reversed_receipt_id`, `CHECK total_amount > 0`, `CHECK reversed_receipt_id <> id`), `receipt_items` (nullable `receipt_id`, added `allocation_id` + `sponsor_id`, XOR exclusive-parent constraint, exact-sum constraint, preserving `active_collection_key` UNIQUE guard and Phase 04 `disbursement_items.receipt_item_id` FK), `treasury_transactions` (add `sponsor_unallocated` bucket, internal/refund/donation transaction types, `is_internal_transfer`, `transfer_group_id`, `reversed_transfer_group_id`, `UNIQUE (transaction_type, fund_bucket, direction, reference_type, reference_id)`, nullable `payment_method_id` for internal transfers, `CHECK amount > 0`) — all SQLite `3.43.2` table rebuilds (`receipts`, `receipt_items`, `treasury_transactions`) follow the `P2-CORR-1` safe outside-transaction `PRAGMA foreign_keys` + `PRAGMA foreign_key_check` pattern with populated-data `down()` rollback guards.
  - Shared authoritative `SponsorAccountBalance` contract (`ledger_balance`, `pending_reserved`, `available_to_spend`).
  - Independent sponsor deposit posting (`SponsorDepositService`) + server-side `ReceiptNumberGenerator` (bounded retry on unique-number collision only) + printable deposit receipt.
  - Eligible billing-month calculation (last actually covered month, uncovered months as operational indicators with zero debt), explicit first billing month handling, returning active sponsor & new sponsor coverage rules, full calendar months (no proration), and historical age-bracket + rate resolution evaluated at the billing-month reference date.
  - Explicit atomic multi-orphan / multi-month allocation (`SponsorshipAllocationService`) deducting from `available_to_spend` and posting balanced internal treasury transfers sharing one `transfer_group_id` (zero net cash impact).
  - Separate non-destructive full reversals: allocation reversal (`allocations.reverse`, blocked if any included line is disbursed in Phase 04) and deposit receipt reversal (`receipts.reverse`, Unallocate-First, blocked if `available_to_spend < receipt.total_amount`).
  - Explicit sponsor residual balance disposition (`refund`, `donation`, `pending` with full amount reservation) after sponsorship termination without silent forfeiture or automatic donation.
  - React/MIRAGE UI for sponsor account balance/ledger, deposits, printable deposit receipt, allocation builder, reversals, residual balance dispositions, and live timeline binding (`AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`).
- **Out of Scope:**
  - Phase 04 disbursement workflows (payouts to guardians, scanned signature attachments).
  - Phase 05 expense categories, `sponsorship_rate_items`, monthly budgets, aggregate expenses/salaries, and **general treasury ledger/reporting UI** *(belongs to Phase 05 / Phase 07; Phase 03 creates all required `treasury_transactions` records and exposes sponsor-level balance/ledger UI only)*.
  - Third-party payer accounts or workflows (physical delivery by another person is recorded under the registered sponsor).
  - Sponsor receivables/debt accounting, automatic monthly entitlement generation, automatic allocation of residual funds, daily proration, pause/resume workflows, partial allocation reversals, partial deposit reversals, and reversal of already-`executed` refunds/donations in v1.

## 2. Mandatory Business Model & Requirements

- **R1 — Independent Sponsor Account & Deposit (`BR-12`, `BR-13`, `BR-15`, `BR-33`):** Every cash payment is recorded as a deposit receipt belonging to **one** registered sponsor, increasing `ledger_balance` via an append-only ledger `credit` and recording a single physical cash `in` into `treasury_transactions` (`sponsor_unallocated`, `is_internal_transfer = false`, `transfer_group_id = NULL`). Deposits **never** auto-assign to any orphan or billing month.
- **R2 — Three Separate Financial Concepts & Pending Reservation (`BR-12`, `BR-13`, `BR-14`, `BR-32`, `BR-33`):**
  - Keep strictly separated: (1) **sponsor unallocated balance** (`ledger_balance`, `pending_reserved`, `available_to_spend = ledger_balance - pending_reserved`), (2) **allocated orphan entitlement** (disbursed vs. undistributed), and (3) **actual treasury cash**.
  - Allocations and donations are balanced internal transfers (`is_internal_transfer = true`, shared `transfer_group_id`, `SUM(in) = SUM(out)`) with zero net effect on total cash.
  - A `pending` disposition reserves its full amount (`pending_reserved`) without writing ledger/treasury rows; reserved funds cannot be allocated, refunded, donated, or consumed by deposit reversal until explicitly executed (consuming reservation once) or cancelled (releasing reservation once).
- **R3 — No Sponsor Debts / Uncovered Months (`BR-27`, `BR-31`):** Missed payments never create sponsor receivables, orphan entitlements, or sponsorship termination. Uncovered months are displayed solely for operational awareness.
- **R4 — One Active Sponsor, Full Months & Coverage Rules (`BR-05`, `BR-06`, `BR-07`, `D1`–`D3`):** Only `active` sponsorships belonging to the funding sponsor can be allocated to (zero cross-sponsor leakage). Full calendar months only (no proration).
  - **`D1` & Benefit-Period / Contract Floor (`M-3`):** Minimum selectable first billing month is the calendar month containing **`orphans.benefit_start_date`** (`sponsorships.start_date` does not independently restrict it). For any new allocation on an active sponsorship, the target month must satisfy **`(billing_year, billing_month) >= (sponsorship.start_billing_year, sponsorship.start_billing_month)`** and **`>= (benefit_start_date.year, benefit_start_date.month)`**. After a previous ended sponsorship, a new sponsorship may cover eligible uncovered months strictly after the previous sponsorship's last successfully allocated billing month—never re-allocating an already-allocated month or preceding `orphans.benefit_start_date`. If `orphans.benefit_status = 'terminated'`, eligible uncovered historical months **up to and including** the calendar month of `orphans.benefit_end_date` remain allocatable (`(billing_year, billing_month) <= (benefit_end_date.year, benefit_end_date.month)`), while any month after `benefit_end_date` (or any month if `benefit_end_date IS NULL`) is rejected (`422`); allocations are never permitted outside the orphan's benefit period.
  - **`D2`:** *(SUPERSEDED by `AMENDMENT-2027-02` — see Phase 03 SPEC §9; text retained as historical record)* Allocation is permitted **only** for the **current calendar month** (computed server-side via **`App\Support\BusinessTimezone`** [`BusinessTimezone::now()`], defaulting to `Africa/Tripoli` via `APP_TIMEZONE` while keeping `app.timezone = 'UTC'` for timestamp storage; browser timezone ignored) and **eligible uncovered past months**. **Future billing months are rejected server-side** (advance deposits remain in `sponsor_unallocated`).
  - **`D3`:** Creating an active sponsorship immediately sets `orphans.sponsorship_status = 'sponsored'`, even when its selected first billing month is in the future.
  - **Last covered month** is strictly the latest `(billing_year, billing_month)` with an active row in `receipt_items` (`is_active = 1`) — never deposit, receipt, creation, or disbursement date. Ended sponsorships cannot be referenced for new allocations. Legacy sponsorships with `NULL` `start_billing_year`/`start_billing_month` must be explicitly completed via `PATCH /sponsorships/{sponsorship}/first-billing-month` before new allocations reference them (never inferred from `start_date`).
- **R5 — Per-Month Historical Age-Bracket & Rate Resolution + Exact Arithmetic (`BR-09`, `BR-35`, `D4`, `R-MAJ-4`, `M-1`):** Independently for **EACH** individual billing month being allocated, evaluate the orphan's age on the **first day of that billing month (`YYYY-MM-01`)** to resolve the applicable `age_bracket` and approved `sponsorship_rates` version effective for that month—**never** reusing the initial contract snapshot (`sponsorships.age_bracket_id`/`sponsorship_rate_id`) across later months without recalculation, and never using current age, end-of-month age, deposit date, or allocation date. **Preserve the Phase 02 inclusive age-bracket rule** (`min_age_years <= age <= max_age_years`, with `max_age_years IS NULL` open-ended), require configured active brackets within the same gender scope to be **non-overlapping**, and **reject ambiguous multiple matching brackets (or zero matches) with `HTTP 422`** (never pick arbitrarily). *Example (non-overlapping ranges `0–5` and `6–12`):* An orphan turns 6 on `2027-04-15`: April allocation evaluates age on `2027-04-01` (= 5 → `0–5` bracket & April rate); May allocation evaluates age on `2027-05-01` (= 6 → `6–12` bracket & May rate). Store exact rate/share snapshots on every `receipt_items` line. Use `DECIMAL(12,2)` and BCMath string-based math exclusively (zero floats).
- **R6 — Explicit Multi-Orphan Allocation (`BR-15`, `BR-16`, `BR-34`):** Deduct total allocated amount from `available_to_spend` (`available_to_spend >= total`), create `sponsorship_allocations` + `receipt_items`, guard against duplicate active `(orphan_id, billing_year, billing_month)`, and leave residual balance untouched.
- **R7 — Distinct Safe Reversals (`BR-18`):** Separate full **allocation reversal** (`allocations.reverse`, blocked if any line is disbursed in Phase 04, no partial reversal, links `reversed_transfer_group_id` to original `transfer_group_id`) and full **deposit receipt reversal** (`receipts.reverse`, Unallocate-First, blocked if `available_to_spend < receipt.total_amount`, no partial reversal). Both create separate linked reversal rows guarded by DB `UNIQUE` constraints (`reversed_*_id <> id`), copy exact sponsor/amounts from original, reject reversing a reversal row, require mandatory reason, write `audit_logs`, and require **no** second-user approval.
- **R8 — Sponsor Residual Balance Disposition (`BR-32`, `NM-1`):** Support `refund` (actual cash `out` from `sponsor_unallocated`), `donation` (explicit internal transfer `sponsor_unallocated -> association_general` sharing `transfer_group_id`), and `pending` (reservation without financial movement where `disposition_type = 'pending'`). Executing a pending disposition updates `disposition_type` to **`'refund'`** (requiring `payment_method_id` + cash `out`) or **`'donation'`** (requiring `evidence_note` + internal transfer) atomically while consuming the reservation **exactly once** (failed execution preserves the reservation). Termination, silence, or `pending` status never implies consent to donate. Previously allocated orphan entitlements remain preserved regardless of sponsorship termination. Executed refunds/donations are immutable in v1.
- **R9 — Server-Generated Unique Document Numbers:** Generate `receipt_number`, `allocation_number`, and `disposition_number` server-side inside transactions protected by DB `UNIQUE` constraints, with bounded retry **only** for actual unique-key collisions.

## 3. Dependencies, Prerequisites & Owner-Approved M-4 Policies

- **Prior phases required:**
  - `phase_02_sponsors_sponsorships` (`DONE`) **PLUS** **Phase 02 Post-Closeout Corrective Amendment (`AMENDMENT-2027-01`: `P2-CORR-1`..`P2-CORR-3`)** — **COMPLETED & VERIFIED** (`27e02ff`, `eb7c2f6`, `ff631b8`, closeout `24161bf`; prerequisite **MET**).
- **Owner-Approved M-4 Policies (`2027-01-01` — FINAL, integrated into `BR-07`, `BR-09`, `R4`, `R5`):**
  1. **`D1` — Minimum First Billing Month:** Calendar month containing `orphans.benefit_start_date` (`sponsorships.start_date` does not restrict it).
  2. **`D2` — Future Billing Months:** *(SUPERSEDED by `AMENDMENT-2027-02` — see Phase 03 SPEC §9; text retained as historical record)* Current calendar month (configured business timezone) and eligible past uncovered months **only**; future months rejected server-side (advance deposits allowed in `sponsor_unallocated`).
  3. **`D3` — Sponsorship Status on Creation:** `orphans.sponsorship_status = 'sponsored'` immediately upon creating an `active` sponsorship, even if its first billing month is in the future.
  4. **`D4` — Historical Age Reference Date:** First day of the billing month (`YYYY-MM-01`); a birthday during the month applies starting the **following** billing month.
- **Docs required:** `BUSINESS_RULES.md` (`BR-05`–`BR-07`, `BR-09`, `BR-12`–`BR-18`, `BR-25`–`BR-27`, `BR-31`–`BR-36`), `DATABASE.md` (tables 13–16, 18, 20, 26–28), `ARCHITECTURE.md` (`ADR-02`, `ADR-03`, `ADR-06`–`ADR-09`), `DESIGN_SYSTEM/DOCUMENTATION/`.

## 4. Security, Permissions, Audit & Locking

### Permission Catalog (`StoreRoleRequest::ALLOWED_PERMISSIONS` — dynamic, never hardcoded to role names; configurable solely by `system_admin`)
- `receipts.view`, `receipts.create`, `receipts.reverse`, `receipts.print`
- `allocations.view`, `allocations.create`, `allocations.reverse`
- `sponsor_accounts.view`, `sponsor_accounts.dispose_pending`, `sponsor_accounts.refund`, `sponsor_accounts.donate`

### Audit Events (`audit_logs` — actor, action, target, reason, financial context)
- `receipt.deposited`, `receipt.reversed`
- `allocation.posted`, `allocation.reversed`
- `sponsor_disposition.pending_recorded`, `sponsor_disposition.pending_cancelled`, `sponsor_disposition.refund_executed`, `sponsor_disposition.donation_executed`

### Strict Locking Order (`BR-34` — inside `DB::transaction()`, balance checked AFTER acquiring locks)
1. Lock **`sponsors` row (`lockForUpdate()`) first** on every deposit, allocation, allocation reversal, deposit reversal, pending reservation/cancellation, refund, or donation.
2. Lock relevant **`orphans` rows ordered by ascending `id`** on allocation operations.
3. Lock target **`sponsorships` / `sponsorship_allocations` / `receipts` / `sponsor_balance_dispositions`** rows.

---

## 5. Redesigned Execution Slices (`S1`–`S6` — **ALL COMPLETED & VERIFIED**)

### Dependency Graph
```text
Phase 02 AMENDMENT-2027-01 (DONE)
 └──► S1 (Forward Schema, Sponsor Ledger, SponsorAccountBalance Contract & DB Guards)
       └──► S2 (Sponsor Deposits & Receipt Numbering)
             └──► S3 (Eligible Billing Months, Historical Age/Rates & Atomic Allocation)
                   └──► S4 (Safe Reversals: Allocation & Deposit Unallocate-First)
                         └──► S5 (Sponsor Balance Dispositions & Pending Reservations)
                               └──► S6 (UI, Printable Receipts, Live Timelines & Integration Verification)
```
*(Linear dependency `S1 → S2 → S3 → S4 → S5 → S6` guarantees `SponsorAccountBalance` (`ledger_balance`, `pending_reserved`, `available_to_spend`) is established in `S1`, consumed identically by `S2`–`S5`, and `S5` cannot execute before `S3`/`S4` allocation and reversal invariants are in place.)*

---

- [x] **S1 — Forward Schema, Sponsor Ledger, Shared Balance Contract & Database Guards** *(DONE — VERIFIED: commits `313af5c` + `ba852b5`, independent `REVIEW = PASS`, `0 Critical / 0 Major / 0 Minor`, live MariaDB `4/4` rollback+remigrate `DONE`, `Phase03SchemaTest` `9/9 passed` / `52 assertions`)*
  - **Objective:** Establish all Phase 03 forward migrations, models, append-only guards, DB constraints, permission catalog entries, and the shared `SponsorAccountBalance` read contract—with zero posting workflows or UI.
  - **Scope:**
    - Forward migrations reusing tables `15` (`receipts`), `16` (`receipt_items`), `20` (`treasury_transactions` with `transfer_group_id` & `reversed_transfer_group_id`), and creating tables `26` (`sponsor_account_transactions`), `27` (`sponsorship_allocations`), `28` (`sponsor_balance_dispositions`). All SQLite `3.43.2` table-rebuild migrations (`receipts`, `receipt_items`, `treasury_transactions`) must follow the established **`P2-CORR-1` safe migration pattern**: `public $withinTransaction = false;`, single connection `$conn = DB::connection($this->getConnection())`, assert `$conn->transactionLevel() === 0`, `PRAGMA foreign_keys = OFF` outside transaction (verified), rebuild inside `DB::transaction(...)` in dependency-safe order preserving all rows/indexes/triggers/generated columns/FKs, restore `PRAGMA foreign_keys = ON` in `finally` (verified), and execute `PRAGMA foreign_key_check` throwing `RuntimeException` on any violation.
    - **Safe `down()` rollback data-loss guard (`M-2`):** Every `S1` migration `down()` must use the identical safe SQLite foreign-key pattern and **abort safely with an explicit exception** whenever rollback would discard populated financial rows (`sponsor_account_transactions`, `sponsorship_allocations`, `sponsor_balance_dispositions`, or populated Phase 03 columns `allocation_id`, `sponsor_id`, `transfer_group_id`, `reversed_transfer_group_id`).
    - Models + factories + append-only `updating`/`deleting` guards on `SponsorAccountTransaction` and `TreasuryTransaction`.
    - Shared **`SponsorAccountBalance`** service/query returning exact BCMath strings: `ledger_balance`, `pending_reserved`, `available_to_spend`.
    - Add 11 permission keys to `StoreRoleRequest::ALLOWED_PERMISSIONS` + Policies.
  - **Out of Scope:** Posting/reversal/disposition services, controllers, routes, UI, Phase 04/05 features.
  - **Dependencies:** Phase 02 `AMENDMENT-2027-01` verified.
  - **Expected Files / Components:**
    - `database/migrations/2027_01_XX_000001_amend_receipts_for_deposits.php`
    - `database/migrations/2027_01_XX_000002_create_sponsor_account_and_allocation_tables.php`
    - `database/migrations/2027_01_XX_000003_amend_receipt_items_for_allocations.php`
    - `database/migrations/2027_01_XX_000004_amend_treasury_transactions_three_buckets.php`
    - `app/Models/{Receipt,ReceiptItem,TreasuryTransaction,SponsorAccountTransaction,SponsorshipAllocation,SponsorBalanceDisposition}.php`
    - `app/Services/SponsorAccountBalance.php`, `app/Policies/{Receipt,Allocation,SponsorAccount}Policy.php`
    - `app/Http/Requests/Admin/StoreRoleRequest.php`
  - **Database Changes:** All constraints in `DATABASE.md` §§15, 16, 20, 26, 27, 28 (XOR parent on `receipt_items`, `direction ↔ transaction_type`, `transfer_group_id`, `UNIQUE` reversal/leg/ledger keys, `CHECK amount > 0`, `reversed_*_id <> id`, SQLite triggers + safe rebuild).
  - **Business Rules & Invariants:** `BR-12`, `BR-14`, `BR-16`, `BR-33`, `BR-35`, `BR-36`.
  - **Security & Permissions:** 11 dynamic keys allowlisted; unknown keys rejected `422`.
  - **Tests:** Migration up/down tests on SQLite `3.43.2` (`$withinTransaction = false`, outside-transaction `PRAGMA foreign_keys`, `finally` restoration, empty `PRAGMA foreign_key_check`, populated-data `down()` abort guard) & MariaDB; constraint violation tests (XOR parent, negative/zero amounts, wrong direction/type, self-reversal, duplicate reversal, duplicate treasury leg, append-only guard); `SponsorAccountBalance` exact BCMath tests; Phase 04 `disbursement_items.receipt_item_id` FK intact test.
  - **Verification:** `php artisan migrate:fresh --seed`, `php artisan test --filter=Phase03Schema`, MariaDB `SHOW CREATE TABLE` + `PRAGMA foreign_key_check` audit.
  - **Acceptance Criteria:** All 28 tables migrate cleanly; every DB constraint fires as specified; `down()` aborts safely on populated financial data; `SponsorAccountBalance` returns exact 3-field contract; zero historical migrations touched.
  - **Risks / Safeguards:** SQLite table-rebuilds on `receipts`, `receipt_items`, and `treasury_transactions` must preserve all rows, generated column `active_collection_key`, indexes, triggers, and FKs (including Phase 04 `disbursement_items.receipt_item_id`).

- [x] **S2 — Sponsor Deposits & Receipt Numbering** *(DONE — VERIFIED: commit `40aca01`, independent `REVIEW = PASS`, `0 Critical / 0 Major / 0 Minor`, `SponsorDepositsTest` `3/3 passed` / `75 assertions`)*
  - **Objective:** Record actual physical sponsor cash deposits into the sponsor's unallocated account and `sponsor_unallocated` treasury bucket with unique server-generated receipt numbers.
  - **Scope:** `SponsorDepositService`, `ReceiptNumberGenerator` (bounded retry strictly on confirmed unique-number collision), `ReceiptController`, `StoreDepositRequest`, routes (`GET /receipts`, `POST /receipts`, `GET /receipts/{receipt}`, `GET /sponsors/{sponsor}/account`), `AuditLogger` (`receipt.deposited`).
  - **Out of Scope:** Allocations, reversals, dispositions, React UI pages (S6).
  - **Dependencies:** `S1`.
  - **Expected Files / Components:** `app/Services/SponsorDepositService.php`, `app/Support/ReceiptNumberGenerator.php`, `app/Http/Controllers/ReceiptController.php`, `app/Http/Requests/Receipts/StoreDepositRequest.php`, `routes/web.php`, `tests/Feature/SponsorDepositsTest.php`.
  - **Database Changes:** None (uses `S1` schema).
  - **Business Rules & Invariants:** `BR-12`, `BR-13`, `BR-15`, `BR-25`, `BR-33`, `BR-34`, `BR-35`.
  - **Security & Permissions:** `receipts.view`, `receipts.create`, `sponsor_accounts.view`; no `DELETE` route; reject client-supplied `receipt_number`/`status`/`orphan_share_total`/`association_share_total`.
  - **Tests:** Deposit `520.00` creates 1 `receipt` (`orphan_share_total = NULL`, `association_share_total = NULL`), 1 ledger `credit` (`reference_type='receipt'`, `reference_id=receipt.id`), 1 treasury `in` (`sponsor_unallocated`, `is_internal_transfer=false`, `transfer_group_id=NULL`), 0 `receipt_items`; collision retry retries only unique-number collisions; unauthorized `403`.
  - **Verification:** `php artisan test --filter=SponsorDepositsTest` + full regression suite.
  - **Acceptance Criteria:** Matches `AC1` and `AC7` (deposit scope).
  - **Risks / Safeguards:** Atomic `DB::transaction()` locking `sponsors` first; BCMath normalization (zero float).

- [x] **S3 — Eligible Billing Months, Historical Age/Rates & Atomic Allocation** *(DONE — VERIFIED: commit `682e270`, independent `REVIEW = PASS`, `0 Critical / 0 Major / 0 Minor`, `SponsorshipAllocationsTest` `4/4 passed` / `40 assertions`, full suite `110/110 passed` / `1321 assertions`)*
  - **Objective:** Compute eligible/uncovered months (zero debt), resolve historical age brackets and rates by billing month, and execute explicit atomic multi-orphan / multi-month allocations funded solely by `available_to_spend`.
  - **Scope:** `BillingMonthEligibilityService` (last actually covered month from active `receipt_items`, uncovered months list, active sponsorship first-billing-month floor `(year, month) >= (sponsorship.start_billing_year, sponsorship.start_billing_month)`, benefit-period bounds `benefit_start_date`..`benefit_end_date` preserving eligible historical months before termination while rejecting months after `benefit_end_date` or when `terminated` with `benefit_end_date IS NULL`, `App\Support\BusinessTimezone` for `D2` current-month check, full calendar months / no proration, historical inclusive age-bracket + approved rate resolver on `YYYY-MM-01` rejecting ambiguous multiple/zero bracket matches with `422`), `SponsorshipAllocationService` (lock `sponsors`, lock `orphans` ascending by `id`, validate sponsor ownership & `status === 'active'`, validate `available_to_spend >= total`, create `sponsorship_allocations` + `receipt_items`, ledger `debit`, balanced internal `treasury_transactions` sharing one UUID `transfer_group_id` omitting any `0.00` share leg, `audit_logs`), `AllocationNumberGenerator`, `AllocationController` / `StoreAllocationRequest`.
  - **Out of Scope:** Deposits, reversals, dispositions, Phase 04 disbursements.
  - **Dependencies:** `S1`, `S2`, and Phase 02 `AMENDMENT-2027-01`.
  - **Expected Files / Components:** `app/Services/BillingMonthEligibilityService.php`, `app/Services/SponsorshipAllocationService.php`, `app/Support/AllocationNumberGenerator.php`, `app/Http/Controllers/AllocationController.php`, `app/Http/Requests/Allocations/StoreAllocationRequest.php`, `routes/web.php`, `tests/Feature/SponsorshipAllocationsTest.php`.
  - **Database Changes:** None (uses `S1` schema).
  - **Business Rules & Invariants:** `BR-05`, `BR-06`, `BR-07` (`D1`–`D3`), `BR-09` (`D4`), `BR-12`–`BR-16`, `BR-27`, `BR-31`, `BR-34`, `BR-35`.
  - **Security & Permissions:** `allocations.view`, `allocations.create`; strict cross-sponsor isolation (`allocation.sponsor_id === sponsorship.sponsor_id === receipt_item.sponsor_id`); server enforces `D2` via `App\Support\BusinessTimezone` (rejects future months) and ignores client totals/rates.
  - **Tests:** `520` deposit → allocate `320` (A:`100`, B:`100`, C:`120`) leaves `available_to_spend = 200`, `SUM(in) = SUM(out)` on `transfer_group_id`, net cash unchanged (`520`); `D1`/`M-3`: month before `orphans.benefit_start_date` or before `sponsorship.start_billing_year/month` rejected (`422`), uncovered month after previous sponsorship's last allocated month allowed even when before `sponsorships.start_date`, terminated orphan historical month `<= benefit_end_date` allowed while month `> benefit_end_date` rejected (`422`); `D2`: current month (`BusinessTimezone::now()`) & eligible past months allowed, next month & later rejected (`422`) while advance deposits stay in `sponsor_unallocated`; `D3`: active sponsorship immediately sets `orphans.sponsorship_status = 'sponsored'` even when first billing month is in the future; `D4`/`M-1`: rate change Jan–May `100` / Jun+ `120` allocates Apr–Jul = `440`, birthday during a month keeps `0–5` bracket and switches to `6–12` on the following month (`YYYY-MM-01`), overlapping/ambiguous age-bracket match rejected (`422`); duplicate active `(orphan_id, year, month)` returns `409`; `pending_reserved` blocks over-allocation (`422`); cross-sponsor & ended sponsorship rejected; concurrent allocations cannot double-spend.
  - **Verification:** `php artisan test --filter=SponsorshipAllocationsTest` + treasury balance reconciliation check (`SUM(in) = SUM(out)` per `transfer_group_id`).
  - **Acceptance Criteria:** Matches `AC2`, `AC3`, `AC4`.
  - **Risks / Safeguards:** Consistent lock ordering (`sponsors` → `orphans` asc); DB `UNIQUE` on `active_collection_key` & treasury leg uniqueness.

- [x] **S4 — Safe Reversals (Allocation & Deposit Unallocate-First)** *(DONE — VERIFIED: commit `08d4e36`, independent `REVIEW = PASS`, `0 Critical / 0 Major / 0 Minor`, `FinancialReversalsTest` `3/3 passed` / `40 assertions`, full suite `113/113 passed` / `1361 assertions`)*
  - **Objective:** Implement separate, full, non-destructive reversals for allocations and deposit receipts with strict Unallocate-First protection, `pending_reserved` respect, and zero negative balances.
  - **Scope:**
    - `ReversalService::reverseAllocation()` (`POST /allocations/{allocation}/reverse`): full reversal only; locks `sponsors` then original allocation; rejects if `status !== 'posted'` or `reversed_allocation_id !== null`; queries active `disbursement_items` joined to `receipt_items` where `allocation_id = original.id` and rejects `409` if **any** line is disbursed; creates separate reversal row (`reversed_allocation_id = original.id`, `UNIQUE`, exact sponsor/amounts), marks original `reversed`, flips `receipt_items.is_active = false`, credits sponsor ledger (`reference_id = reversal_allocation.id`), posts balanced mirror internal treasury transfers with new `transfer_group_id` and `reversed_transfer_group_id = original_group_id`, writes `audit_logs`.
    - `ReversalService::reverseDeposit()` (`POST /receipts/{receipt}/reverse`): full reversal only; locks `sponsors` then original receipt; rejects if `status !== 'posted'` or `reversed_receipt_id !== null`; checks **`available_to_spend >= original.total_amount`** (rejects `409` if funds were allocated, refunded, donated, or reserved by `pending`); creates separate reversal receipt (`reversed_receipt_id = original.id`, `UNIQUE`, exact sponsor/method/amount), marks original `reversed`, debits sponsor ledger (`reference_id = reversal_receipt.id`), posts physical cash `out` (`deposit_reversal`, `is_internal_transfer = false`, `transfer_group_id = NULL`), writes `audit_logs`.
  - **Out of Scope:** Partial allocation reversal, partial deposit reversal, Phase 04 disbursement reversal, reversing executed refunds/donations.
  - **Dependencies:** `S1`, `S2`, `S3`.
  - **Expected Files / Components:** `app/Services/ReversalService.php`, `app/Http/Requests/Receipts/ReverseReceiptRequest.php`, `app/Http/Requests/Allocations/ReverseAllocationRequest.php`, controller actions on `ReceiptController` / `AllocationController`, `routes/web.php`, `tests/Feature/FinancialReversalsTest.php`.
  - **Database Changes:** None (uses `S1` schema).
  - **Business Rules & Invariants:** `BR-18`, `BR-25`, `BR-33`, `BR-34`, `BR-35`, `BR-36`.
  - **Security & Permissions:** `allocations.reverse` (independent of `receipts.reverse`), `receipts.reverse`; creator may reverse own record if permitted (no second-user approval); mandatory `reversal_reason`; zero `DELETE` routes.
  - **Tests:** Direct deposit reversal when allocated or `pending`-reserved returns `409`; allocation reversal with any disbursed Phase 04 line returns `409`; allocation reversal → deposit reversal restores `0.00` cash & balance; `reversed_transfer_group_id` matches original `transfer_group_id`; reversing an already-reversed row or a reversal row fails; double reversal blocked by DB `UNIQUE`; reversed months become re-allocatable; missing reason `422`; unauthorized `403`.
  - **Verification:** `php artisan test --filter=FinancialReversalsTest` + full regression.
  - **Acceptance Criteria:** Matches `AC5`.
  - **Risks / Safeguards:** Never negative sponsor balance; never reclaim disbursed funds or `pending_reserved` funds.

- [x] **S5 — Sponsor Balance Dispositions & Pending Reservations (`refund` / `donation` / `pending`)** *(DONE — VERIFIED: commit `e32f27b`, independent `REVIEW = PASS`, `0 Critical / 0 Major / 0 Minor`, `SponsorDispositionsTest` `3/3 passed` / `47 assertions`, full suite `116/116 passed` / `1408 assertions`)*
  - **Objective:** Record, reserve, cancel, and execute explicit sponsor decisions for remaining unallocated funds (especially after sponsorship termination) without silent forfeiture or automatic donation.
  - **Scope:**
    - `SponsorDispositionService`, `DispositionNumberGenerator`, `SponsorDispositionController`, FormRequests, routes (`GET /sponsors/{sponsor}/dispositions`, `POST /sponsors/{sponsor}/dispositions`, `POST /dispositions/{disposition}/execute`, `POST /dispositions/{disposition}/cancel`).
    - `pending`: lock `sponsors`, verify `available_to_spend >= amount`, insert `disposition_type = 'pending'`, `status = 'pending'` (reserves amount immediately; zero ledger/treasury rows); cancellation locks `sponsors` + disposition row, verifies `status === 'pending'`, sets `cancelled` (releases reservation once, zero ledger/treasury rows).
    - `refund`: direct (`available_to_spend >= amount`) or executing a `pending` row (**transitions `disposition_type` from `'pending'` → `'refund'`**, consumes its own reservation once; rollback preserves reservation on failure); requires `payment_method_id` + reason (+ optional reference/evidence); writes ledger `debit` (`refund`, `reference_id = disposition.id`) + physical cash `out` (`sponsor_refund`, `is_internal_transfer = false`, `transfer_group_id = NULL`).
    - `donation`: direct or executing a `pending` row (**transitions `disposition_type` from `'pending'` → `'donation'`**, consumes its own reservation once; rollback preserves reservation on failure); requires explicit reason + evidence note; writes ledger `debit` (`donation`, `reference_id = disposition.id`) + balanced internal transfer (`sponsor_donation`, `is_internal_transfer = true`, shared `transfer_group_id`, `payment_method_id = NULL`) `sponsor_unallocated -> association_general`.
  - **Out of Scope:** Automatic donation on termination, reversing already-`executed` refunds/donations in v1, Phase 04 payouts, Phase 05 expenses.
  - **Dependencies:** `S1`, `S2`, `S3`, `S4`.
  - **Expected Files / Components:** `app/Services/SponsorDispositionService.php`, `app/Support/DispositionNumberGenerator.php`, `app/Http/Controllers/SponsorDispositionController.php`, `app/Http/Requests/Dispositions/*`, `routes/web.php`, `tests/Feature/SponsorDispositionsTest.php`.
  - **Database Changes:** None (uses `S1` schema).
  - **Business Rules & Invariants:** `BR-14`, `BR-25`, `BR-32`, `BR-33`, `BR-34`, `BR-35`, `BR-36`.
  - **Security & Permissions:** `sponsor_accounts.dispose_pending`, `sponsor_accounts.refund`, `sponsor_accounts.donate`; mandatory reason & audit trail; zero silent donation.
  - **Tests:** `pending` (`disposition_type='pending'`) reserves amount and blocks allocations (`S3`), deposit reversals (`S4`), and duplicate dispositions (`422`/`409`); executing pending as refund updates `disposition_type='refund'` (requires `payment_method_id`) and consumes reservation once; executing pending as donation updates `disposition_type='donation'` (requires `evidence_note`) and consumes reservation once; failed execution rolls back leaving reservation intact; cancel releases reservation exactly once; duplicate execute/cancel rejected; `refund` reduces cash & balance; `donation` keeps total cash unchanged with balanced `transfer_group_id`; allocated orphan entitlements remain untouched.
  - **Verification:** `php artisan test --filter=SponsorDispositionsTest` + full regression.
  - **Acceptance Criteria:** Matches `AC6`.
  - **Risks / Safeguards:** `sponsors` + disposition row locks prevent concurrent double-refund/double-donation/double-release.

- [x] **S6 — UI, Printable Receipts, Financial Timelines & Integration Verification** *(DONE — VERIFIED: commits `a03b52f`, `d3c9bd2`, `872d748`; independent `REVIEW = PASS WITH MINOR NOTES`, `0 Critical / 0 Major / 1 Minor [m-2 accepted v1 limitation]`, `121/121` PHPUnit / `1596 assertions`, `0` TS errors, `15/15` / `39/39` Vitest, `npm run build` passed, `NO_RAW_HEX`, `0` Phase 03 `DELETE` routes)*
  - **Objective:** Deliver MIRAGE-compliant Inertia React screens for sponsor accounts, deposits, printable deposit receipts, allocations, reversals, and dispositions, bind live timelines, and verify full integration across Phases 00–03 and Phase 04 compatibility.
  - **Scope:**
    - React pages/dialogs: sponsor account panel (`ledger_balance`, `pending_reserved`, `available_to_spend` + append-only ledger table), deposits list/form, printable deposit receipt (`@media print`), allocation builder (last covered month, uncovered months, historical rate preview), allocations list/details, reversal dialogs (mandatory reason, Unallocate-First guidance), residual balance disposition UI (`refund` / `donation` / `pending` + execute/cancel).
    - Bind live allocated/uncovered month data into `AnnualPaymentTimeline`, `SponsorLineTimeline`, and `SponsorStemTimeline`.
  - **Out of Scope:** **General treasury ledger/reporting UI (belongs to Phase 05 / Phase 07)**; Phase 04 disbursement UI; Phase 05 expense UI.
  - **Dependencies:** `S1`–`S5`.
  - **Expected Files / Components:** `resources/js/Pages/Receipts/{Index,Show,Print}.tsx`, `resources/js/Pages/Allocations/{Index,Show,Create}.tsx`, updates to `resources/js/Pages/Sponsors/Show.tsx` and `resources/js/Pages/Orphans/Show.tsx`, `resources/js/lib/sponsorship-timeline.ts`, Vitest specs, `tests/Feature/Phase03IntegrationTest.php`.
  - **Database Changes:** None.
  - **Business Rules & Invariants:** All Phase 03 rules + MIRAGE Design System compliance (zero raw HEX).
  - **Security & Permissions:** UI hides unauthorized actions while backend enforces all 11 permissions (`403`).
  - **Tests:** `Phase03IntegrationTest` (end-to-end deposit → allocation → pending reserve → cancel → reversal → disposition → Phase 04 FK compatibility) + Vitest tests for every new page/dialog.
  - **Verification:** Full `php artisan test`, `npm run typecheck`, `npm test -- --run`, `npm run build`, raw HEX scan in `resources/js/`, `php artisan route:list --method=DELETE` (0 Phase 03 delete routes), Phase 00–02 regression check.
  - **Acceptance Criteria:** Matches `AC1`–`AC7` end-to-end with zero Critical/Major findings.
  - **Risks / Safeguards:** Ensure timeline components cleanly display uncovered months as operational indicators (zero debt language).

## 6. Acceptance Criteria

- [x] **AC1 (R1):** Sponsor deposit `520.00` creates 1 deposit receipt, credits sponsor ledger `+520.00`, adds `+520.00` cash inflow in `sponsor_unallocated` (`is_internal_transfer=false`, `transfer_group_id=NULL`), generates unique server receipt number, and creates zero orphan entitlements.
- [x] **AC2 (R2/R6):** Explicit allocation of `320.00` across A (`100`), B (`100`), C (`120`) leaves `available_to_spend = 200.00`, creates 3 `receipt_items` with exact rate snapshots and exclusive `allocation_id` parent, posts balanced internal treasury transfers sharing one `transfer_group_id` (`SUM(in)=SUM(out)`, total actual cash remains `520.00`), and never auto-allocates the remaining `200.00`.
- [x] **AC3 (R3/R4 — `D1`, `D2` [historical; superseded by `AMENDMENT-2027-02`], `D3`, `M-3`):** Missed months create zero debt and zero orphan entitlement; target billing month must be `>= sponsorship.start_billing_year/month` and `>= benefit_start_date` month (not restricted by `sponsorships.start_date`); previously allocated months cannot be re-allocated as `base`; terminated orphans retain eligibility for uncovered historical months `<= benefit_end_date` month while months after `benefit_end_date` are rejected (`422`); future billing months are governed by `AMENDMENT-2027-02` (`AM2-D1`); creating an active sponsorship immediately sets `orphans.sponsorship_status = 'sponsored'` even when its first billing month is in the future; ended sponsorships reject new allocations; cross-sponsor orphan selection fails server-side.
- [x] **AC4 (R5 — `D4`, `R-MAJ-4`, `M-1`):** Rate Jan–May `100.00` / Jun+ `120.00` allocated in July for Apr–Jul totals exactly `440.00` using BCMath (zero float); age and rate are independently evaluated on **`YYYY-MM-01`** for **each** billing month using the preserved inclusive bracket rule (`min_age_years <= age <= max_age_years`) across non-overlapping configured brackets (an orphan turning 6 on `2027-04-15` uses the `0–5` bracket & April rate for April `2027-04-01` and the `6–12` bracket & May rate for May `2027-05-01`—never reusing the initial contract snapshot across threshold crossings, and rejecting ambiguous multi-bracket matches with `422`).
- [x] **AC5 (R7):** Direct reversal of an allocated or `pending`-reserved deposit returns `409`; allocation reversal with any disbursed Phase 04 line returns `409`; full allocation reversal (`allocations.reverse`, linking `reversed_transfer_group_id`) followed by full deposit reversal (`receipts.reverse`) succeeds, prevents duplicates via DB `UNIQUE`, frees covered months, and never produces a negative balance.
- [x] **AC6 (R8 — `NM-1`):** Ending a sponsorship never silently forfeits or donates residual funds; `pending` (`disposition_type = 'pending'`) reserves its full amount (`available_to_spend = ledger_balance - pending_reserved`) and blocks double-spending until cancelled (released once, zero movement) or executed—updating `disposition_type` to `'refund'` (with `payment_method_id` + cash `out`) or `'donation'` (with `evidence_note` + internal transfer) and consuming the reservation once while preserving allocated orphan entitlements; failed execution keeps the reservation intact.
- [x] **AC7 (R9/Security):** All 11 permissions enforced server-side (zero role hardcoding), document number retries handle only unique-key collisions, all sensitive events logged in `audit_logs`, and Phase 04 `disbursement_items.receipt_item_id` FK remains fully intact.

## 7. Completion Conditions

Phase may be marked `DONE` only when `AMENDMENT-2027-01` (Phase 02 prerequisite) and all slices `S1`–`S6`, acceptance criteria `AC1`–`AC7` are verified with zero open `Critical`/`Major` findings.

## 8. Verification Log

- **Checks run:** Independent post-correction `REVIEW` on commit `872d748` (`2027-01-01`): `php artisan test` (`121/121 passed`, `1596 assertions`), `npm run typecheck` (`0` errors), `npm test` (`15/15` files, `39/39` passed), `npm run build` (`app-FO9QcBU6.js`), `NO_RAW_HEX`, `0` Phase 03 `DELETE` routes, MariaDB `[7] Ran` (`2027_01_03_000001_amend_receipt_items_for_top_up`).
- **Verdict:** `DONE` *(Final closeout `REVIEW = PASS WITH MINOR NOTES`: `0 Critical / 0 Major / 1 Minor [m-2 accepted v1 limitation]`, commit `872d748`)*
- **Notes / Open items:** Phase 02 `AMENDMENT-2027-01` (`24161bf`), **`S1`** (`313af5c` + `ba852b5`), **`S2`** (`40aca01`), **`S3`** (`682e270`), **`S4`** (`08d4e36`), **`S5`** (`e32f27b`), **`S6`** (`a03b52f`, `d3c9bd2`, `872d748`), and **`AMENDMENT-2027-02`** (`a13e2b0`–`4a9dbf9`, `872d748`) are **DONE & VERIFIED**. Accepted v1 minor note **`m-2`**: `Allocations/Create.tsx` submits selected `base` and `top_up` items as sequential individually atomic requests. Phase 04 prerequisite (`phase_03_collections_receipts = DONE`) is now **MET**.


## 9. Post-Approval Amendment — `AMENDMENT-2027-02` (Future-Month Allocation & Price-Change Shortfall)

- **Status:** `DONE` *(Implemented & independently reviewed `2027-01-01`: commits `a13e2b0`–`4a9dbf9`, `872d748`; `REVIEW = PASS WITH MINOR NOTES`, `0 Critical / 0 Major / 1 Minor [m-2 accepted v1 limitation]`)*.
- **Effect on history:** `S1`–`S5` closeouts and the `S6` record above remain unchanged. Where §2/§3/§5/§6 state `D2` (future months rejected), that text is the **historical record** and is **superseded by this section**. Phase 03 cannot be marked `DONE` until the amendment slices below are implemented and independently verified.

### 9.1 Owner-Approved Decisions (FINAL — do not reopen)

| ID | Decision |
|---|---|
| `AM2-D1` | **Future billing months may be allocated** (supersedes `D2`), with **no cap** on how many months ahead. Advance deposits remain allowed in `sponsor_unallocated` as before. |
| `AM2-D2` | **Price rise after payment** (e.g., `100 → 130`): the month is **not covered** until the shortfall is completed. The shortfall is an **operational indicator, never a sponsor debt** (`R3`, `BR-27`, `BR-31` preserved). |
| `AM2-D3` | **Price drop after payment** (e.g., `100 → 80`): the month stays **covered**; the surplus remains in the orphan's share as **charity (sadaqa)**, is **not refunded**, and creates **no ledger/treasury movement**. |
| `AM2-D4` | The system-wide rate is **never frozen** because of any sponsor's advance payment; approved rate changes apply normally. |

### 9.2 Rules

1. **Eligibility window:** A month is allocatable when it satisfies every existing rule (`D1`, `M-3`, active sponsorship owned by the funding sponsor, benefit period, no active base line for the orphan-month) **except** the former upper bound at the current month. The upper bound is now: unbounded for non-terminated benefit; `<=` the calendar month of `benefit_end_date` for a terminated orphan (`M-3` unchanged). A month with zero/ambiguous age bracket or **no approved rate effective on its `YYYY-MM-01`** is rejected `422` (never guessed).
2. **Rate resolution for any month** (past, current, or future): age evaluated on `YYYY-MM-01` (`D4`) and the approved rate effective on that date; exact snapshot stored on the line (BCMath, zero floats).
3. **Required vs. paid:** for months `>=` the current business month (`BusinessTimezone`), `required_amount` = the currently effective approved rate total for that month, and `paid_amount` = `SUM(total_amount)` of active lines of that orphan-month. Months **before** the current business month are **frozen** at their stored snapshot (no shortfall is ever computed retroactively).
4. **Coverage states:** `covered` (`paid >= required`), `shortfall` (`0 < paid < required`, `remaining = required - paid`), plus `surplus = paid - required` when positive (informational; stays with the orphan share).
5. **Top-up (supplement):** a shortfall month accepts additional allocation lines of `line_kind = 'top_up'` linked to the month's base line. Amount `> 0` and `<= remaining`, funded from `available_to_spend`, using the same lock order, ledger debit, balanced internal treasury transfer, and audit as a normal allocation. Shares are split pro rata to the current rate's orphan/association shares (BCMath; rounding remainder assigned to the orphan share). Rejected `422` when the month has no shortfall or no active base line. Several partial top-ups are allowed until `remaining = 0`.
6. **Uniqueness:** exactly **one active `base` line per orphan-month** (existing guard preserved); any number of active `top_up` lines.
7. **Last covered month (`D1`):** determined by active **base** lines; a shortfall month still counts as allocated and cannot be re-allocated as `base` (only topped up).
8. **Reversal:** allocation reversal remains **full and atomic** (`R7`), now covering its `top_up` lines too. An allocation containing a base line is rejected `409` while an active `top_up` line of **another** allocation references it (reverse the top-up first). Disbursement guard (Phase 04) is unchanged and evaluated per line via `disbursement_items.receipt_item_id`.
9. **Benefit termination with paid future months:** behavior unchanged — recover funds through the existing full allocation reversal (blocked if any line is disbursed). Per-line/partial reversal remains out of scope (see `OD-1`).
10. **Sponsor experience:** shortfall never blocks other actions and never auto-allocates from the balance; the UI offers an optional top-up.

### 9.3 Database Changes (forward migration only; historical migrations untouched)

- `receipt_items`: add `line_kind ENUM('base','top_up') NOT NULL DEFAULT 'base'` and nullable `base_item_id` FK → `receipt_items(id)` (`CHECK`: `base_item_id IS NOT NULL` iff `line_kind = 'top_up'`; existing rows become `base`).
- Redefine `active_collection_key` as `CASE WHEN is_active = 1 AND line_kind = 'base' THEN 1 ELSE NULL END`, keeping `UNIQUE (orphan_id, billing_year, billing_month, active_collection_key)`; add an index supporting per-month sum (`orphan_id, billing_year, billing_month, is_active`).
- SQLite `3.43.2` rebuild follows the `P2-CORR-1` safe pattern (explicit column list, generated column recreated, Phase 04 FK `disbursement_items.receipt_item_id` preserved, `PRAGMA foreign_key_check`). Exact MariaDB generated-column alteration is to be confirmed in REVIEW before execution.
- `down()` aborts safely if any `line_kind = 'top_up'` row exists.

### 9.4 Amendment Slices (all completed & verified)

- [x] **AM2-S1 — Forward Schema:** migration + model/factory updates + schema tests (both engines, rollback guard, Phase 04 FK intact). *(MariaDB `[7] Ran` using `BEFORE INSERT/UPDATE` triggers for error `1901`; explicit `down()` guard test in `Amendment202702Test.php`)*
- [x] **AM2-S2 — Services:** remove the `D2` future-month rejection in `BillingMonthEligibilityService`/`SponsorshipAllocationService`; add coverage-state computation, top-up posting, top-up reversal guard; update the `S3` tests that assert future-month rejection; new tests for `AM2-D1`–`AM2-D3` (`100→130`, `100→80`, frozen past months, multi-top-up, concurrency, reversal order).
- [x] **AM2-S3 — UI:** allocation builder shows a **12-month annual timeline with year navigation** including future months and already-paid months (same amounts after save/reload), shortfall/surplus markers and top-up action; Sponsor/Orphan timelines show `covered` / `shortfall` / `future-paid` (via unified `CoverageTimelineBuilder` reusing `annualCoverageForYear()`); zero debt wording; Vitest + integration tests. *(Accepted v1 minor note `m-2`: `Allocations/Create.tsx` submits selected `base` and `top_up` items as sequential individually atomic requests.)*

### 9.5 Acceptance Criteria (amendment)

- [x] **AM2-AC1:** Future months (no cap) can be allocated; past/paid months remain displayed with their exact paid amounts after save and reload.
- [x] **AM2-AC2:** Paying Feb–May at `100`, then raising the rate to `130` from April marks April/May `shortfall` (`30.00` each) and not covered; sponsor balance/ledger unaffected; no debt record exists.
- [x] **AM2-AC3:** Top-up of `30.00` completes a shortfall month atomically with a balanced treasury transfer; over-top-up and top-up on a covered month are rejected `422`.
- [x] **AM2-AC4:** Lowering the rate to `80` keeps the month `covered`, shows surplus `20.00`, and creates no refund/ledger/treasury movement.
- [x] **AM2-AC5:** Months before the current business month are never re-evaluated for shortfall.
- [x] **AM2-AC6:** Reversal order (top-up before its base) is enforced; disbursed lines still block reversal; all `S1`–`S6` regression tests stay green.

### 9.6 Open Items

- `OD-1`: Partial/per-line reversal of unspent future months after benefit termination (out of scope for v1; owner may request a later amendment).


## 9. Post-Approval Amendment — `AMENDMENT-2027-02` (Future-Month Allocation & Price-Change Shortfall)

- **Status:** `DONE` *(Implemented & independently reviewed `2027-01-01`: commits `a13e2b0`–`4a9dbf9`, `872d748`; `REVIEW = PASS WITH MINOR NOTES`, `0 Critical / 0 Major / 1 Minor [m-2 accepted v1 limitation]`)*.
- **Effect on history:** `S1`–`S5` closeouts and the `S6` record above remain unchanged. Where §2/§3/§5/§6 state `D2` (future months rejected), that text is the **historical record** and is **superseded by this section**. Phase 03 cannot be marked `DONE` until the amendment slices below are implemented and independently verified.

### 9.1 Owner-Approved Decisions (FINAL — do not reopen)

| ID | Decision |
|---|---|
| `AM2-D1` | **Future billing months may be allocated** (supersedes `D2`), with **no cap** on how many months ahead. Advance deposits remain allowed in `sponsor_unallocated` as before. |
| `AM2-D2` | **Price rise after payment** (e.g., `100 → 130`): the month is **not covered** until the shortfall is completed. The shortfall is an **operational indicator, never a sponsor debt** (`R3`, `BR-27`, `BR-31` preserved). |
| `AM2-D3` | **Price drop after payment** (e.g., `100 → 80`): the month stays **covered**; the surplus remains in the orphan's share as **charity (sadaqa)**, is **not refunded**, and creates **no ledger/treasury movement**. |
| `AM2-D4` | The system-wide rate is **never frozen** because of any sponsor's advance payment; approved rate changes apply normally. |

### 9.2 Rules

1. **Eligibility window:** A month is allocatable when it satisfies every existing rule (`D1`, `M-3`, active sponsorship owned by the funding sponsor, benefit period, no active base line for the orphan-month) **except** the former upper bound at the current month. The upper bound is now: unbounded for non-terminated benefit; `<=` the calendar month of `benefit_end_date` for a terminated orphan (`M-3` unchanged). A month with zero/ambiguous age bracket or **no approved rate effective on its `YYYY-MM-01`** is rejected `422` (never guessed).
2. **Rate resolution for any month** (past, current, or future): age evaluated on `YYYY-MM-01` (`D4`) and the approved rate effective on that date; exact snapshot stored on the line (BCMath, zero floats).
3. **Required vs. paid:** for months `>=` the current business month (`BusinessTimezone`), `required_amount` = the currently effective approved rate total for that month, and `paid_amount` = `SUM(total_amount)` of active lines of that orphan-month. Months **before** the current business month are **frozen** at their stored snapshot (no shortfall is ever computed retroactively).
4. **Coverage states:** `covered` (`paid >= required`), `shortfall` (`0 < paid < required`, `remaining = required - paid`), plus `surplus = paid - required` when positive (informational; stays with the orphan share).
5. **Top-up (supplement):** a shortfall month accepts additional allocation lines of `line_kind = 'top_up'` linked to the month's base line. Amount `> 0` and `<= remaining`, funded from `available_to_spend`, using the same lock order, ledger debit, balanced internal treasury transfer, and audit as a normal allocation. Shares are split pro rata to the current rate's orphan/association shares (BCMath; rounding remainder assigned to the orphan share). Rejected `422` when the month has no shortfall or no active base line. Several partial top-ups are allowed until `remaining = 0`.
6. **Uniqueness:** exactly **one active `base` line per orphan-month** (existing guard preserved); any number of active `top_up` lines.
7. **Last covered month (`D1`):** determined by active **base** lines; a shortfall month still counts as allocated and cannot be re-allocated as `base` (only topped up).
8. **Reversal:** allocation reversal remains **full and atomic** (`R7`), now covering its `top_up` lines too. An allocation containing a base line is rejected `409` while an active `top_up` line of **another** allocation references it (reverse the top-up first). Disbursement guard (Phase 04) is unchanged and evaluated per line via `disbursement_items.receipt_item_id`.
9. **Benefit termination with paid future months:** behavior unchanged — recover funds through the existing full allocation reversal (blocked if any line is disbursed). Per-line/partial reversal remains out of scope (see `OD-1`).
10. **Sponsor experience:** shortfall never blocks other actions and never auto-allocates from the balance; the UI offers an optional top-up.

### 9.3 Database Changes (forward migration only; historical migrations untouched)

- `receipt_items`: add `line_kind ENUM('base','top_up') NOT NULL DEFAULT 'base'` and nullable `base_item_id` FK → `receipt_items(id)` (`CHECK`: `base_item_id IS NOT NULL` iff `line_kind = 'top_up'`; existing rows become `base`).
- Redefine `active_collection_key` as `CASE WHEN is_active = 1 AND line_kind = 'base' THEN 1 ELSE NULL END`, keeping `UNIQUE (orphan_id, billing_year, billing_month, active_collection_key)`; add an index supporting per-month sum (`orphan_id, billing_year, billing_month, is_active`).
- SQLite `3.43.2` rebuild follows the `P2-CORR-1` safe pattern (explicit column list, generated column recreated, Phase 04 FK `disbursement_items.receipt_item_id` preserved, `PRAGMA foreign_key_check`). Exact MariaDB generated-column alteration is to be confirmed in REVIEW before execution.
- `down()` aborts safely if any `line_kind = 'top_up'` row exists.

### 9.4 Amendment Slices (all completed & verified)

- [x] **AM2-S1 — Forward Schema:** migration + model/factory updates + schema tests (both engines, rollback guard, Phase 04 FK intact). *(MariaDB `[7] Ran` using `BEFORE INSERT/UPDATE` triggers for error `1901`; explicit `down()` guard test in `Amendment202702Test.php`)*
- [x] **AM2-S2 — Services:** remove the `D2` future-month rejection in `BillingMonthEligibilityService`/`SponsorshipAllocationService`; add coverage-state computation, top-up posting, top-up reversal guard; update the `S3` tests that assert future-month rejection; new tests for `AM2-D1`–`AM2-D3` (`100→130`, `100→80`, frozen past months, multi-top-up, concurrency, reversal order).
- [x] **AM2-S3 — UI:** allocation builder shows a **12-month annual timeline with year navigation** including future months and already-paid months (same amounts after save/reload), shortfall/surplus markers and top-up action; Sponsor/Orphan timelines show `covered` / `shortfall` / `future-paid` (via unified `CoverageTimelineBuilder` reusing `annualCoverageForYear()`); zero debt wording; Vitest + integration tests. *(Accepted v1 minor note `m-2`: `Allocations/Create.tsx` submits selected `base` and `top_up` items as sequential individually atomic requests.)*

### 9.5 Acceptance Criteria (amendment)

- [x] **AM2-AC1:** Future months (no cap) can be allocated; past/paid months remain displayed with their exact paid amounts after save and reload.
- [x] **AM2-AC2:** Paying Feb–May at `100`, then raising the rate to `130` from April marks April/May `shortfall` (`30.00` each) and not covered; sponsor balance/ledger unaffected; no debt record exists.
- [x] **AM2-AC3:** Top-up of `30.00` completes a shortfall month atomically with a balanced treasury transfer; over-top-up and top-up on a covered month are rejected `422`.
- [x] **AM2-AC4:** Lowering the rate to `80` keeps the month `covered`, shows surplus `20.00`, and creates no refund/ledger/treasury movement.
- [x] **AM2-AC5:** Months before the current business month are never re-evaluated for shortfall.
- [x] **AM2-AC6:** Reversal order (top-up before its base) is enforced; disbursed lines still block reversal; all `S1`–`S6` regression tests stay green.

### 9.6 Open Items

- `OD-1`: Partial/per-line reversal of unspent future months after benefit termination (out of scope for v1; owner may request a later amendment).
