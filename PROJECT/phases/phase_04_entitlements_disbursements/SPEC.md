# SPEC.md — Phase 04: Orphan Entitlements, Disbursements & Attachments

- **Phase:** `phase_04_entitlements_disbursements`
- **Status:** `DRAFT`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Expose the three strictly separated financial metrics per orphan (**Due**, **Collected**, **Disbursed** + **Available Restricted Balance**), record payouts exclusively to verified current guardians, provide printable signature/thumbprint receipts, support private scanned attachments, and enforce non-destructive reversals.
- **In Scope:**
  - Migrations & models: `disbursements`, `disbursement_items`, `attachments`.
  - Orphan entitlements view/props (`GET /orphans/{orphan}/entitlements`) separating due, collected, disbursed, and restricted balance (`BR-12`, `BR-14`).
  - Atomic disbursement posting guarded by `amount <= available_restricted_balance` (`BR-17`) and verified current guardian (`BR-04`, exception note + approval if non-current).
  - Compensating `out` entry in `treasury_transactions` (`fund_bucket = 'orphan_restricted'`).
  - Private file upload/download for scanned signed receipts & IDs (`attachments`).
  - Printable disbursement receipt with signature/thumbprint area.
  - Non-destructive reversal route (`POST /disbursements/{disbursement}/reverse`) (`BR-18`).
- **Out of Scope:** Association expenses and surplus calculation (Phase 05).

## 2. Requirements

- **R1:** Every orphan profile displays **Due**, **Collected**, **Disbursed**, and **Collected-Not-Yet-Disbursed** separately (`BR-12`).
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

- [ ] **S1 — Schema:** Create `disbursements`, `disbursement_items`, and `attachments` migrations/models.
- [ ] **S2 — Authoritative Entitlements Service:** Compute Due, Collected, Disbursed, and Available Restricted Balance from one shared server-side source.
- [ ] **S3 — Atomic Disbursement & Guardrails:** Post payouts with `lockForUpdate()`, balance check, active guardian check (or approved exception), FIFO `disbursement_items` allocation, `orphan_restricted` outflow, and `audit_logs`.
- [ ] **S4 — Reversal Flow:** Implement `POST /disbursements/{disbursement}/reverse` restoring available restricted balance atomically.
- [ ] **S5 — Private Attachments & Printable Receipt:** Add permission-checked private upload/download and signature/thumbprint print view.
- [ ] **S6 — Integration Verification:** Run math, over-disbursement, concurrency, guardian, attachment auth, reversal, and prior-phase regression tests.

## 7. Acceptance Criteria

- [ ] **AC1 (R1):** Collecting 3 months at `145.00` orphan share shows Due=`435.00`, Collected=`435.00`, Disbursed=`0.00`, Restricted=`435.00`. After disbursing `290.00`, Restricted=`145.00`.
- [ ] **AC2 (R2):** Requesting payout of `200.00` when Restricted=`145.00` returns `422` and leaves treasury untouched.
- [ ] **AC3 (R3):** Requesting payout to a past/inactive guardian without approval returns `422`/`403`.
- [ ] **AC4 (R4):** Treasury ledger separates `orphan_restricted` outflow from `association_general`.
- [ ] **AC5 (R5):** Direct unauthenticated access to scanned attachment returns `401`/`403`; authorized download succeeds.
- [ ] **AC6 (R6):** Reversing a disbursement restores the orphan's available restricted balance accurately without deleting the original record.

## 8. Required Tests & Verification

- **Feature tests:** Entitlement 3-metric math, over-disbursement guard, concurrent payout guard, inactive guardian guard, private attachment auth + MIME validation, reversal & balance restoration.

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
