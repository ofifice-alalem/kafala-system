# SPEC.md — Phase 03: Sponsor Accounts, Deposits, Explicit Allocations, Reversals & Treasury

- **Phase:** `phase_03_collections_receipts`
- **Status:** `DRAFT` *(Redesigned `2027-01-01` around the approved two-step sponsor-account & allocation model; awaiting independent review and project-owner approval)*
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Implement independent sponsor unallocated financial accounts with an append-only ledger, actual cash deposit receipts with server-generated numbering, explicit internal allocations to eligible orphans and full calendar billing months using historical effective-dated rates, safe Unallocate-First reversals, explicit residual balance dispositions (`refund` / `donation` / `pending`), and balanced three-bucket treasury integration (`sponsor_unallocated`, `orphan_restricted`, `association_general`).
- **In Scope:**
  - Forward migrations only (reusing all existing 25 base tables — **zero recreation, zero edits to historical migrations**):
    - New tables: `sponsor_account_transactions` (table 26), `sponsorship_allocations` (table 27), `sponsor_balance_dispositions` (table 28).
    - Forward amendments to existing tables: `receipts` (nullable share totals, `UNIQUE reversed_receipt_id`, `CHECK total_amount > 0`), `receipt_items` (nullable `receipt_id`, added `allocation_id` + `sponsor_id`, preserve `active_collection_key` UNIQUE guard and Phase 04 `disbursement_items.receipt_item_id` FK), `treasury_transactions` (add `sponsor_unallocated` bucket, internal/refund/donation transaction types, `is_internal_transfer`, nullable `payment_method_id` for internal transfers, `CHECK amount > 0`).
  - Independent sponsor deposit posting (`SponsorDepositService`) + server-side `ReceiptNumberGenerator` (bounded retry on unique-number collision only) + printable deposit receipt.
  - Eligible billing-month calculation (last actually covered month, uncovered months as operational indicators with zero debt), explicit first billing month handling, returning active sponsor & new sponsor coverage rules, full calendar months (no proration), and historical rate resolution by billing month.
  - Explicit atomic multi-orphan / multi-month allocation (`SponsorshipAllocationService`) deducting from sponsor unallocated balance and posting balanced internal treasury transfers (zero net cash impact).
  - Separate non-destructive full reversals: allocation reversal (`allocations.reverse`, blocked if any included line is disbursed in Phase 04) and deposit receipt reversal (`receipts.reverse`, Unallocate-First, blocked if `available_balance < receipt.total_amount`).
  - Explicit sponsor residual balance disposition (`refund`, `donation`, `pending`) after sponsorship termination without silent forfeiture or automatic donation.
  - React/MIRAGE UI for sponsor account ledger & balance, deposits, printable deposit receipt, allocation builder, reversals, residual balance dispositions, and live timeline binding (`AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`).
- **Out of Scope:**
  - Phase 04 disbursement workflows (payouts to guardians, scanned signature attachments).
  - Phase 05 expense categories, `sponsorship_rate_items`, monthly budgets, aggregate expenses/salaries.
  - Third-party payer accounts or workflows (physical delivery by another person is recorded under the registered sponsor).
  - Sponsor receivables/debt accounting, automatic monthly entitlement generation, automatic allocation of residual funds, daily proration, pause/resume workflows, partial allocation reversals, and partial deposit reversals.

## 2. Mandatory Business Model & Requirements

