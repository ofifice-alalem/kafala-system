# BUSINESS_RULES.md — Domain Rules and Invariants

Canonical source of truth for all business rules derived from the master functional specification. Reference rule IDs (e.g., `BR-05`) in phase specs and tests.

---

## 1. Core Domain Concepts

| Term | Definition |
|---|---|
| **Family (`أسرة`)** | Grouping record for shared household data defined by **paternal lineage** (same deceased father, mother info, `orphan_type`, address, phones). Children from different fathers belong to separate families; every child remains an independent orphan profile inheriting `families.orphan_type`. |
| **Orphan (`يتيم`)** | Independent beneficiary with a permanent unique code (`orphan_code`) unaffected by sponsor, guardian, or status changes. |
| **Guardian (`مسؤول`)** | Authorized person receiving disbursements on the orphan's behalf (mother, uncle, grandparent, etc.). Historical guardians are preserved. |
| **Sponsor (`كافل`)** | Independent donor entity with a permanent unique code (`sponsor_code`); can sponsor one or multiple orphans simultaneously or historically. |
| **Sponsorship (`كفالة`)** | Time-bounded independent contract linking one orphan to one sponsor. Ending a sponsorship never deletes either party or past history. |
| **Due (`مستحق`)** | Theoretical amount expected for active periods based on effective-dated rates. Not cash in treasury. |
| **Collected (`محصل`)** | Money actually received from a sponsor and posted on an approved receipt. Enters treasury. |
| **Disbursed (`مسلّم`)** | Money actually handed to the verified current guardian on an approved disbursement receipt. Leaves treasury. |
| **Restricted Orphan Balance** | `collected_orphan_share - disbursed_amount`. Belongs strictly to the orphan and is **never** association surplus or general expense funds. |
| **Association Allocation (`مخصص`)** | Planned monthly budget per expense category (e.g., rent, aggregate salaries). Planned != actually spent. |

---

## 2. Business Rules & Invariants

### Entity Independence & History
- **BR-01:** Orphan and sponsor profiles are strictly independent; creating or ending a sponsorship never merges or deletes either profile.
- **BR-02:** Every orphan receives a unique, immutable `orphan_code`; every sponsor receives a unique, immutable `sponsor_code`.
- **BR-03:** Complete historical records are preserved: terminated beneficiaries, ended sponsorships, past guardians, and financial records are never hard-deleted.
- **BR-04:** Changing an orphan's guardian closes the previous guardian's `effective_to` date and records a new active guardian row in the **same transaction**. Closing the current guardian without assigning a replacement is forbidden unless the orphan's benefit is `terminated`. Only the active guardian may receive disbursements unless a documented exception is approved.

### Sponsorship Lifecycle & Coverage
- **BR-05:** Prevent overlapping active sponsorships for the same orphan on the same date period without an explicit documented override/permission. Sponsorship creation must execute inside `DB::transaction()` and lock the parent `orphans` row (`lockForUpdate()`) before running the overlap check to eliminate concurrency races.
- **BR-06:** When a sponsor stops, record `end_date` and `end_reason`. A returning/new sponsor always creates a **new** sponsorship record; past gaps remain visible.
- **BR-07:** When covering past unpaid months under a new sponsorship, verify none of those `(orphan_id, billing_month)` pairs were already collected on a non-reversed receipt. Mark them explicitly as retroactive coverage without silently rewriting the new sponsorship's start date.
- **BR-08:** Terminating a family/orphan benefit records `benefit_end_date` and `benefit_end_reason`, flags any remaining un-disbursed orphan balance for settlement review, and retains all history.

### Age Brackets, Rates & Policies
- **BR-09:** Age brackets and sponsorship amounts are configurable and effective-dated (`effective_from` / `effective_to`). Updating a rate never recalculates past months retroactively.
- **BR-10:** Generate advance alerts (default: 3 months prior, configurable) before an orphan crosses into a higher age bracket, showing current rate, new rate, and effective date. Alert generation runs daily via Laravel Scheduler (plus safe manual trigger), must be **idempotent** (never duplicate open alerts even after missed days), and handled alerts transition to `acknowledged`/`resolved` while preserving history.
- **BR-11:** Default end-of-sponsorship policy (configurable): boys end at age 18; girls may continue past 18 until marriage, employment, or approved independence. Exceptions require documented administrative approval.

