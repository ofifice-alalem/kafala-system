# SPEC.md — Phase 04: Orphan Entitlements, Disbursements & Attachments

- **Phase:** `phase_04_entitlements_disbursements`
- **Status:** `DRAFT`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Expose the strictly separated financial metrics per orphan (**Allocated Entitlement**, **Disbursed**, and **Available Restricted Balance** — with uncovered months shown operationally, never as debts or automatic entitlements), record payouts exclusively to verified current guardians, provide printable signature/thumbprint receipts, support private scanned attachments, and enforce non-destructive reversals.
- **In Scope:**
  - Models & factories (reusing pre-migrated tables `17`, `18`, `23`): `disbursements`, `disbursement_items`, `attachments`.
  - Orphan entitlements view/props (`GET /orphans/{orphan}/entitlements`) derived strictly from explicitly **allocated** active `receipt_items` (linked to `sponsorship_allocations` from Phase 03) minus active `disbursement_items` (`BR-12`, `BR-14`, `BR-17`).
  - Compatibility guarantee: active `disbursement_items` linked to a `receipt_items.id` **block** reversing the parent Phase 03 `sponsorship_allocations` row (`BR-18`).
  - Unallocated sponsor funds (`sponsor_unallocated`) and uncovered months are **never** disbursable.
  - Previously allocated-and-undistributed entitlements remain preserved and disbursable even after sponsorship termination (`BR-14`, `BR-32`).
  - Atomic disbursement posting guarded by `amount <= available_restricted_balance` (`BR-17`) and verified current guardian (`BR-04`, exception note + approval if non-current).
  - Compensating `out` entry in `treasury_transactions` (`fund_bucket = 'orphan_restricted'`).
  - Private file upload/download for scanned signed receipts & IDs (`attachments`).
  - Printable disbursement receipt with signature/thumbprint area.
  - Non-destructive reversal route (`POST /disbursements/{disbursement}/reverse`) (`BR-18`).
- **Out of Scope:** Association expenses and surplus calculation (Phase 05).

## 2. Requirements

- **R1:** Every orphan profile displays **Allocated Entitlement** (from explicit Phase 03 allocations), **Disbursed**, **Restricted Available Balance**, and operational **Uncovered Months** separately—never creating entitlements for unallocated deposits or unpaid months (`BR-12`, `BR-31`).
- **R2:** Disbursements exceeding the orphan's available restricted balance fail with `422` (`BR-17`).
- **R3:** Payouts target the active current guardian (`is_current = true`); exceptions require explicit approval and `exception_note` (`BR-04`).
- **R4:** Posting creates an `out` entry strictly under `fund_bucket = 'orphan_restricted'` (`BR-14`).
- **R5:** Scanned paper receipts upload to private storage and download strictly via permission-checked routes.
- **R6:** Reversals preserve originals, require reasons, restore available orphan balance via compensating `in` treasury entry, and log `audit_logs`.

## 3. Dependencies & Prerequisites

- **Prior phases required:** `phase_03_collections_receipts` (`DONE`).
- **Docs required:** `BUSINESS_RULES.md` (`BR-04`, `BR-12`, `BR-14`, `BR-17`, `BR-18`), `DATABASE.md` (tables 17–18, 20, 23), `ARCHITECTURE.md`.

## 4. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `app/`, `database/`, `routes/web.php`, `tests/Feature/` — migrations/models/services/policies/controllers for `disbursements`, `disbursement_items`, `attachments`.
  - `resources/js/` — orphan entitlements panel, disbursement form, printable signature/thumbprint receipt, attachment uploader.
- **Do Not Modify:** `receipts` posting logic, `association_expenses`, shared `FRAMEWORK/` or `DESIGN_SYSTEM/`.

## 5. Data, Security, and Contract Impact

- **Data / Schema:** `disbursements`, `disbursement_items`, `attachments`.
- **Security:** Validate file MIME type, size, and filename; store outside public web root; prevent concurrent over-disbursement using row locking inside `DB::transaction()`.
- **Routes:** `/disbursements`, `/disbursements/{disbursement}/reverse`, `/disbursements/{disbursement}/print`, `/attachments`, `/attachments/{attachment}/download`.
- **UI Reuse:** `ConnectedKpiBar`, `OpenKpiStrip`, `DataTable`, `Dialog`, `ConfirmationDialog`, `DatePicker`, `FormField`, `Alert`, `ToastContainer`.

## 6. Execution Slices *(check off sequentially as each passes verification)*

- [ ] **S1 — Schema:** Verify pre-migrated `disbursements`, `disbursement_items` (FK to Phase 03 `receipt_items.id`), and `attachments` tables; build models/factories.
- [ ] **S2 — Authoritative Entitlements Service:** Compute **Allocated Entitlement** (from explicit active Phase 03 `receipt_items`), **Disbursed Amount**, **Available Restricted Balance**, and operational **Uncovered Months** (zero debt) from one shared server-side source.
- [ ] **S3 — Atomic Disbursement & Guardrails:** Post payouts with `lockForUpdate()`, balance check, active guardian check (or approved exception), FIFO `disbursement_items` allocation, `orphan_restricted` outflow, and `audit_logs`.
- [ ] **S4 — Reversal Flow:** Implement `POST /disbursements/{disbursement}/reverse` restoring available restricted balance atomically.
- [ ] **S5 — Private Attachments & Printable Receipt:** Add permission-checked private upload/download and signature/thumbprint print view.
- [ ] **S6 — Integration Verification:** Run math, over-disbursement, concurrency, guardian, attachment auth, reversal, and prior-phase regression tests.

## 7. Acceptance Criteria

- [ ] **AC1 (R1):** Explicitly allocating 3 months at `145.00` orphan share shows Allocated=`435.00`, Disbursed=`0.00`, Restricted=`435.00`. After disbursing `290.00`, Restricted=`145.00`. Disbursing prevents reversing the parent Phase 03 allocation (`409`). Unallocated sponsor funds and unpaid months never appear as disbursable.
- [ ] **AC2 (R2):** Requesting payout of `200.00` when Restricted=`145.00` returns `422` and leaves treasury untouched.
- [ ] **AC3 (R3):** Requesting payout to a past/inactive guardian without approval returns `422`/`403`.
- [ ] **AC4 (R4):** Treasury ledger separates `orphan_restricted` outflow from `association_general`.
- [ ] **AC5 (R5):** Direct unauthenticated access to scanned attachment returns `401`/`403`; authorized download succeeds.
- [ ] **AC6 (R6):** Reversing a disbursement restores the orphan's available restricted balance accurately without deleting the original record.

## 8. Required Tests & Verification

- **Feature tests:** Allocated/Disbursed/Restricted entitlement math (zero unallocated or unpaid disbursements), over-disbursement guard, concurrent payout guard, inactive guardian guard, Phase 03 allocation reversal block once disbursed, private attachment auth + MIME validation, reversal & balance restoration.

## 9. Review Checklist

- [ ] Row locking prevents race-condition double payouts.
- [ ] Printable receipt includes association name, receipt number, orphan name/code, guardian & relation, period, amount (digits + optional words), date, officer, and signature/thumbprint box.
- [ ] Audit log entries created for disbursement, reversal, and attachment upload/download.

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 11. Verification Log

- **Checks run:** `<pending>`
- **Verdict:** `<pending>`
- **Notes / Open items:** `<pending>`