- **R1 — Independent Sponsor Account & Deposit (`BR-12`, `BR-13`, `BR-15`, `BR-33`):** Every cash payment is recorded as a deposit receipt belonging to **one** registered sponsor, increasing that sponsor's unallocated balance via an append-only ledger `credit` and recording a single physical cash `in` into `treasury_transactions` (`sponsor_unallocated`, `is_internal_transfer = false`). Deposits **never** auto-assign to any orphan or billing month.
- **R2 — Three Separate Financial Concepts (`BR-12`, `BR-13`, `BR-14`):** Keep strictly separated: (1) **sponsor unallocated balance**, (2) **allocated orphan entitlement** (disbursed vs. undistributed), and (3) **actual treasury cash**. Allocations and donations are balanced internal transfers (`is_internal_transfer = true`) with zero net effect on total cash.
- **R3 — No Sponsor Debts / Uncovered Months (`BR-27`, `BR-31`):** Missed payments never create sponsor receivables, orphan entitlements, or sponsorship termination. Uncovered months are displayed solely for operational awareness.
- **R4 — One Active Sponsor, Full Months & Coverage Rules (`BR-05`, `BR-06`, `BR-07`):** Only `active` sponsorships belonging to the funding sponsor can be allocated to (zero cross-sponsor leakage). Full calendar months only (no proration). **Last covered month** is strictly the latest `(billing_year, billing_month)` with an active successful allocation. Returning active sponsors may allocate eligible uncovered months; new sponsors explicitly select their first billing month after the previous sponsorship's last covered month. Ended sponsorships cannot be referenced for new allocations.
- **R5 — Historical Rate Resolution & Exact Arithmetic (`BR-09`, `BR-35`):** Resolve approved `sponsorship_rates` effective for the **selected billing month** (never deposit/allocation date). Store exact rate/share snapshots on every `receipt_items` line. Use `DECIMAL(12,2)` and BCMath string-based math exclusively (zero floats).
- **R6 — Explicit Multi-Orphan Allocation (`BR-15`, `BR-16`, `BR-34`):** Deduct total allocated amount from sponsor unallocated balance (`available_balance >= total`), create `sponsorship_allocations` + `receipt_items`, guard against duplicate active `(orphan_id, billing_year, billing_month)`, and leave residual balance untouched.
- **R7 — Distinct Safe Reversals (`BR-18`):** Separate full **allocation reversal** (`allocations.reverse`, blocked if any line is disbursed in Phase 04, no partial reversal) and full **deposit receipt reversal** (`receipts.reverse`, Unallocate-First, blocked if `available_balance < receipt.total_amount`, no partial reversal). Both create separate linked reversal rows guarded by DB `UNIQUE` constraints, require mandatory reason, write `audit_logs`, and require **no** second-user approval.
- **R8 — Sponsor Residual Balance Disposition (`BR-32`):** Support `refund` (actual cash `out` from `sponsor_unallocated`), `donation` (explicit internal transfer `sponsor_unallocated -> association_general`), and `pending` (zero financial movement). Termination or silence never implies donation. Previously allocated orphan entitlements remain preserved regardless of sponsorship termination.
- **R9 — Server-Generated Unique Receipt Numbers:** Generate `receipt_number` (and `allocation_number`, `disposition_number`) server-side inside transactions protected by DB `UNIQUE` constraints, with bounded retry **only** for actual unique-key collisions.

## 3. Dependencies & Prerequisites

- **Prior phases required:**
  - `phase_02_sponsors_sponsorships` (`DONE`) **PLUS** completed & verified **Phase 02 Post-Closeout Corrective Amendment (`AMENDMENT-2027-01`: `P2-CORR-1`..`P2-CORR-3`)** removing `paused`/`resumed` & `sponsorships.override`, adding `UNIQUE (orphan_id, active_sponsorship_key)`, and adding `start_billing_year`/`start_billing_month` on `sponsorships`.
- **Docs required:** `BUSINESS_RULES.md` (`BR-05`–`BR-07`, `BR-09`, `BR-12`–`BR-18`, `BR-25`–`BR-27`, `BR-31`–`BR-36`), `DATABASE.md` (tables 13–16, 18, 20, 26–28), `ARCHITECTURE.md` (`ADR-02`, `ADR-03`, `ADR-06`–`ADR-09`), `DESIGN_SYSTEM/DOCUMENTATION/`.

## 4. Data, Security, Permissions & Locking

