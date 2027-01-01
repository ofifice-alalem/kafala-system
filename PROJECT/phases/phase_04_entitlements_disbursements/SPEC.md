# SPEC.md — Phase 04: Orphan Entitlements & Disbursements

- **Phase:** `phase_04_entitlements_disbursements`
- **Status:** `DONE` *(Closed `2027-01-01` after independent verification of `S1`–`S4` and `AC1`–`AC6`; owner-approved simplification `2027-01-01` removed disbursement attachments; `0 Critical / 0 Major / 2 Minor` notes recorded)*
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Expose each orphan's separated financial metrics (**Allocated Entitlement**, **Disbursed**, and **Available Restricted Balance**), record atomic FIFO payouts to verified current guardians from `orphan_restricted`, support non-destructive reversals, and provide on-demand printable disbursement receipts.
- **In Scope:**
  - Reuse pre-migrated tables `17` (`disbursements`), `18` (`disbursement_items`), and `20` (`treasury_transactions`), plus one forward uniqueness guard on `disbursements.reversed_disbursement_id`.
  - One central **`DisbursementService`** owning entitlement calculation (across all active Phase 03 `receipt_items`, both `base` and `top_up`, BCMath), atomic FIFO disbursement, and full non-destructive reversal.
  - Reuse Phase 03 `CoverageTimelineBuilder`, `AnnualPaymentTimeline`, `AuditLogger`, `BusinessTimezone`, and `MIRAGE` components (no duplicate timeline/eligibility services or raw HEX colors).
  - Non-current guardian exceptions require `disbursements.approve_exception` and mandatory `exception_note` (`BR-04`).
  - On-demand printable disbursement receipt (`@media print`) with numeric amounts only (`.font-numeral`, no amount-to-words conversion) and a blank signature/thumbprint box, generated without attached images or documents. The orphan's stamp/thumbprint image remains exclusively in the orphan's existing profile/file and is never displayed on or attached to disbursement receipts.
  - Dynamic permissions: `disbursements.view`, `disbursements.create`, `disbursements.reverse`, `disbursements.print`, `disbursements.approve_exception`. Zero `DELETE` routes.
- **Out of Scope:** Disbursement attachment upload/download/storage/management (no attachment permissions, routes, controllers, UI, or tests in Phase 04), displaying or attaching the orphan's stamp/thumbprint image on disbursement receipts, association expenses and surplus calculation (Phase 05), amount-to-words conversion, modifying Phase 03 collection/allocation posting logic, or modifying `FRAMEWORK/` / `DESIGN_SYSTEM/`.

## 2. Authoritative Business-Rule References

All domain invariants remain defined in `PROJECT/BUSINESS_RULES.md` and `PROJECT/DATABASE.md` (not duplicated here):
- `BR-04` (verified current guardian & exception requirement)
- `BR-12`, `BR-14`, `BR-17`, `BR-31`, `BR-32` (allocated vs. disbursed vs. restricted balance; unallocated sponsor funds and uncovered months never disbursable; post-termination preservation)
- `BR-18` (non-destructive reversals; active `disbursement_items` block Phase 03 allocation reversal with `409`)
- `AMENDMENT-2027-02` (`base` + `top_up` active `receipt_items` lines)

## 3. Dependencies & Change Boundaries

- **Prerequisites:** `phase_03_collections_receipts` (`DONE`, including `AMENDMENT-2027-02`).
- **Allowed to modify:** `app/`, `database/` (forward migration only), `routes/web.php`, `resources/js/`, `tests/Feature/`.
- **Do Not Modify:** Historical migrations, Phase 03 receipt/allocation posting logic, `association_expenses`, `FRAMEWORK/`, `DESIGN_SYSTEM/`.

## 4. Execution Slices *(check off sequentially as each passes verification)*

