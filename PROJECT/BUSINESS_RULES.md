# BUSINESS_RULES.md — Domain Rules and Invariants

Canonical source of truth for all business rules, including the **Formal Business Model Amendment (`2027-01-01`)** establishing independent sponsor accounts, two-step deposit/allocation accounting, strictly one active sponsor per orphan, and the `active`/`ended`-only sponsorship lifecycle. Reference rule IDs (e.g., `BR-05`) in phase specs and tests.

> **Amendment Note (`2027-01-01`):** Rules `BR-05`, `BR-06`, `BR-07`, `BR-12`–`BR-18`, `BR-27`, and `BR-31`–`BR-36` reflect the project owner's approved business model. Older assumptions (single-step receipt-to-orphan allocation, `paused`/`resumed` sponsorship states, `sponsorships.override` bypassing single-active-sponsor uniqueness, sponsor receivables/debts, and daily proration) are **superseded and prohibited**.

> **Phase 05 Simplification Amendment (`2027-01-02`):** Phase 05 v1 is a **simple actual-expense recording system** (not a budgeting or financial-control system). Each actual payment is recorded as an independent `association_expenses` record; repeated category/month combinations are explicitly allowed without partial-payment linking (`BR-21` amended). Monthly/annual budgets, category allocations, spending limits, and budget-overrun approval workflows (`BR-22`, `BR-23`, `Workflow H`, and `Association Allocation`) are **excluded from Phase 05 v1** (retained below as traceable historical record).

---

## 1. Core Domain Concepts

| Term | Definition |
|---|---|
| **Family (`أسرة`)** | Grouping record for shared household data defined by **paternal lineage** (same deceased father, mother info, `orphan_type`, address, phones). Children from different fathers belong to separate families; every child remains an independent orphan profile inheriting `families.orphan_type`. |
| **Orphan (`يتيم`)** | Independent beneficiary with a permanent unique code (`orphan_code`) unaffected by sponsor, guardian, or status changes. |
| **Guardian (`مسؤول`)** | Authorized person receiving disbursements on the orphan's behalf (mother, uncle, grandparent, etc.). Historical guardians are preserved. |
| **Sponsor (`كافل`)** | Independent donor entity with a permanent unique code (`sponsor_code`) and an **independent unallocated financial account**; can sponsor one or multiple orphans simultaneously or historically. No third-party payer accounts exist in v1. |
| **Sponsorship (`كفالة`)** | Time-bounded independent contract linking one orphan to one sponsor. Only two lifecycle states exist: **`active`** and **`ended`**. No pause/resume state exists. |
| **Sponsor Deposit (`إيداع كافل`)** | Actual cash received from a registered sponsor, credited in full to that sponsor's unallocated account balance and recorded as a single cash inflow in `treasury_transactions` (`sponsor_unallocated`). Not automatically assigned to any orphan or billing month. |
| **Sponsor Unallocated Balance (`رصيد الكافل غير المخصص`)** | Derived strictly via `SponsorAccountBalance`: **`ledger_balance`** = `SUM(credit) - SUM(debit)` from append-only `sponsor_account_transactions`; **`pending_reserved`** = `SUM(amount)` of active `status = 'pending'` rows in `sponsor_balance_dispositions`; **`available_to_spend`** = `ledger_balance - pending_reserved`. Reserved pending amounts cannot be allocated, refunded, donated, or consumed by deposit reversal until explicitly executed or cancelled. |
| **Allocation (`تخصيص داخلي`)** | Explicit internal accounting operation moving funds from a sponsor's unallocated balance to selected eligible orphan(s) and full calendar billing month(s) using the historical rate effective for each billing month. Zero net impact on total treasury cash. |
| **Allocated Orphan Entitlement (`استحقاق مخصص لليتيم`)** | Funds explicitly allocated to an orphan and billing month (stored in `receipt_items`, linked to `sponsorship_allocations`). Never created automatically by calendar passage or deposits alone. Preserved even after sponsorship termination until disbursed. |
| **Disbursed (`مسلّم`)** | Money actually handed to the verified current guardian on an approved disbursement receipt (Phase 04). Leaves treasury from `orphan_restricted`. |
| **Restricted Orphan Balance (`رصيد اليتيم المقيّد`)** | `allocated_orphan_share - disbursed_amount`. Belongs strictly to the orphan and is **never** sponsor residual balance, association surplus, or general expense funds. |
| **Uncovered Month (`شهر غير مغطى`)** | Operational indicator of a billing month under an active sponsorship (or gap between ended and new sponsorships) with **no** active allocation. Never a sponsor debt or orphan entitlement. |
| **Last Covered Month (`آخر شهر مغطى فعلياً`)** | The latest `(billing_year, billing_month)` with an **active successful allocation** for the orphan—never the last deposit date, attempted allocation, or disbursement date. |
| **Actual Treasury Cash (`النقد الفعلي في الخزينة`)** | Total physical/actual cash held across the three fund buckets (`sponsor_unallocated + orphan_restricted + association_general`). Internal transfers (`allocation_transfer`, `allocation_reversal`, `sponsor_donation`, `surplus_transfer`) have zero net effect on actual cash. |
| **Association Allocation (`مخصص مصروفات`)** | *(EXCLUDED from Phase 05 v1 — Amendment `2027-01-02`)* Previously planned monthly budget per expense category; not implemented in Phase 05 v1. |