### Permission Catalog (to be added to `StoreRoleRequest::ALLOWED_PERMISSIONS` — dynamic, never hardcoded to role names; configurable solely by `system_admin`)
- `receipts.view` — view sponsor deposits & receipt details
- `receipts.create` — record sponsor cash deposits
- `receipts.reverse` — reverse deposit receipts (full, Unallocate-First; creator may reverse own receipt)
- `receipts.print` — access printable deposit receipt view
- `allocations.view` — view allocation history & eligible/uncovered months
- `allocations.create` — post explicit internal allocations
- `allocations.reverse` — reverse full undistributed allocations (independent of `receipts.reverse`; creator may reverse own allocation)
- `sponsor_accounts.view` — view sponsor unallocated balance & append-only account ledger
- `sponsor_accounts.dispose_pending` — record/cancel `pending` residual balance decisions (zero financial movement)
- `sponsor_accounts.refund` — execute explicit sponsor refunds (actual cash outflow)
- `sponsor_accounts.donate` — execute explicit sponsor donations (internal transfer to `association_general`)

### Audit Events (`audit_logs` — mandatory actor, action, target, reason, financial context)
- `receipt.deposited`, `receipt.reversed`
- `allocation.posted`, `allocation.reversed`
- `sponsor_disposition.pending_recorded`, `sponsor_disposition.pending_cancelled`, `sponsor_disposition.refund_executed`, `sponsor_disposition.donation_executed`

### Strict Locking Order (`BR-34` — inside `DB::transaction()`)
1. Lock **`sponsors` row (`lockForUpdate()`) first** on every deposit, allocation, allocation reversal, deposit reversal, refund, or donation.
2. Lock relevant **`orphans` rows ordered by ascending `id`** on allocation operations.
3. Lock target **`sponsorships` / `sponsorship_allocations` / `receipts` / `sponsor_balance_dispositions`** rows.

### Cross-Sponsor Data Isolation
- Every allocation, eligible-month lookup, receipt view, and disposition endpoint must scope strictly to the owning `sponsor_id` and validate server-side that `allocation.sponsor_id === sponsorship.sponsor_id === receipt_item.sponsor_id`. Never leak another sponsor's orphans or contracts.

---

## 5. Redesigned Execution Slices (`S1`–`S6` — **NONE STARTED**)

### Dependency Graph
```text
S1 (Schema, Ledger & DB Guards)
 ├──► S2 (Sponsor Deposits & Receipt Numbering)
 │     ├──► S3 (Eligible Months, Historical Rates & Atomic Allocation)
 │     │     └──► S4 (Safe Reversals: Allocation & Deposit Unallocate-First)
 │     └──► S5 (Sponsor Balance Dispositions: Refund / Donation / Pending)  [must honor S3/S4 invariants]
 └──────────────────────────────────────────────────────────────────────────► S6 (UI, Print, Timelines & Integration Verification)
```
- `S2` depends on `S1`.
- `S3` depends on `S1`, `S2` (and Phase 02 `AMENDMENT-2027-01`).
- `S4` depends on `S1`, `S2`, `S3`.
- `S5` depends on `S1`, `S2` (integrates with `S3`/`S4` locking & balance invariants; execute after `S4` for simplest linear integration or verify against shared `SponsorAccountBalance` source).
- `S6` depends on `S1`–`S5`.

---