- [x] **S1 — Models, Unique Guard & Entitlements Contract** *(DONE — VERIFIED: commit `f8becf6`, independent `REVIEW = PASS`, `0 Critical / 0 Major / 0 Minor`, live MariaDB `up → down → up` `[8] Ran`, `Phase04S1Test` `4/4 passed` / `55 assertions`, full suite `125/125 passed` / `1651 assertions`)*
  - Models & factories for `Disbursement`, `DisbursementItem`, `Attachment` (reusing tables `17`, `18`, `23`).
  - Forward migration adding `UNIQUE (reversed_disbursement_id)` on `disbursements`.
  - `DisbursementService::entitlements()` (BCMath over active `base` + `top_up` `receipt_items` minus active `disbursement_items`); wire into `OrphanController::show()` (replacing hardcoded `'0.00'`).
  - Register `DisbursementPolicy` and `AttachmentPolicy` and add the 7 permission keys to `StoreRoleRequest`.
- [x] **S2 — Atomic Disbursement & Reversal** *(depends on S1; DONE — VERIFIED: commit `e0167ea`, independent `REVIEW = PASS WITH MINOR NOTES`, `0 Critical / 0 Major / 1 Minor [m-1: add base/top_up partial FIFO scenario in S4 integration test]`, `Phase04S2Test` `3/3 passed` / `51 assertions`, full suite `128/128 passed` / `1702 assertions`, `0` Phase 04 `DELETE` routes)*
  - `DisbursementService::disburse()` and `reverse()` inside `DB::transaction()` with row locking (`orphans` → `guardians` → active `receipt_items`), `amount <= available_restricted_balance` (`422`), current-guardian check (`disbursements.approve_exception` + `exception_note` for non-current), FIFO `disbursement_items` allocation, `orphan_restricted` treasury `out`/`in` entries, and `audit_logs`.
  - `DisbursementController` and routes: `GET /orphans/{orphan}/entitlements`, `GET /disbursements`, `POST /disbursements`, `GET /disbursements/{disbursement}`, `POST /disbursements/{disbursement}/reverse`.
- [x] **S3 — On-Demand Printable Receipt** *(depends on S2; DONE — VERIFIED: commit `ef4a4d7`, independent `REVIEW = PASS`, `0 Critical / 0 Major / 0 Minor`, `Phase04S3Test` `3/3 passed` / `91 assertions`, `Print.test.tsx` `2/2 passed`, full PHPUnit `131/131 passed` / `1793 assertions`, Vitest `16/16` files / `41/41` tests, `typecheck`/`build`/`NO_RAW_HEX=OK`)*
  - `GET /disbursements/{disbursement}/print` (`DisbursementController::print`, guarded by `disbursements.print`) and `Disbursements/Print.tsx` (generated on demand with numeric amounts only, association/orphan/guardian/period/officer details, and a blank signature/thumbprint box; no attached documents or images, and no orphan profile stamp/thumbprint image).
  - Focused feature and Vitest tests covering printable receipt authorization, payload, and rendering (zero attachment routes, controllers, or tests).
- [x] **S4 — Minimal UI & Integration Verification** *(depends on S3; DONE — VERIFIED: commit `f532e4f`, independent `REVIEW = PASS WITH MINOR NOTES`, `0 Critical / 0 Major / 2 Minor [m-1: tighten paymentMethods query guard in OrphanController::show() to require canViewDisbursements && canCreateDisbursement; m-2: sync disburseForm guardian_id after in-page guardian replacement in Orphans/Show.tsx]`, `Phase04DisbursementsTest` `2/2 passed` / `121 assertions`, full PHPUnit `133/133 passed` / `1914 assertions`, Vitest `17/17` files / `43/43` tests, `typecheck`/`build`/`NO_RAW_HEX=OK`)*
  - `Disbursements/{Index,Show}.tsx` and permission-gated entitlements/disbursement panel in `Orphans/Show.tsx` reusing `MIRAGE` primitives (`ConnectedKpiBar`, `DataTable`, `Dialog`, `Pagination`, `EmptyState`, `Alert`), without disbursement attachment upload/download UI.
  - `Phase04DisbursementsTest`, Vitest coverage, and full regression checks across Phases 00–03.

