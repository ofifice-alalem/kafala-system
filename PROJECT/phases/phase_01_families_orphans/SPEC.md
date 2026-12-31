# SPEC.md — Phase 01: Families, Orphans & Historical Guardians

- **Phase:** `phase_01_families_orphans`
- **Status:** `DONE`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Implement independent family, orphan, and historical guardian management with permanent unique codes, multi-field search, and non-destructive benefit termination.
- **In Scope:**
  - Models & factories: `families`, `orphans`, `guardians` (reusing the pre-migrated Phase 00 schema, plus the approved **S7** forward migration `2026_12_31_000001_move_orphan_type_to_families_table.php` moving `orphan_type` ownership from `orphans` to `families`).
  - Immutable auto-generated `family_code` and `orphan_code` (`BR-02`).
  - Historical guardian assignment (auto-closes previous guardian `effective_to` and `is_current=false`; forbidding closing the current guardian without replacement unless `benefit_status = 'terminated'`) (`BR-04`).
  - Search by orphan name, `orphan_code`, `national_id`, `legacy_serial`, `family_book_number`, deceased father name, mother/guardian name, phone, family name, and area.
  - Full support for `orphan_type` (`father_deceased` / `both_parents_deceased`), `is_foreign`, `birth_order`, `family_book_number`, and `members_count`.
  - Non-destructive benefit termination with date & reason, flagging remaining un-disbursed orphan balance for settlement review (`0.00` until Phases 03/04) (`BR-03`, `BR-08`).
  - React screens for families list/details, orphans list/profile (with `Tabs`), and guardian history.
- **Out of Scope:** Sponsors, sponsorships, rates, receipts, disbursements, expenses, and in-kind aid.

## 2. Requirements

- **R1:** Creating a family with multiple children creates one `families` row and independent `orphans` rows, each with a unique immutable `orphan_code`.
- **R2:** Incomplete family details can be saved initially and updated later without losing history.
- **R3:** Searching by deceased father's name returns the family and all linked orphans with their current status.
- **R4:** Assigning a new guardian preserves all previous guardians in `guardians` history with accurate date ranges.
- **R5:** Terminating an orphan's benefit updates status/date/reason without deleting any record and logs an `audit_logs` entry.

## 3. Dependencies & Prerequisites

- **Prior phases required:** `phase_00_foundation` (`DONE`).
- **Docs required:** `BUSINESS_RULES.md` (`BR-01`–`BR-04`, `BR-08`), `DATABASE.md` (tables 10–12), `ARCHITECTURE.md`.

## 4. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `app/`, `database/`, `routes/web.php`, `tests/Feature/` — migrations/models/requests/policies/controllers for `families`, `orphans`, `guardians`.
  - `resources/js/` — families & orphans Inertia pages, search/filter drawers, orphan profile tabs.
- **Do Not Modify:** Auth/RBAC internals (unless adding module permission keys), shared `FRAMEWORK/` or `DESIGN_SYSTEM/`.

## 5. Data, Security, and Contract Impact

- **Data / Schema:** Uses pre-migrated `families`, `orphans`, and `guardians` tables (`DATABASE.md` 10–12, already migrated in `phase_00` including `FK` on `orphans.current_age_bracket_id`), updated by the approved **S7** forward migration `2026_12_31_000001_move_orphan_type_to_families_table.php` (historical migrations untouched). Final schema: `families.orphan_type` exists (indexed, single source of truth); `orphans.orphan_type` does not exist; children inherit the family-level value. Enforce `UNIQUE (orphan_code)`, `UNIQUE (family_code)`, and `UNIQUE (orphan_id, active_guardian_key)`.
- **Security:**
  - Phase 01 permission keys (added to `StoreRoleRequest::ALLOWED_PERMISSIONS` and `RoleSeeder` while preserving all existing generic Phase 00 keys): `families.view`, `families.create`, `families.update`, `orphans.view`, `orphans.create`, `orphans.update`, `orphans.terminate_benefit`, `guardians.view`, `guardians.create`, `guardians.update`.
  - **`families.notes` field-level protection:** Allowed for `system_admin` and `orphan_registrar` **only** (denied for `management_auditor` by default). Enforce server-side: exclude `notes` from Inertia props on reads, and explicitly reject crafted `notes` mutations in `StoreFamilyRequest` / `UpdateFamilyRequest` for unauthorized users.