- [ ] **S1 — Forward Schema, Sponsor Ledger & Database Guards**
  - **Objective:** Establish all Phase 03 forward migrations, models, immutable ledger guards, constraints, indexes, and permission catalog entries—with zero business workflows or UI.
  - **Scope:**
    - Forward migrations for tables `15` (`receipts`), `16` (`receipt_items`), `20` (`treasury_transactions`) — **reusing existing tables, never editing `000015`/`000016`/`000020`**.
    - Create tables `26` (`sponsor_account_transactions`), `27` (`sponsorship_allocations`), `28` (`sponsor_balance_dispositions`).
    - Eloquent models + factories (`Receipt`, `ReceiptItem`, `TreasuryTransaction`, `SponsorAccountTransaction`, `SponsorshipAllocation`, `SponsorBalanceDisposition`) with append-only `updating`/`deleting` guards on ledger tables.
    - Register the 11 Phase 03 permission keys in `StoreRoleRequest::ALLOWED_PERMISSIONS` + base Policies.
  - **Out of Scope:** Services, controllers, routes, UI, Phase 04 disbursements, Phase 05 expenses.
  - **Dependencies:** Phase 02 `AMENDMENT-2027-01` verified.
  - **DB Responsibilities:** `UNIQUE (receipt_number)`, `UNIQUE (reversed_receipt_id)`, `UNIQUE (allocation_number)`, `UNIQUE (reversed_allocation_id)`, `UNIQUE (disposition_number)`, `UNIQUE (transaction_type, reference_type, reference_id)` on `sponsor_account_transactions`, preserved `receipt_items_unique_active_collection`, `CHECK (amount > 0)` (MariaDB `CHECK` / SQLite triggers), nullable `payment_method_id` + `is_internal_transfer` on `treasury_transactions`, SQLite & MariaDB compatibility.
  - **Tests / Acceptance:** `migrate:fresh` & rollback checks; unique constraints reject duplicates; append-only model hooks reject mutation/deletion; Phase 04 `disbursement_items.receipt_item_id` FK intact; unknown permission keys rejected.
  - **Risks / Safeguards:** SQLite `ALTER TABLE` restrictions handled via driver-specific branches (no adding `STORED` columns to non-empty tables).

- [ ] **S2 — Sponsor Deposits & Receipt Numbering**
  - **Objective:** Record actual physical sponsor cash deposits into the sponsor's unallocated account and `sponsor_unallocated` treasury bucket with unique server-generated receipt numbers.
  - **Scope:** `SponsorDepositService`, `ReceiptNumberGenerator` (bounded retry strictly on actual unique-number collision), `DepositController` / `StoreDepositRequest`, routes (`GET /receipts`, `POST /receipts`, `GET /receipts/{receipt}`, `GET /sponsors/{sponsor}/account`), `AuditLogger` (`receipt.deposited`), duplicate-submission safeguard.
  - **Out of Scope:** Any automatic or manual allocation to orphans/months, reversals, dispositions, UI pages (S6).
  - **Dependencies:** `S1`.
  - **Security & Permissions:** `receipts.view`, `receipts.create`, `sponsor_accounts.view`; no `DELETE` route; server validates `total_amount > 0` using BCMath, rejects client-supplied `receipt_number`/`status`/`orphan_share_total`/`association_share_total`.
  - **Tests / Acceptance:** Deposit `520.00` creates 1 `receipt` (`orphan_share_total = NULL`, `association_share_total = NULL`), 1 ledger `credit` (`520.00`), 1 treasury `in` (`sponsor_unallocated`, `is_internal_transfer = false`), 0 `receipt_items`, 0 orphan entitlements; unique collision retries only on number collision and rethrows unrelated DB errors; unauthorized `403`.
  - **Risks / Safeguards:** Atomic `DB::transaction()` locking `sponsors` first; exact BCMath normalization (zero float).