### Financial Separation & Non-Destructive Corrections
- **BR-12:** Strictly separate three metrics per orphan and per period: **Due**, **Collected**, and **Disbursed**. Never collapse them into a single balance figure.
- **BR-13:** An amount is only recorded in `treasury_transactions` when **actually collected** or **actually disbursed**. Unpaid/due amounts never enter the treasury balance.
- **BR-14:** Collected orphan-share funds that have not been disbursed remain **restricted liabilities** owed to the orphan. They are strictly excluded from association surplus and general expense availability.
- **BR-15:** One receipt can cover **multiple orphans and/or multiple months**, provided `receipt_items` explicitly record the exact orphan, `(year, month)`, total amount, orphan share, and association share per line.
- **BR-16:** Enforce uniqueness against double-collection of the same `(orphan_id, billing_year, billing_month)` across all active (non-reversed) receipt items.
- **BR-17:** A disbursement cannot exceed the orphan's available **collected-not-yet-disbursed** balance.
- **BR-18:** Approved financial records (`receipts`, `disbursements`, `association_expenses`, `treasury_transactions`) are **immutable**. Mistakes are corrected exclusively via linked reversal/cancellation entries requiring reason, user, and timestamp.

### Association Expenses & Aggregate Salaries
- **BR-19:** The system does **not** manage individual employee records or individual payroll. Salaries are recorded strictly as **aggregate payments** under the salaries expense category per financial month (`billing_year`, `billing_month`).
- **BR-20:** Separate `financial_period` (`billing_year`, `billing_month`) from `actual_payment_date` on every expense payment.
- **BR-21:** Multiple partial expense payments may be recorded under the same category and financial month; actual spend equals their sum (excluding reversed entries).
- **BR-22:** When actual spending exceeds a category's monthly allocation, display the exact overrun clearly and require appropriate authorization/approval—never silently increase the allocation.
- **BR-23:** Monthly allocation changes are effective-dated and never alter historical month calculations.

### In-Kind Aid
- **BR-24:** In v1, in-kind aid tracks **disbursements only** (recipient family or orphan, aid type, quantity, date, staff member, notes). No warehouse stock tracking is required.

### Audit & Security
- **BR-25:** Every sensitive action (profile creation/update, guardian change, sponsorship change, rate/allocation change, receipt/disbursement posting or reversal, expense posting, aid disbursement, role/permission change, report export) must write an immutable `audit_logs` entry.
- **BR-26:** Enforce role-based access control (view, create, update, approve, reverse, print, export) on the server side for every route and resource.

### Accrual, Guardians, Exceptions & Treasury Adjustments
- **BR-27 (Accrual & Arrears Policy — pending final association confirmation):** Default rule: due accrues monthly from the sponsorship start month (full month default; proration configurable) and pauses/stops when the sponsorship is `paused` or `ended`. Unpaid months during an **active** sponsorship count as **arrears** (never cash). Un-sponsored gaps between two sponsorships are tracked separately as **uncovered gaps**, not sponsor arrears.
- **BR-28 (Guardian Change With Existing Balance):** When an orphan's guardian changes while a restricted balance remains, the new verified active guardian receives disbursements only after identity verification and the `guardians` transition are logged in `audit_logs` (optional independent approval step configurable via `system_settings`).
- **BR-29 (Payout Exception Policy):** Disbursing to anyone other than the current active guardian requires `management_auditor` or `system_admin` approval, a mandatory `exception_note`, optional supporting attachment, and prominent flagging in `audit_logs` and disbursement reports.
- **BR-30 (Surplus Transfer & Adjustments):** `surplus_transfer` and `adjustment` entries in `treasury_transactions` are strictly restricted to `fund_bucket = 'association_general'`, require `management_auditor` or `system_admin` approval plus a mandatory reason, and write immutable `audit_logs`. **`orphan_restricted` funds may NEVER be transferred into association surplus or general expenses.**

---

## 3. State Transitions

| Entity | From | Trigger / Action | To | Allowed Role | Conditions |
|---|---|---|---|---|---|
| `orphans.benefit_status` | `active` | Terminate benefit | `terminated` | `orphan_registrar` / `system_admin` | Reason & date required; review remaining balance |
| `orphans.benefit_status` | `terminated` | Re-activate benefit | `active` | `management_auditor` / `system_admin` | Documented reason required |
| `sponsorships.status` | `active` | Sponsor stops / pauses | `paused` / `ended` | `sponsorship_coordinator` | Date & reason required; history preserved |
| `sponsorships.status` | `paused` | Resume | `active` | `sponsorship_coordinator` | No overlapping active sponsorship |
| `receipts.status` | `posted` | Reverse / cancel | `reversed` | Authorized approver | Creates compensating reversal & treasury entry; reason required |
| `disbursements.status` | `posted` | Reverse / cancel | `reversed` | Authorized approver | Creates compensating reversal & treasury entry; reason required |
| `association_expenses.status` | `posted` | Reverse / cancel | `reversed` | Authorized approver | Creates compensating reversal & treasury entry; reason required |

---

## 4. Policies & Standards