- **Routes:** `/families`, `/orphans`, `/orphans/{orphan}/terminate-benefit`, `/orphans/{orphan}/guardians`.
- **UI Reuse:** `DataTable`, `Pagination`, `Tabs`, `Drawer` (filter), `Dialog`, `FormField`, `DatePicker`, `Select`, `StatusBadge`, `Avatar`.

## 6. Execution Slices *(check off sequentially as each passes verification)*

- [x] **S1 — Models, Code Generators & Immutability:** `Family`, `Orphan`, `Guardian` models, factories, transaction-safe `family_code` / `orphan_code` generators, and `BR-02` immutability guards with tests.
- [x] **S2 — Policies, RBAC Keys & Navigation:** `RoleSeeder` updates for the 10 Phase 01 keys (preserving generic keys), `FamilyPolicy`/`OrphanPolicy`/`GuardianPolicy` (incl. `families.notes` read/write policy), and `AppShell` links (`الأسر`, `الأيتام`).
- [x] **S3 — Families CRUD & Multi-Child Creation:** `FamilyController`, `StoreFamilyRequest`, `UpdateFamilyRequest` (enforcing `families.notes` protection), atomic multi-child creation, nullable optional fields (`AC2`), paginated search, and `AuditLogger`.
- [x] **S4 — Orphans CRUD, Rich Search & Benefit Termination:** `OrphanController`, `StoreOrphanRequest`, `UpdateOrphanRequest`, `TerminateOrphanBenefitRequest`, computed dynamic age, rich paginated search (`AC3`), and non-destructive `POST /orphans/{orphan}/terminate-benefit` (`BR-03`, `BR-08`).
- [x] **S5 — Historical Guardians Service & Routes:** `GuardianService` / `GuardianController`, `StoreGuardianRequest`, atomic guardian swap with `lockForUpdate()` on `orphans` row (`BR-04`), forbidding closing current guardian without replacement unless `terminated`, and `AuditLogger`.
- [x] **S6 — MIRAGE UI Pages & Integration Verification:** `Families/Index`, `Families/Show`, `Orphans/Index` (filter `Drawer`), `Orphans/Show` (`Tabs`, guardian swap, benefit termination), Vitest + PHPUnit + `typecheck` + `build` + Verification Log.
- [x] **S7 — Family-Level Orphan Type Domain Model:** Forward migration moving `orphan_type` from `orphans` to `families` (SQLite-safe index drop), single source of truth (`families.orphan_type`), `prohibited` validation on `children.*.orphan_type` and orphan create/update requests, `sometimes|required` on family update, `whereHas('family', ...)` filtering, updated UI (`Families/Create`, `Families/Show`, `Orphans/Show`), types, factories, tests, and docs. *(Preserves S1–S6 history.)*

## 7. Acceptance Criteria

- [x] **AC1 (R1):** Family with 4 children stores 4 independent orphan rows with unique `orphan_code` values that cannot be mutated.
- [x] **AC2 (R2):** Optional family fields accept `null` and can be updated later cleanly.
- [x] **AC3 (R3):** Search by deceased father name, `family_book_number`, `national_id`, `legacy_serial`, phone, area, or `orphan_code` returns accurate paginated results, and forms persist `families.orphan_type`, `is_foreign`, `birth_order`, and `members_count`.
- [x] **AC6 (S7):** `orphan_type` is stored exclusively on `families` (`orphans.orphan_type` removed), required on family creation, inherited automatically by all orphans, rejected (`422`) when sent on orphan or child payloads, and updated via `families` with audit logging.
- [x] **AC4 (R4):** Changing guardian inside a transaction marks the old guardian `is_current=false` with `effective_to` set, and creates the new `is_current=true` guardian.
- [x] **AC5 (R5):** No hard-delete route exists; terminating benefit retains full record and writes an `audit_logs` entry.