## 5. Acceptance Criteria

- [x] **AC1:** Explicitly allocating 3 months at `145.00` orphan share (including `base`/`top_up`) shows Allocated=`435.00`, Disbursed=`0.00`, Restricted=`435.00`. After disbursing `290.00` (FIFO), Restricted=`145.00`, and reversing the parent Phase 03 allocation returns `409`. Unallocated sponsor funds and uncovered months are never disbursable. *(Verified in `Phase04S2Test` `e0167ea` + partial FIFO across `base`/`top_up` in `Phase04DisbursementsTest` `f532e4f`)*
- [x] **AC2:** Requesting payout exceeding available restricted balance (e.g., `200.00` when `145.00` available) returns `422` and leaves treasury untouched; concurrent payouts cannot over-disburse. *(Verified in `Phase04S2Test` `e0167ea`)*
- [x] **AC3:** Payout to a non-current guardian is rejected (`403`/`422`) without `disbursements.approve_exception` and mandatory `exception_note`. *(Verified in `Phase04S2Test` `e0167ea`)*
- [x] **AC4:** Disbursement posts `out` strictly in `fund_bucket = 'orphan_restricted'` (`is_internal_transfer = false`), isolated from `association_general`. *(Verified in `Phase04S2Test` `e0167ea` + `Phase04DisbursementsTest` `f532e4f`)*
- [x] **AC5:** Reversing a disbursement preserves the original, prevents double reversal, restores available restricted balance via compensating `in` (`disbursement_reversal`) in `orphan_restricted`, and logs `audit_logs`. *(Verified in `Phase04S2Test` `e0167ea` + `Phase04DisbursementsTest` `f532e4f`)*
- [x] **AC6:** On-demand printable disbursement receipt (`GET /disbursements/{disbursement}/print`, guarded by `disbursements.print`) renders numeric amounts only with association/orphan/guardian/period/officer details and a blank signature/thumbprint box, without attaching or displaying uploaded documents or the orphan's profile stamp/thumbprint image. *(Verified in `ef4a4d7`: `REVIEW = PASS`, `Phase04S3Test` `3/3` / `91 assertions`, `Print.test.tsx` `2/2`)*

## 6. Completion Conditions

Phase may be marked `DONE` only when `S1`–`S4` and `AC1`–`AC6` pass independent verification with zero open `Critical`/`Major` findings.

## 7. Verification Log

- **Checks run:** `S1` (`f8becf6`, `REVIEW = PASS`, live MariaDB `up → down → up` `[8] Ran`) • `S2` (`e0167ea`, `REVIEW = PASS WITH MINOR NOTES`, `m-1` closed in `S4`) • `S3` (`ef4a4d7`, `REVIEW = PASS`, `0/0/0`) • `S4` (`f532e4f`, `REVIEW = PASS WITH MINOR NOTES`, `0/0/2`) • `php artisan test`: `133/133 passed` (`1914 assertions`) • `npm run typecheck`: passed • `npm test` (`vitest`): `17/17` files (`43/43` tests) • `npm run build`: passed • `NO_RAW_HEX=OK` • `0` Phase 04 `DELETE` routes • `0` attachment routes.
- **Verdict:** `DONE — VERIFIED (PASS WITH MINOR NOTES: 0 Critical / 0 Major / 2 Minor)`
- **Notes / Open items:** Non-blocking minor notes from `S4` review: `m-1` (`OrphanController::show()` queries `paymentMethods` on `canCreateDisbursement` even when `canViewDisbursements` is false) and `m-2` (`Orphans/Show.tsx` `disburseForm.data.guardian_id` keeps its initial mount value after an in-page guardian replacement until changed manually; backend `BR-04` validation remains fully enforced).