- **Precision:** Store all currency amounts as `DECIMAL(12, 2)` (never floats).
- **Timezone & Dates:** Store timestamps in UTC; store financial months explicitly as `(billing_year, billing_month)` integers so reporting is timezone-safe.
- **Printing & Paper Receipts:** Both collection and disbursement receipts must have print-ready layouts including signature/thumbprint space for guardians and unique receipt numbers.
- **Search:** Support fast lookup by orphan name, `orphan_code`, `national_id`, `legacy_serial`, `family_book_number`, deceased father name, mother/guardian name, phone number, family name, and area/address.

---

## 5. Financial Workflows & Reconciliation

Worked examples illustrating exact end-to-end money flow and invariants:

### Workflow A — Collecting 3 Months From a Sponsor
1. Rate: `165.00`/month (`145.00` orphan net + `20.00` association share).
2. Cashier posts 1 `receipt` covering 3 months = `495.00` (`435.00` orphan share, `60.00` association share) with 3 `receipt_items` rows.
3. DB transaction atomically writes two `treasury_transactions` inflows:
   - `fund_bucket = 'orphan_restricted'`, `direction = 'in'`, `amount = 435.00`
   - `fund_bucket = 'association_general'`, `direction = 'in'`, `amount = 60.00`
4. Orphan restricted balance increases by `435.00`. **Disbursed remains `0.00`.**

### Workflow B — Disbursing Collected Entitlement to Guardian
1. Orphan has `435.00` collected-not-yet-disbursed balance.
2. Officer verifies active guardian (`is_current = true`) and posts `disbursement` for `290.00` (2 months linked in `disbursement_items`; FIFO auto-allocates when lump-sum).
3. DB transaction atomically writes one `treasury_transactions` outflow:
   - `fund_bucket = 'orphan_restricted'`, `direction = 'out'`, `amount = 290.00`
4. Printable receipt issued for signature/thumbprint; optional scan uploaded to private `attachments`.
5. Orphan restricted balance is now `145.00`. Past `receipts` remain untouched.

### Workflow C — Aggregate Association Expenses & Surplus
1. Monthly allocation for `aggregate_salaries` = `10,000.00`; total `association_general` inflow = `20,000.00`.
2. Partial payment 1 = `3,000.00`; partial payment 2 = `7,000.00` (both tagged to the same `(billing_year, billing_month)`).
3. Report shows `actual = 10,000.00`, `remaining_allocation = 0.00`, drill-down shows both vouchers (no individual employee names/salaries).
4. With `7,000.00` rent paid, total actual expenses = `17,000.00`.
5. Association surplus = `20,000.00 - 17,000.00 = 3,000.00`. The orphan's un-disbursed `145.00` is **strictly excluded**.

### Workflow D — Reversing a Posted Receipt & Re-Collecting
1. Posted receipt `#R-100` (`495.00` = `435.00` orphan + `60.00` association) had an incorrect month entered.
2. Authorized approver runs `POST /receipts/{id}/reverse` with a mandatory `reversal_reason`.
3. DB transaction atomically:
   - Marks `#R-100` `status = 'reversed'` (never deletes it) and creates linked reversal reference.
   - Flips its `receipt_items.is_active = false` (making generated `active_collection_key = NULL` so the month can be validly re-collected).
   - Writes two compensating `out` entries in `treasury_transactions` (`435.00` from `orphan_restricted`, `60.00` from `association_general`).
   - Writes an immutable `audit_logs` record.
4. Cashier posts a new corrected receipt `#R-101` for the right month.

### Workflow E — Monthly Budget Overrun
1. Category `aggregate_salaries` has monthly allocation = `10,000.00`. Actual posted spend so far = `9,000.00`.
2. Officer records a payment of `2,500.00` (bringing actual total to `11,500.00`, overrun = **`-1,500.00`**).
3. System flags `is_overrun = true`, does **not** raise the `10,000.00` allocation automatically, requires `overrun_approved_by`, creates a `budget_overrun` alert, and displays the exact `-1,500.00` deficit in reports.

### Workflow F — Single Receipt Covering Multiple Orphans
1. Sponsor pays `285.00` in one receipt covering 1 month for two orphans:
   - Orphan A (`0–6` bracket, `120.00`): `105.00` orphan share + `15.00` association share.
   - Orphan B (`12–18` bracket, `165.00`): `145.00` orphan share + `20.00` association share.
2. One `receipt` header stores `total_amount = 285.00`, `orphan_share_total = 250.00`, `association_share_total = 35.00`, with 2 `receipt_items` rows.
3. Treasury receives `250.00` (`orphan_restricted`) + `35.00` (`association_general`). Orphan A and Orphan B balances stay completely independent.