---

## 2. Business Rules & Invariants

### Entity Independence & History
- **BR-01:** Orphan and sponsor profiles are strictly independent; creating or ending a sponsorship never merges or deletes either profile.
- **BR-02:** Every orphan receives a unique, immutable `orphan_code`; every sponsor receives a unique, immutable `sponsor_code`.
- **BR-03:** Complete historical records are preserved: terminated beneficiaries, ended sponsorships, past guardians, and financial records are never hard-deleted.
- **BR-04:** Changing an orphan's guardian closes the previous guardian's `effective_to` date and records a new active guardian row in the **same transaction**. Closing the current guardian without assigning a replacement is forbidden unless the orphan's benefit is `terminated`. Only the active guardian may receive disbursements unless a documented exception is approved.

### Sponsorship Lifecycle, Uniqueness & Coverage
- **BR-05 (One Active Sponsor per Orphan — Absolute Invariant):** An orphan may have **only ONE active sponsorship** at any moment. Creating a new sponsorship while another `active` sponsorship exists for that orphan **must be rejected**; the existing sponsorship must first be explicitly ended. **No permission (including any legacy `sponsorships.override`) may bypass this invariant.** Enforced inside `DB::transaction()` locking the parent `orphans` row (`lockForUpdate()`) **and** via a database-level unique guard (`UNIQUE (orphan_id, active_sponsorship_key)`).
- **BR-06 (Active / Ended Lifecycle Only — No Pause/Resume):** Sponsorship lifecycle states are strictly **`active`** and **`ended`**. No `paused` status, pause operation, resume operation, or pause/resume alert exists. Missing payments never pause or terminate a sponsorship. Derived `orphans.sponsorship_status` priority is strictly **`active ('sponsored') > ended ('ended') > 'unsponsored'`**. Ending a sponsor records `end_date` and `end_reason`; a returning or new sponsor always creates a **new** sponsorship record preserving historical gaps.
- **BR-07 (Full Calendar Months, Explicit Start Month & Gaps — No Proration):**
  - Billing uses **full calendar months only**; daily proration is strictly prohibited.
  - When creating a sponsorship, authorized staff explicitly select the first covered billing month (`start_billing_year`, `start_billing_month`) — e.g., starting on January 15 allows selecting January (full month) or February (full month).
  - Distinguish explicitly between creation date (`start_date`), termination date (`end_date`), selected first billing month (`start_billing_year`, `start_billing_month`), and actually allocated billing months.
  - **Last covered month** is strictly the latest `(billing_year, billing_month)` with an active successful allocation.
  - **Active returning sponsor:** Missed months remain uncovered (not debts); when the sponsor deposits funds later, authorized staff may explicitly allocate those eligible uncovered months under the still-active sponsorship.
  - **New sponsor after termination:** Show the previous sponsorship's last covered month; the employee explicitly selects the new sponsorship's first billing month (which may precede the new sponsorship's creation date if it follows the previous sponsorship's last covered month, without forcing retroactive allocation). An **ended** sponsorship may **never** be referenced to create new allocations after its termination.
  - **Approved M-4 Billing-Month & Lifecycle Policies (FINAL — Owner-Approved):**
    - **D1 — Minimum Selectable First Billing Month:** The earliest selectable first billing month is strictly the calendar month containing **`orphans.benefit_start_date`**. `sponsorships.start_date` does **not** independently restrict the first billing month. When a previous ended sponsorship exists, the new sponsorship may cover eligible uncovered months strictly after the previous sponsorship's last successfully allocated billing month—never reallocating an already-allocated month, never preceding `orphans.benefit_start_date`, and never violating any lifecycle/eligibility rule. Contract `start_date`, selected first billing month, and last successfully allocated billing month remain distinct concepts; last covered month is never determined by deposit, receipt, creation, or disbursement date.
    - **D2 — Current & Past Months Only (No Future-Month Allocation):** *(SUPERSEDED by `AMENDMENT-2027-02` — see Phase 03 SPEC §9; text retained as historical record)* Billing-month allocation is permitted strictly for the **current calendar month** (in the application's configured business timezone) and **eligible uncovered past months**. **Future billing months are strictly rejected server-side** (UI hiding alone is insufficient). Sponsors may still deposit funds in advance; advance deposits remain in `sponsor_unallocated` until eligible allocation.
    - **AM2 — Future-Month Allocation & Price-Change Shortfall (`AMENDMENT-2027-02`, DRAFT):** Future billing months may be allocated with no cap; a later price rise leaves the month **not covered** until the shortfall is topped up (operational indicator, never a sponsor debt); a later price drop keeps the month covered and the surplus stays with the orphan as charity (no refund, no ledger/treasury movement). Details: Phase 03 SPEC §9.
    - **D3 — Immediate `'sponsored'` Status Upon Active Contract Creation:** When an active sponsorship contract (`status = 'active'`) is successfully created, `orphans.sponsorship_status` becomes **`'sponsored'`** **immediately**, even when the selected first billing month is in the future. `sponsorship_status` reflects the existence of an active contract—not whether a deposit or billing-month allocation has occurred. Only `'sponsored'`, `'unsponsored'`, and `'ended'` exist (no `'paused'` sponsorship status).
    - **D4 — First-of-Month Age Reference Date (`YYYY-MM-01`):** See `BR-09` below.
- **BR-08:** Terminating a family/orphan benefit records `benefit_end_date` and `benefit_end_reason`, preserves and flags any remaining undistributed allocated orphan balance for settlement review, and retains all history.

### Age Brackets, Rates & Policies
- **BR-09 (Per-Month Historical Effective-Dated Rates & Age Brackets — `D4`, `R-MAJ-4`):** Age brackets and sponsorship amounts are configurable and effective-dated (`effective_from` / `effective_to`). At sponsorship creation, `sponsorships.age_bracket_id` and `sponsorships.sponsorship_rate_id` record the **initial contract snapshot** evaluated on `YYYY-MM-01` of `(start_billing_year, start_billing_month)`. During Phase 03 allocations, the orphan's age and applicable rate **must be independently evaluated for EACH individual billing month** on **`YYYY-MM-01`** of that month—**never** reusing the initial contract snapshot across later months without recalculation, and never using current age, end-of-month age, deposit date, or allocation date. *Example:* An orphan turns 6 on `2027-04-15`: April allocation evaluates age on `2027-04-01` (= 5 → `0–6` bracket & April rate); May allocation evaluates age on `2027-05-01` (= 6 → `6–12` bracket & May rate). Every allocation line preserves `sponsorship_rate_id`, `orphan_share`, `association_share`, and `total_amount` snapshots. Updating a rate never recalculates past allocations retroactively.
- **BR-10:** Generate advance alerts (configurable per `age_brackets.alert_months_before`, default 3 months prior) before an orphan crosses into a higher age bracket, showing current rate, new rate, and effective date. Alert generation runs daily via Laravel Scheduler (plus safe manual trigger), must be **idempotent** (DB `UNIQUE` `active_alert_key`), and handled alerts transition to `acknowledged`/`resolved` while preserving history.
- **BR-11:** Default end-of-sponsorship policy is configurable via `age_brackets` admin UI (no hardcoded age/gender limits). Exceptions require documented administrative approval.

### Three-Way Financial Separation, Sponsor Accounts & Non-Destructive Corrections
- **BR-12 (Three Separate Financial Concepts — Never Collapsed):** Strictly separate:
  1. **Sponsor Unallocated Balance** (deposited by sponsor, not yet allocated to orphans).
  2. **Allocated Orphan Entitlement** (internally assigned to an orphan and billing month; further split into **disbursed** vs. **undistributed / restricted orphan balance**).
  3. **Actual Treasury Cash** (physical cash received and held across `sponsor_unallocated`, `orphan_restricted`, and `association_general`).
- **BR-13 (Cash-Basis Treasury Inflows & No Double Counting):** Actual treasury cash inflow is recorded **only** when cash is physically received as a sponsor deposit (into `sponsor_unallocated`). Unpaid/uncovered months never enter the treasury. Internal allocations and explicit balance donations are **balanced internal transfers with zero net effect on total cash**—never counted as a second cash inflow.
- **BR-14 (Strict Fund Bucket Isolation):**
  - `sponsor_unallocated` funds belong to the sponsor's account until explicitly allocated, refunded, or explicitly donated.
  - `orphan_restricted` funds belong strictly to the orphan once allocated and remain preserved even if the sponsorship ends.
  - Neither `sponsor_unallocated` nor `orphan_restricted` may **ever** be counted as association surplus or used for general association expenses.
- **BR-15 (Two-Step Deposit & Explicit Multi-Orphan Allocation):**
  - **Step 1 — Deposit (`receipts`):** Belongs to **one** registered sponsor. Server generates a unique `receipt_number` (DB `UNIQUE` with bounded retry on unique-key collision only). Records full cash amount as a ledger `credit` in `sponsor_account_transactions` and a cash inflow into `sponsor_unallocated`. **Never** auto-assigns to any orphan or billing month. No third-party payer accounts exist in v1 (record under the registered sponsor).
  - **Step 2 — Allocation (`sponsorship_allocations` + `receipt_items`):** Separate explicit operation selecting one sponsor, one or more eligible orphans/sponsorships **belonging to that same sponsor**, and full calendar billing month(s). Deducts total from sponsor unallocated balance via ledger `debit`, creates entitlement lines (`receipt_items`) with historical rate snapshots, and posts balanced internal treasury transfers (`out` from `sponsor_unallocated`, `in` to `orphan_restricted` for orphan share, `in` to `association_general` for association share). Residual sponsor funds remain unallocated and are **never** auto-allocated.
- **BR-16 (Duplicate Allocation Guard):** Enforce uniqueness against double-allocation of the same `(orphan_id, billing_year, billing_month)` across all active (non-reversed) `receipt_items` via DB `UNIQUE (orphan_id, billing_year, billing_month, active_collection_key)`. Cross-sponsor allocations are strictly prohibited (`allocation.sponsor_id === sponsorship.sponsor_id === receipt_item.sponsor_id`).
- **BR-17:** A Phase 04 disbursement cannot exceed the orphan's available **allocated-and-undistributed** (`orphan_restricted`) balance. Unallocated sponsor funds and unpaid months are never disbursable.
- **BR-18 (Immutable Financial Records, Distinct Reversals & Unallocate-First):**
  - Approved financial records (`receipts`, `sponsorship_allocations`, `receipt_items`, `sponsor_account_transactions`, `sponsor_balance_dispositions`, `disbursements`, `association_expenses`, `treasury_transactions`) are **immutable** and never hard-deleted.
  - **Allocation Reversal (`allocations.reverse`):** Reverses an entire allocation (no partial allocation reversal in v1). Rejected if **any** entitlement line in that allocation has been used in a Phase 04 disbursement. Creates a separate reversal record (`UNIQUE reversed_allocation_id`), flips `receipt_items.is_active = false`, credits back the sponsor's unallocated balance, posts balanced mirror internal treasury transfers, requires mandatory reason, and logs `audit_logs`. Independent from `receipts.reverse`.
  - **Deposit Receipt Reversal (`receipts.reverse` — Unallocate-First & Respects Pending Reservations):** Corrects a data-entry mistake in full (no partial deposit reversal in v1). Creates a separate reversal record (`UNIQUE reversed_receipt_id`, pointing to original receipt ID; `reversed_receipt_id <> id`), requires mandatory reason, posts debit ledger entry and cash `out` from `sponsor_unallocated`, and logs `audit_logs`. **Rejected (`409`)** if **`available_to_spend < receipt.total_amount`** (i.e., funds were consumed by allocations, refunds, donations, or reserved by an active `pending` disposition). Previously allocated-but-undistributed funds **must** be reversed via allocation reversal first, and conflicting `pending` reservations must be cancelled first. Negative sponsor balances are strictly prohibited.
  - **Single-User Reversal Authorization:** Both `receipts.reverse` and `allocations.reverse` are dedicated, independent permissions. The creator of a receipt or allocation may reverse it if they hold the corresponding permission; no mandatory second-user approval is required.
- **BR-31 (No Sponsor Receivables or Automatic Debts):** Charitable sponsorships never create financial debts or accounts receivable when a sponsor misses a month. Missed months remain visible solely as operational follow-up indicators (uncovered months). No orphan entitlement is created unless an explicit allocation succeeds.
- **BR-32 (Sponsor Residual Balance Disposition & Pending Reservation):** When a sponsorship ends, any remaining sponsor unallocated balance is **never** silently forfeited, transferred, or donated. Silence does not constitute consent. The association must contact the sponsor and record one explicit decision in `sponsor_balance_dispositions`:
  - **`pending` (Reservation Without Financial Movement — `NM-1`):** While pending, `disposition_type` is **`'pending'`** and reserves its full `amount` (`pending_reserved += amount`, reducing `available_to_spend = ledger_balance - pending_reserved`) so the reserved amount **cannot** be allocated, refunded, donated, or consumed by deposit reversal or any concurrent operation. Creates **zero** entries in `sponsor_account_transactions` or `treasury_transactions`. Never interpreted as consent to donate. Requires `sponsor_accounts.dispose_pending`, `available_to_spend >= amount` under `sponsors.lockForUpdate()`, reason, and `audit_logs`.
    - **Execute as `refund`:** Transitions `disposition_type` from `'pending'` → **`'refund'`** and `status` from `'pending'` → `'executed'`, requiring `payment_method_id` (+ reference/reason), consuming the pending reservation **exactly once**, atomically writing ledger `debit` (`refund`) and physical cash `out` (`sponsor_refund`). Failed execution leaves the pending reservation intact.
    - **Execute as `donation`:** Transitions `disposition_type` from `'pending'` → **`'donation'`** and `status` from `'pending'` → `'executed'`, requiring `evidence_note` (+ reason), consuming the pending reservation **exactly once**, atomically writing ledger `debit` (`donation`) and balanced internal transfer (`sponsor_donation`, shared `transfer_group_id`). Failed execution leaves the pending reservation intact.
    - **Cancel:** Transitions `status` from `'pending'` → `'cancelled'` with mandatory reason + `audit_logs`, releasing the reservation **exactly once** with zero ledger or treasury movement.
  - **`refund`:** Return selected amount (`<= available_to_spend` for direct refund, or consuming its own reserved amount when executing a `pending` disposition) to the sponsor (`debit` sponsor ledger + actual cash `out` from `sponsor_unallocated`; requires `payment_method_id`, reference, reason, `sponsor_accounts.refund`).
  - **`donation`:** Explicit sponsor-authorized transfer (`<= available_to_spend` for direct donation, or consuming its own reserved amount when executing a `pending` disposition) to association general funds (`debit` sponsor ledger + balanced internal transfer `sponsor_unallocated -> association_general` sharing one `transfer_group_id`; requires reason, evidence note, `sponsor_accounts.donate`; **not** a new cash inflow).
  - Duplicate execution/cancellation and over-disposition are prevented via `sponsors.lockForUpdate()` + disposition row lock + ledger uniqueness. Allocated orphan entitlements are strictly excluded from residual balance.
  - **Out of Scope in v1:** Reversal of an already-`executed` refund or donation is **outside v1 scope** (executed dispositions are immutable unless a future policy is formally approved).
- **BR-33 (Append-Only Sponsor Account Ledger & Derived Balance Contract):** `sponsor_account_transactions` is append-only (no edits/deletes). All balance checks use one shared server-side contract (`SponsorAccountBalance`) evaluated inside `DB::transaction()` after `sponsors.lockForUpdate()`:
  - `ledger_balance = SUM(credit) - SUM(debit)`
  - `pending_reserved = SUM(amount)` of `sponsor_balance_dispositions` where `status = 'pending'`
  - `available_to_spend = ledger_balance - pending_reserved`
  No mutable balance column may serve as the source of truth.
- **BR-34 (Atomic Financial Locking Order):** All financial mutations lock rows in strict consistent order inside `DB::transaction()`: (1) `sponsors` row (`lockForUpdate()`) first, (2) relevant `orphans` rows ordered by ascending `id` (for allocations), (3) target financial rows (`sponsorships`, `sponsorship_allocations`, `receipts`, `sponsor_balance_dispositions`).
- **BR-35 (Exact Decimal Arithmetic):** All money columns use `DECIMAL(12,2)` and all financial calculations use BCMath/exact string-safe decimal arithmetic (`bcadd`, `bcsub`, `bccomp`). Floating-point arithmetic for money is strictly prohibited.
- **BR-36 (Permission-Based Financial Authorization):** Every Phase 03 authorization check is strictly permission-based (never hardcoded to operational role names). Role permissions remain configurable solely by `system_admin`.

### Association Expenses & Aggregate Salaries
- **BR-19:** The system does **not** manage individual employee records or individual payroll. Salaries are recorded strictly as **aggregate payments** under the salaries expense category per financial month (`billing_year`, `billing_month`).
- **BR-20 (Three Distinct Expense Dates):** Preserve three separate values on every association expense record: (1) the financial period (`billing_year`, `billing_month`) to which the expense belongs, (2) the actual payment date (`payment_date`), and (3) the automatic recording timestamp (`created_at`). Historical reporting must never confuse the expense period with the payment date or recording timestamp.
- **BR-21 (Independent Actual Expense Records & Available Balance Guard — Amended `2027-01-02`):** Every actual association payment is recorded as an **independent** expense record with an automatically server-generated `voucher_number` under a reusable general `expense_category` and financial month `(billing_year, billing_month)`. Repeated category and month combinations are explicitly allowed without linking records together as partial payments. An expense may be posted **only** if `amount <= available association_general balance` (deficits in `association_general` are rejected). Monthly and annual totals aggregate all active (`status = 'posted'`, non-reversed) records.
- **BR-22 *(EXCLUDED from Phase 05 v1 — Amendment `2027-01-02`; retained as historical record)*:** ~~When actual spending exceeds a category's monthly allocation, display the exact overrun clearly and require appropriate authorization/approval—never silently increase the allocation.~~ *(No monthly budgets, category limits, or overrun workflows exist in Phase 05 v1.)*
- **BR-23 *(EXCLUDED from Phase 05 v1 — Amendment `2027-01-02`; retained as historical record)*:** ~~Monthly allocation changes are effective-dated and never alter historical month calculations.~~ *(No monthly category allocations exist in Phase 05 v1; effective-dating remains active for `sponsorship_rates` under `BR-09`.)*

### In-Kind Aid
- **BR-24:** In v1, in-kind aid tracks **disbursements only** (recipient family or orphan, aid type, quantity, date, staff member, notes). No warehouse stock tracking is required.

### Audit & Security
- **BR-25:** Every sensitive action (profile creation/update, guardian change, sponsorship creation/ending, rate change, deposit/reversal, allocation/reversal, balance disposition, expense category change, expense posting/reversal, aid disbursement, role/permission change, report export) must write an immutable `audit_logs` entry capturing actor, action, target, reason, and relevant financial context.
- **BR-26:** Enforce role-based, permission-only access control on the server side for every route, service operation, and resource (never rely on UI hiding alone).

### Operational Gaps, Guardians, Exceptions & Treasury Adjustments
- **BR-27 (Uncovered Months & Gaps — No Proration, No Arrears Debt):** Unpaid months during an `active` sponsorship and un-sponsored gaps between an ended sponsorship and a new sponsorship are tracked strictly as **uncovered months / operational follow-up indicators**—never as sponsor debt, accounts receivable, orphan entitlements, or treasury cash. Full calendar months apply; daily proration is disabled.
- **BR-28 (Guardian Change With Existing Balance):** When an orphan's guardian changes while an allocated restricted balance remains, the new verified active guardian receives disbursements only after identity verification and the `guardians` transition are logged in `audit_logs` (optional independent approval step configurable via `system_settings`).
- **BR-29 (Payout Exception Policy):** Disbursing to anyone other than the current active guardian requires `management_auditor` or `system_admin` approval, a mandatory `exception_note`, optional supporting attachment, and prominent flagging in `audit_logs` and disbursement reports.
- **BR-30 (Surplus Transfer & Adjustments):** `surplus_transfer` and `adjustment` entries in `treasury_transactions` are strictly restricted to `fund_bucket = 'association_general'`, require `management_auditor` or `system_admin` approval plus a mandatory reason, and write immutable `audit_logs`. **`orphan_restricted` and `sponsor_unallocated` funds may NEVER be transferred into association surplus or general expenses** (except via an explicit sponsor-authorized `sponsor_donation` disposition under `BR-32`).

---

## 3. State Transitions

| Entity | From | Trigger / Action | To | Required Permission / Role | Conditions |
|---|---|---|---|---|---|
| `orphans.benefit_status` | `active` | Terminate benefit | `terminated` | `orphans.terminate_benefit` | Reason & date required; review remaining allocated balance |
| `orphans.benefit_status` | `terminated` | Re-activate benefit | `active` | `management_auditor` / `system_admin` | Documented reason required |
| `sponsorships.status` | `active` | End sponsorship | `ended` | `sponsorships.update` | Date & reason required; history preserved; prompts review of sponsor unallocated balance |
| `receipts.status` | `posted` | Reverse deposit receipt | `reversed` | `receipts.reverse` | Full reversal only; `available_to_spend >= receipt.total_amount` (respects `pending_reserved`); mandatory reason; separate reversal row (`UNIQUE reversed_receipt_id`, `<> id`); no second-user approval required |
| `sponsorship_allocations.status` | `posted` | Reverse allocation | `reversed` | `allocations.reverse` | Full reversal only; zero included lines disbursed in Phase 04; mandatory reason; separate reversal row (`UNIQUE reversed_allocation_id`, `<> id`); no second-user approval required |
| `sponsor_balance_dispositions.status` | `pending` | Execute pending decision | `executed` | `sponsor_accounts.refund` / `sponsor_accounts.donate` | Explicit decision updates `disposition_type` (`pending` → `refund` requiring `payment_method_id`, OR `pending` → `donation` requiring `evidence_note`); `sponsors` & disposition locks; consumes reservation exactly once (immutable in v1; failure leaves reservation intact) |
| `sponsor_balance_dispositions.status` | `pending` | Cancel pending decision | `cancelled` | `sponsor_accounts.dispose_pending` | Mandatory reason; releases reservation exactly once; zero financial movement |
| `disbursements.status` | `posted` | Reverse / cancel | `reversed` | Authorized approver | Compensating reversal & treasury entry; reason required |
| `association_expenses.status` | `posted` | Reverse / cancel | `reversed` | `expenses.reverse` | Compensating reversal row (`UNIQUE reversed_expense_id`) & `association_general` treasury entry (`expense_reversal`); mandatory reason & `audit_logs`; no second-user approval required |

*(Note: Sponsorship `paused` and `resumed` transitions are **removed and prohibited** per `BR-06`.)*

---

## 4. Policies & Standards

- **Precision:** Store all currency amounts as `DECIMAL(12, 2)` and compute strictly with BCMath/exact string decimals (never floats).
- **Timezone & Dates (`R-MAJ-1`):** Store timestamps in UTC (`config('app.timezone') = 'UTC'`); compute current calendar month server-side using `config('app.business_timezone') = env('APP_TIMEZONE', 'Africa/Tripoli')` (never browser/device timezone); store financial months explicitly as `(billing_year, billing_month)` integers so reporting is timezone-safe.
- **Printing & Paper Receipts:** Both deposit receipts (Phase 03) and disbursement receipts (Phase 04) must have print-ready layouts with unique server-generated numbers; disbursement receipts include signature/thumbprint space for guardians.
- **Search:** Support fast lookup by orphan name, `orphan_code`, `national_id`, `legacy_serial`, `family_book_number`, deceased father name, mother/guardian name, phone number, family name, and area/address.

---

## 5. Financial Workflows & Reconciliation

### Workflow A — Sponsor Deposit (Unallocated Cash Inflow)
1. Sponsor has 3 active orphans: A (`100.00`/mo), B (`100.00`/mo), C (`120.00`/mo).
2. Sponsor physically pays `520.00`. Cashier records 1 deposit `receipt` (`total_amount = 520.00`, `orphan_share_total = NULL`, `association_share_total = NULL`, server-generated `receipt_number`).
3. Inside one `DB::transaction()` (locking `sponsors`):
   - `sponsor_account_transactions`: `credit` `520.00` (`deposit`).
   - `treasury_transactions`: `in` `520.00`, `fund_bucket = 'sponsor_unallocated'`, `transaction_type = 'deposit'`, `is_internal_transfer = false`.
   - `audit_logs`: `receipt.deposited`.
4. Sponsor unallocated balance = **`520.00`**. Actual treasury cash = **`520.00`**. Orphan entitlements = **`0.00`**.

### Workflow B — Explicit Allocation (Internal Balanced Transfer)
1. Employee opens allocation for that sponsor, selects A, B, and C for the eligible billing month (assuming split: `100 = 85 orphan + 15 assoc`; `120 = 100 orphan + 20 assoc`).
2. Inside one `DB::transaction()` (locking `sponsors`, then `orphans` in ascending `id`):
   - Confirms `available_to_spend (520.00) >= total (320.00)` and all sponsorships are active & owned by that sponsor.
   - Creates `sponsorship_allocations` (`total_amount = 320.00`, `orphan_share_total = 270.00`, `association_share_total = 50.00`).
   - Creates 3 `receipt_items` rows (`allocation_id`, `sponsor_id`, `sponsorship_id`, `orphan_id`, `sponsorship_rate_id`, `(billing_year, billing_month)`, exact shares, `is_active = true`).
   - `sponsor_account_transactions`: `debit` `320.00` (`allocation`).
   - `treasury_transactions` (all `is_internal_transfer = true`, `payment_method_id = NULL`, net cash impact = **`0.00`**):
     - `out` `320.00` from `sponsor_unallocated`
     - `in` `270.00` to `orphan_restricted`
     - `in` `50.00` to `association_general`
   - `audit_logs`: `allocation.posted`.
3. Resulting balances:
   - Sponsor unallocated balance: **`200.00`** (stays untouched; never auto-allocated).
   - Allocated orphan restricted entitlements: **`270.00`** (A: `85.00`, B: `85.00`, C: `100.00`).
   - Association general available funds: **`50.00`**.
   - Actual total treasury cash: `200.00 + 270.00 + 50.00` = **`520.00`** (zero double-counting).

### Workflow C — Historical Rate & First-of-Month Age Bracket Resolution (`D4`)
1. Rate: Jan–May `100.00`; June onward `120.00`.
2. In July, sponsor allocates April, May, June, and July (all `<=` current calendar month per `D2`).
3. For each month, the orphan's age is evaluated on **`YYYY-MM-01`** (`D4`)—a birthday occurring mid-month does **not** change that month's age bracket; the new bracket starts on the **following** billing month.
4. System resolves rate **by billing month**: April (`100.00`) + May (`100.00`) + June (`120.00`) + July (`120.00`) = **`440.00`**.
5. Each `receipt_items` row stores its exact `sponsorship_rate_id` and share snapshot.

### Workflow D — Disbursing Allocated Entitlement to Guardian (Phase 04)
1. Orphan A has `85.00` allocated restricted balance.
2. Disbursement officer verifies active guardian (`is_current = true`) and posts `disbursement` for `85.00` linked to `receipt_items`.
3. `treasury_transactions`: `out` `85.00` from `fund_bucket = 'orphan_restricted'`, `is_internal_transfer = false`.
4. Actual cash decreases by `85.00`; orphan A restricted balance becomes `0.00`. Even if the sponsorship had ended earlier, the entitlement remained preserved until disbursed.

### Workflow E — Unallocate-First Reversal (Allocation Reversal → Deposit Reversal)
1. Deposit receipt `#R-100` (`520.00`) was entered erroneously, and `320.00` was already allocated (leaving `200.00` unallocated). None of the `320.00` has been disbursed.
2. Direct `POST /receipts/{id}/reverse` is **REJECTED (`409`)** because `available_to_spend (200.00) < 520.00`.
3. Authorized user with `allocations.reverse` reverses allocation `#A-10`:
   - Checks zero included `receipt_items` have active `disbursement_items`.
   - Creates separate reversal allocation row (`reversed_allocation_id = A-10`, `UNIQUE`), marks `#A-10` `status = 'reversed'`, sets `receipt_items.is_active = false`.
   - `sponsor_account_transactions`: `credit` `320.00` (`allocation_reversal`).
   - `treasury_transactions`: mirror internal transfers (`in` `320.00` `sponsor_unallocated`, `out` `270.00` `orphan_restricted`, `out` `50.00` `association_general`).
   - Sponsor unallocated balance is restored to **`520.00`**.
4. Authorized user with `receipts.reverse` reverses deposit `#R-100`:
   - Confirms `available_to_spend (520.00) >= 520.00`.
   - Creates separate reversal receipt row (`reversed_receipt_id = R-100`, `UNIQUE`), marks `#R-100` `status = 'reversed'`.
   - `sponsor_account_transactions`: `debit` `520.00` (`deposit_reversal`).
   - `treasury_transactions`: `out` `520.00` from `sponsor_unallocated` (`is_internal_transfer = false`).
   - Final sponsor balance = **`0.00`**, actual cash = **`0.00`**.

### Workflow F — Sponsorship Termination & Residual Sponsor Balance Disposition
1. Sponsor ends sponsorship with `200.00` remaining in `sponsor_unallocated` (plus `270.00` already allocated to orphans and not yet disbursed).
2. System preserves the `270.00` orphan entitlements untouched and displays residual unallocated balance = `200.00`.
3. Association contacts sponsor and records explicit disposition:
   - **Refund `200.00`:** `debit` ledger `200.00` (`refund`) + cash `out` `200.00` from `sponsor_unallocated` (`payment_method_id` + reference).
   - **OR Explicit Donation `200.00`:** `debit` ledger `200.00` (`donation`) + internal transfer `out` `200.00` `sponsor_unallocated` & `in` `200.00` `association_general` (`is_internal_transfer = true`).
   - **OR Pending `200.00` (`NM-1`):** `disposition_type = 'pending'`, `status = 'pending'`, reserves `200.00` (`pending_reserved = 200.00`, `available_to_spend = 0.00`), zero ledger/treasury movement; blocks allocations, refunds, donations, and deposit reversals against those `200.00`. When executed later, `disposition_type` transitions to `'refund'` (requires `payment_method_id` + cash `out`) or `'donation'` (requires `evidence_note` + internal transfer), consuming the reservation once; failure leaves it intact; cancellation releases it once with zero financial movement.

### Workflow G — Actual Association Expenses & Treasury Separation (Phase 05)
1. Total `association_general` inflows (from sponsorship allocations + explicit sponsor donations) = `20,000.00`.
2. Association records independent actual expenses for the financial month: two aggregate salary expense records (`3,000.00` and `7,000.00`, zero individual employee records) + rent (`7,000.00`) = `17,000.00` total actual expenses.
3. Association general net balance = `20,000.00 - 17,000.00 = 3,000.00`. Both `orphan_restricted` and `sponsor_unallocated` balances are **strictly excluded**.

### Workflow H — Monthly Budget Overrun *(EXCLUDED from Phase 05 v1 — Amendment `2027-01-02`)*
*Superseded and excluded from Phase 05 v1. No monthly category budgets, spending limits, overrun approvals, or `budget_overrun` alerts are implemented in Phase 05 v1.*