## 8. Required Tests & Verification

- **Feature tests:** Unique code enforcement, multi-child family creation, multi-field search accuracy, guardian chain swap atomicity (`BR-04`), termination without delete (`BR-08`), `families.notes` server-side read/write protection (incl. `management_auditor` denied), and unauthorized `403` checks.

## 9. Review Checklist

- [x] All requirements and acceptance criteria verified with evidence.
- [x] Transactions wrap guardian replacement cleanly.
- [x] Unbounded queries prevented (pagination enforced — including `GuardianController::index()` with default `per_page=15`, min `1`, max `100`, and `meta` pagination keeping all historical records accessible).
- [x] Actual diff stays strictly within allowed boundaries.

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

- **Closeout Assessment (`2026-12-31`, commit `7d2a24b`):**
  - All acceptance criteria (`AC1`–`AC6`) verified: **YES**.
  - All Review Checklist items verified: **YES** (including bounded pagination in `GuardianController::index()`).
  - Open `Critical` / `Major` findings: **0**.
  - Deferred non-blocking `Minor` findings (explicitly **not** resolved):
    1. No dedicated automated tests for extreme `per_page` boundaries (`per_page=500 -> 100`, `per_page=0/-1 -> 1`).
    2. No independent live-browser visual verification for `S6` (automated Vitest + static source inspection only).
    3. Vite bundle-size warning (`app-CDbT_WC4.js` `557.89 kB > 500 kB`).

## 11. Verification Log

- **Checks run (Recovery Review on commit `7d2a24b` — `2026-12-31`):**
  - `php artisan test` (SQLite `:memory:`): passed (**59/59 tests, 760 assertions**, `4173ms`) — includes `GuardianController::index()` bounded pagination (`meta` + `?per_page=1&page=2`) and `S7` family-level `orphan_type` coverage.
  - `npm run typecheck`: **0 errors**.
  - `npm test -- --run`: passed (**6 files, 14/14 tests**, `3.58s`, including `Families/Index.test.tsx` and `Orphans/Show.test.tsx`).
  - `npm run build`: succeeded (`3.97s`, `app-CDbT_WC4.js` `557.89 kB`, `app-DpXG4zub.css` `57.80 kB`; non-blocking chunk-size warning).
- **Schema & Migration checks (live MariaDB `10.11.14`, verified on `7d2a24b`):**
  - `php artisan migrate:status`: **29 migrations `Ran`** (`2026_01_01_000000..000025` batch `[1]`, `2026_12_31_000001_move_orphan_type_to_families_table` batch `[2]`).
  - `Schema::hasColumn`: `families.orphan_type=YES`, `orphans.orphan_type=NO`.
  - Raw hex audit in `resources/js/` (verified on `4fc6739`): `NONE`.
- **Independent Review References:**
  - `S7` final review: commit `4fc6739` — **`PASS`** (`families.orphan_type` confirmed single source of truth; `families_orphan_type_index` present; `orphans.orphan_type` removed).
  - Phase 01 Final Completion Recovery review: commit `7d2a24b` — **`RECOVERY REVIEW PASS`** (bounded pagination added to `GuardianController::index()` preserving `orphan_id`/`guardians` contract + `meta`; `S6` verified via source inspection and automated tests — **no live-browser verification performed**).
- **Verdict:** **`DONE`** (awaiting final independent closeout review confirmation)
- **Notes / Open items (deferred, non-blocking):**
  1. No dedicated automated tests for extreme `per_page` boundaries (`per_page=500 -> 100`, `per_page=0/-1 -> 1`).
  2. No independent live-browser visual verification for `S6`.
  3. Non-blocking Vite chunk-size warning (`557.89 kB > 500 kB`).
