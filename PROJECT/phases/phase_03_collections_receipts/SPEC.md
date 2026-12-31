# SPEC.md — Phase 03: Collections, Receipts & Treasury Inflows

- **Phase:** `phase_03_collections_receipts`
- **Status:** `DRAFT`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Record actual cash collections from sponsors via official multi-orphan/multi-month receipts, enforce double-collection prevention, post split inflows into `treasury_transactions`, support printable receipts, and enforce non-destructive reversals.
- **In Scope:**
  - Migrations & models: `receipts`, `receipt_items`, `treasury_transactions`.
  - Atomic receipt posting service: calculates exact `orphan_share` and `association_share` snapshot per item and writes two distinct `treasury_transactions` entries (`orphan_restricted` and `association_general`).
  - Double-collection guard across active `receipt_items` (`BR-16`).
  - Retroactive past-month coverage support with explicit `is_retroactive` flag (`BR-07`).
  - `GET /orphans/:id/uncollected-months`.
  - Non-destructive reversal route (`POST /receipts/{receipt}/reverse`) marking original reversed, deactivating `receipt_items`, writing compensating `out` treasury entries, and logging `audit_logs` (`BR-18`).
  - Print-ready receipt view in React and live sponsor annual timeline integration.
- **Out of Scope:** Orphan disbursements (Phase 04) and association expenses (Phase 05).

## 2. Requirements

- **R1:** One receipt can cover multiple orphans and/or multiple months with explicit per-line breakdown (`BR-15`).
- **R2:** Attempting to collect an already-collected active `(orphan_id, billing_year, billing_month)` fails with `409 Conflict` (`BR-16`).
- **R3:** Due/unpaid amounts never enter `treasury_transactions` (`BR-13`).
- **R4:** Posting a receipt atomically creates `orphan_restricted` inflow for orphan net share and `association_general` inflow for association share (`BR-14`).
- **R5:** Reversing a receipt preserves the original row, requires a reason, compensates treasury balances, and frees the covered months cleanly (`BR-18`).

## 3. Dependencies & Prerequisites

- **Prior phases required:** `phase_02_sponsors_sponsorships` (`DONE`).
- **Docs required:** `BUSINESS_RULES.md` (`BR-07`, `BR-12`–`BR-16`, `BR-18`), `DATABASE.md` (tables 15–16, 20), `ARCHITECTURE.md`.

## 4. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `app/`, `database/`, `routes/web.php`, `tests/Feature/` — migrations/models/services/policies/controllers for `receipts`, `receipt_items`, `treasury_transactions` (inflows + reversals).
  - `resources/js/` — collection receipt creation UI, receipts table/details, print view, sponsor timeline live props.
- **Do Not Modify:** `disbursements`, `association_expenses`, shared `FRAMEWORK/` or `DESIGN_SYSTEM/`.

## 5. Data, Security, and Contract Impact

- **Data / Schema:** `receipts`, `receipt_items`, `treasury_transactions`.
- **Security:** `receipts.create` vs. `receipts.reverse` separated; no `DELETE` route; server computes totals from rates/items and never trusts client totals.
- **Routes:** `/receipts`, `/receipts/{receipt}`, `/receipts/{receipt}/reverse`, `/receipts/{receipt}/print`.
- **UI Reuse:** `DataTable`, `Dialog`, `Drawer`, `ConfirmationDialog`, `DatePicker`, `Select`, `AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`, `ToastContainer` (`success`/`update`/`destructive`).

## 6. Execution Slices *(check off sequentially as each passes verification)*

- [ ] **S1 — Schema & DB Guard:** Create `receipts`, `receipt_items` (with generated `active_collection_key` UNIQUE guard), and `treasury_transactions`.
- [ ] **S2 — Uncollected Months & Receipt Calculation:** Implement authoritative server-side calculation for uncollected months, retroactive flags, and orphan/association split.
- [ ] **S3 — Atomic Posting Service:** Post multi-orphan/multi-month receipts and split `treasury_transactions` inflows inside one `DB::transaction()` + `audit_logs`.
- [ ] **S4 — Reversal Flow:** Implement `POST /receipts/{receipt}/reverse` with mandatory reason, compensating `out` treasury entries, and `is_active = false` release of months.
- [ ] **S5 — UI, Print View & Integration Verification:** Build receipts pages, printable receipt, live sponsor timeline binding, run duplicate/concurrency/regression tests.

## 7. Acceptance Criteria

- [ ] **AC1 (R1):** Multi-orphan, multi-month receipt stores accurate line items and sums matching header totals.
- [ ] **AC2 (R2):** Duplicate active `(orphan_id, billing_year, billing_month)` is rejected with `409`.
- [ ] **AC3 (R3):** Creating a sponsorship without posting a receipt leaves `treasury_transactions` unchanged.
- [ ] **AC4 (R4):** Receipt posting splits `orphan_restricted` vs. `association_general` accurately in `treasury_transactions` inside one transaction.
- [ ] **AC5 (R5):** Reversal requires reason, never deletes the original receipt, posts compensating `out` entries, and permits valid re-collection of those months.

## 8. Required Tests & Verification

- **Feature tests:** Multi-orphan receipt atomicity, duplicate month `409`, retroactive month flagging, treasury bucket split accuracy, reversal + compensating entries + re-collection, unauthorized reversal `403`.

## 9. Review Checklist

- [ ] Decimal precision preserved end-to-end (no float rounding bugs).
- [ ] All posting/reversal workflows run inside `DB::transaction()`.
- [ ] Audit log entries created for posting and reversal.
- [ ] Printable receipt includes sponsor, orphans, months, amounts, date, method, and receipt number.

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 11. Verification Log

- **Checks run:** `<pending>`
- **Verdict:** `<pending>`
- **Notes / Open items:** `<pending>`