- [ ] **S3 — Eligible Billing Months, Historical Rates & Atomic Allocation**
  - **Objective:** Compute eligible/uncovered months (zero debt), resolve historical rates by billing month, and execute explicit atomic multi-orphan / multi-month allocations funded solely by the sponsor's unallocated balance.
  - **Scope:**
    - `SponsorAccountBalance` single-source-of-truth helper (ledger `SUM(credit) - SUM(debit)`).
    - `BillingMonthEligibilityService` (last actually covered month from active `receipt_items`, uncovered months list with zero debt, returning active sponsor & new sponsor post-termination rules, full calendar months / no proration, historical approved `sponsorship_rates` resolver by `(billing_year, billing_month)`).
    - `SponsorshipAllocationService` (lock `sponsors`, lock `orphans` ascending by `id`, validate sponsor ownership & `status === 'active'`, validate `available_balance >= total`, create `sponsorship_allocations` + `receipt_items`, ledger `debit`, balanced internal `treasury_transactions` with `is_internal_transfer = true`, `audit_logs`).
    - Controllers/routes (`GET /sponsors/{sponsor}/eligible-months`, `GET /allocations`, `POST /allocations`, `GET /allocations/{allocation}`).
  - **Out of Scope:** Deposits, reversals, dispositions, Phase 04 disbursements.
  - **Dependencies:** `S1`, `S2`, Phase 02 `AMENDMENT-2027-01`.
  - **Security & Permissions:** `allocations.view`, `allocations.create`; strict cross-sponsor isolation (`allocation.sponsor_id === sponsorship.sponsor_id === receipt_item.sponsor_id`); server ignores any client totals/rates.
  - **Tests / Acceptance:** `520` deposit → allocate `320` (A:`100`, B:`100`, C:`120`) → sponsor balance `200`, net treasury cash unchanged (`520`), orphan entitlements match exact shares; rate change Jan–May `100` / Jun+ `120` allocates Apr–Jul = `440`; duplicate active `(orphan_id, year, month)` returns `409`; insufficient balance returns `422`; cross-sponsor orphan rejected; ended sponsorship rejected; concurrent allocations cannot double-spend sponsor balance; missed months create zero debt/entitlements.
  - **Risks / Safeguards:** Consistent lock ordering (`sponsors` → `orphans` ascending); DB `UNIQUE` on `active_collection_key`.

- [ ] **S4 — Safe Reversals (Allocation & Deposit Unallocate-First)**
  - **Objective:** Implement separate, full, non-destructive reversals for allocations and deposit receipts with strict Unallocate-First protection and zero negative balances.
  - **Scope:**
    - `ReversalService::reverseAllocation()` (`POST /allocations/{allocation}/reverse`): full reversal only; queries active `disbursement_items` joined to `receipt_items` where `allocation_id = original.id` and rejects with `409` if **any** line is disbursed; creates separate reversal row (`UNIQUE reversed_allocation_id`), marks original `reversed`, flips `receipt_items.is_active = false`, credits sponsor ledger, posts balanced mirror internal treasury transfers, writes `audit_logs`.
    - `ReversalService::reverseDeposit()` (`POST /receipts/{receipt}/reverse`): full reversal only; locks `sponsors`, verifies `available_balance >= receipt.total_amount` (rejects with `409` otherwise — **Unallocate-First**); creates separate reversal row (`UNIQUE reversed_receipt_id`), marks original `reversed`, debits sponsor ledger, posts physical cash `out` (`sponsor_unallocated`, `is_internal_transfer = false`), writes `audit_logs`.
  - **Out of Scope:** Partial allocation reversal, partial deposit reversal, Phase 04 disbursement reversal.
  - **Dependencies:** `S1`, `S2`, `S3`.
  - **Security & Permissions:** `allocations.reverse` (independent of `receipts.reverse`), `receipts.reverse`; creator may reverse own record if holding permission (no second-user approval required); mandatory `reversal_reason`; zero `DELETE` routes.
  - **Tests / Acceptance:** Direct deposit reversal when funds are allocated returns `409`; after allocation reversal restores balance, deposit reversal succeeds and final cash/balance = `0.00`; allocation with even 1 disbursed line rejects full reversal (`409`); double reversal blocked by DB `UNIQUE`; reversed months become cleanly re-allocatable; missing reason returns `422`; unauthorized `403`.
  - **Risks / Safeguards:** Never allow negative sponsor balance; never reclaim disbursed funds.

- [ ] **S5 — Sponsor Balance Dispositions (`refund` / `donation` / `pending`)**
  - **Objective:** Record and execute explicit sponsor decisions for remaining unallocated funds (especially after sponsorship termination) without silent forfeiture or automatic donation.
  - **Scope:**
    - `SponsorDispositionService` + routes (`GET /sponsors/{sponsor}/dispositions`, `POST /sponsors/{sponsor}/dispositions`, `POST /dispositions/{disposition}/execute`, `POST /dispositions/{disposition}/cancel`).
    - `pending`: record decision (`status = 'pending'`), zero ledger/treasury movement; cancellable with reason.
    - `refund`: lock `sponsors`, verify `available_balance >= amount`, require `payment_method_id` + reason (+ optional ref/evidence), ledger `debit` (`refund`), physical cash `out` (`sponsor_refund`, `is_internal_transfer = false`) from `sponsor_unallocated`.
    - `donation`: lock `sponsors`, verify `available_balance >= amount`, require explicit reason + evidence note, ledger `debit` (`donation`), balanced internal transfer (`sponsor_donation`, `is_internal_transfer = true`) `sponsor_unallocated -> association_general`.
  - **Out of Scope:** Automatic donation on termination, Phase 04 orphan entitlement payout, Phase 05 expense spending.
  - **Dependencies:** `S1`, `S2` (shares locking/balance invariant with `S3`/`S4`).
  - **Security & Permissions:** `sponsor_accounts.dispose_pending`, `sponsor_accounts.refund`, `sponsor_accounts.donate`; mandatory reason & audit trail; zero silent donation.
  - **Tests / Acceptance:** Termination leaves residual balance untouched; `pending` writes zero ledger/treasury rows; `refund` decreases cash and balance exactly; `donation` leaves total cash unchanged while increasing `association_general`; over-disposition returns `422`; duplicate execution rejected (`409` / DB `UNIQUE`); allocated orphan entitlements remain completely intact.
  - **Risks / Safeguards:** `sponsors` + disposition row locking prevents concurrent double-refund/double-donation.

- [ ] **S6 — UI, Printable Receipts, Financial Timelines & Integration Verification**
  - **Objective:** Deliver MIRAGE-compliant Inertia React screens, printable deposit receipt, live timeline integration, and end-to-end verification across all Phase 03 invariants and prior phases.
  - **Scope:**
    - Pages/views: sponsor account summary (unallocated balance + append-only ledger), deposits list/form, printable deposit receipt (`@media print` with server number, sponsor, amount, payment method, date, cashier), allocation builder (orphan/month selector, last covered month, uncovered months, historical rate preview), allocations list/details, reversal dialogs (mandatory reason, Unallocate-First guidance), residual balance disposition UI (`refund` / `donation` / `pending`).
    - Bind live allocated/uncovered month data into `AnnualPaymentTimeline`, `SponsorLineTimeline`, and `SponsorStemTimeline` (replaces Phase 02 placeholder notice).
    - Verification: full PHPUnit feature/integration/concurrency tests, Vitest, `typecheck`, `build`, raw HEX scan, Phase 00–02 regression check, Phase 04 FK compatibility verification.
  - **Out of Scope:** Phase 04 disbursement UI/routes, Phase 05 expense UI/routes.
  - **Dependencies:** `S1`–`S5`.
  - **UI Reuse:** `ConnectedKpiBar`, `OpenKpiStrip`, `DataTable`, `Pagination`, `Dialog`, `Drawer`, `ConfirmationDialog`, `DatePicker`, `Select`, `Tabs`, `StatusBadge`, `Alert`, `AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`, `ToastContainer`.

## 6. Acceptance Criteria

- [ ] **AC1 (R1):** Sponsor deposit `520.00` creates 1 deposit receipt, credits sponsor ledger `+520.00`, adds `+520.00` cash inflow in `sponsor_unallocated`, generates unique server receipt number, and creates zero orphan entitlements.
- [ ] **AC2 (R2/R6):** Explicit allocation of `320.00` across A (`100`), B (`100`), C (`120`) leaves sponsor unallocated balance = `200.00`, creates 3 `receipt_items` with exact rate snapshots, posts balanced internal treasury transfers (total actual cash remains `520.00`), and never auto-allocates the remaining `200.00`.
- [ ] **AC3 (R3/R4):** Missed months create zero debt and zero orphan entitlement; active returning sponsor can allocate uncovered months; new sponsor explicitly selects first billing month after previous last covered month; ended sponsorships reject new allocations; cross-sponsor orphan selection fails server-side.
- [ ] **AC4 (R5):** Rate Jan–May `100.00` / Jun+ `120.00` allocated in July for Apr–Jul totals exactly `440.00` using BCMath (zero float).
- [ ] **AC5 (R7):** Direct reversal of an allocated deposit returns `409`; allocation reversal with any disbursed Phase 04 line returns `409`; full allocation reversal (`allocations.reverse`) followed by full deposit reversal (`receipts.reverse`) succeeds, prevents duplicates via DB `UNIQUE`, frees covered months, and never produces a negative balance.
- [ ] **AC6 (R8):** Ending a sponsorship never silently forfeits or donates residual funds; `refund`, explicit `donation`, and `pending` work atomically with exact ledger/treasury behavior while preserving allocated orphan entitlements.
- [ ] **AC7 (R9/Security):** All 11 permissions enforced server-side (zero role hardcoding), `receipt_number` retry handles only unique-key collisions, all sensitive events logged in `audit_logs`, and `disbursement_items.receipt_item_id` FK remains fully intact.

## 7. Required Tests & Verification

- **Feature tests:** Deposit atomicity & receipt numbering retry, ledger-derived balance, allocation multi-orphan/multi-month math & historical rate resolution, duplicate month `409`, cross-sponsor isolation `403`/`422`, ended sponsorship rejection, returning active sponsor & new sponsor start-month coverage, Unallocate-First reversals, disbursed-allocation reversal block, duplicate reversal DB `UNIQUE`, residual balance dispositions (`refund`/`donation`/`pending`), concurrent balance lock checks, RBAC `403` checks, audit logging, and full Phase 00–02 regression.
- **Frontend & static:** Vitest component tests, `npm run typecheck`, `npm run build`, raw HEX scan in `resources/js/`.
- **Database checks:** MariaDB `10.11` & SQLite `:memory:` migration/constraint compatibility (`CHECK` / triggers / `UNIQUE`).

## 8. Review Checklist

- [ ] Zero PHP float arithmetic for money (BCMath/string decimals exclusively).
- [ ] Consistent lock order (`sponsors` → `orphans` asc → target rows) enforced in every financial transaction.
- [ ] Zero double-counting of cash across `sponsor_unallocated`, `orphan_restricted`, and `association_general`.
- [ ] Zero hardcoded operational roles; all 11 permission keys dynamically configurable by `system_admin`.
- [ ] Printable deposit receipt includes receipt number, sponsor, amount, method, date, cashier, and notes.
- [ ] Audit log entries recorded for every deposit, allocation, reversal, and disposition.
- [ ] Phase 04 `disbursement_items.receipt_item_id` FK and Phase 05 boundaries preserved untouched.

## 9. Completion Conditions

Phase may be marked `DONE` only when `AMENDMENT-2027-01` (Phase 02 prerequisite) and all slices `S1`–`S6`, acceptance criteria `AC1`–`AC7`, and review checklist items are verified with zero open `Critical`/`Major` findings.

## 10. Verification Log

- **Checks run:** `<pending — documentation redesigned 2027-01-01; implementation NOT started>`
- **Verdict:** `<pending>`
- **Notes / Open items:** Requires independent review of this redesigned `SPEC.md`, approval by project owner (`status: DRAFT -> APPROVED`), and completion of Phase 02 `AMENDMENT-2027-01` prior to starting `S1`.
