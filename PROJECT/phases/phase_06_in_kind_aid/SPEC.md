# SPEC.md — Phase 06: In-Kind Aid Disbursements

- **Phase:** `phase_06_in_kind_aid`
- **Status:** `DONE`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Record non-cash in-kind aid disbursements (food baskets, blankets, clothing, etc.) handed to active families or specific active orphans, with full historical lookup across years—**without warehouse inventory management or financial/treasury impact in v1**.
- **In Scope:**
  - Reuse existing base tables migrated in `phase_00`: `in_kind_aid_types` (`000009`), `in_kind_aid_disbursements` (`000021`).
  - One minimal forward migration on `in_kind_aid_disbursements`: `CHECK (quantity > 0)` (MariaDB `CHECK` / SQLite triggers) and lookup indexes `(family_id, disbursement_date)` and `(orphan_id, disbursement_date)`.
  - Manage reusable general aid types (`in_kind_aid_types`: create, edit, activate/deactivate).
  - Record and edit in-kind aid disbursements linked to an active family (`families.status = 'active'`) and optionally an active orphan belonging to that same family (`orphans.benefit_status != 'terminated'` and `orphan.family_id === family_id`).
  - Historical visibility inside family and orphan profiles plus a filterable, paginated disbursements list (preserving historical records for families/orphans whose benefit later ended).
  - Immutable `audit_logs` entries for aid type creation/updates and disbursement creation/updates (old & new values).
- **Out of Scope:** Donation intake inventory, warehouse stock quantities, stock valuation (`BR-24`), financial/treasury entries, or `DELETE` routes.

## 2. Owner-Approved Decisions (`2027-01-02` — FINAL)

1. **Editing disbursements:** Authorized staff (`aid.update`) may edit an in-kind aid disbursement record to fix entry mistakes; every edit writes old and new values to `audit_logs`. Hard deletion remains prohibited (`BR-03`).
2. **Ended/terminated beneficiaries:** Families with `status = 'benefit_ended'` and orphans with `benefit_status = 'terminated'` are hidden from new-disbursement selection lists and **rejected server-side (`422`)** on new disbursement creation. Historical aid already disbursed to them remains visible in lists, reports, and their profiles.

## 3. Requirements

- **R1 (Aid Types):** Authorized staff (`aid.manage`) can create, edit, activate, and deactivate `in_kind_aid_types` (`name` unique, `unit` required). Inactive types cannot be selected for new disbursements (enforced server-side) while remaining visible in historical records and filters.
- **R2 (Record Disbursement):** Authorized staff (`aid.create`) can record an aid disbursement with active `aid_type_id`, active `family_id` (`families.status = 'active'`), optional active `orphan_id` belonging to that family (`benefit_status != 'terminated'`, `family_id` match), `quantity > 0` (`DECIMAL(10,2)`), `disbursement_date`, and optional `notes`. Writes `audit_logs` (`in_kind_aid.recorded`).
- **R3 (Edit Disbursement):** Authorized staff (`aid.update`) can update an existing aid disbursement (validating `quantity > 0`, active aid type if changed, active family/orphan consistency if changed) and atomically writes `old_values` and `new_values` to `audit_logs` (`in_kind_aid.updated`).
- **R4 (Historical Lookup & Bounded Reads):** Paginated `/in-kind-aid` list filterable by year, aid type, and family/orphan; family and orphan profile pages include an in-kind aid history section showing all past aid (including for ended/terminated records). All queries strictly obey `FRAMEWORK/CORE/DATA_AND_SECURITY.md` bounded reads (`paginate` / `limit`).
- **R5 (Authorization & Zero Financial Impact):** Server-side permission-based RBAC (`aid.view`, `aid.manage`, `aid.create`, `aid.update`) + `aid_officer` role seeded in `RoleSeeder.php`; zero writes to `treasury_transactions` or any financial table.

## 4. Dependencies & Prerequisites

- **Prior phases required:** `phase_01_families_orphans` (`DONE`).
- **Existing base tables reused:** `in_kind_aid_types` (`000009`), `in_kind_aid_disbursements` (`000021`), `families`, `orphans`, `audit_logs`.
- **Docs required:** `BUSINESS_RULES.md` (`BR-03`, `BR-24`–`BR-26`, `BR-36`), `DATABASE.md` (tables 9, 21), `ARCHITECTURE.md`.

## 5. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `database/migrations/` — one minimal forward migration on `in_kind_aid_disbursements` (`CHECK quantity > 0` + indexes).
  - `database/seeders/RoleSeeder.php` — seed `aid_officer` role and `aid.*` permissions (update `DatabaseFoundationTest` role count accordingly).
  - `app/Models/`, `app/Policies/`, `app/Http/Requests/`, `app/Http/Controllers/`, `routes/web.php`, `tests/Feature/` — for `in_kind_aid_types`, `in_kind_aid_disbursements`, and bounded aid history on `FamilyController::show` / `OrphanController::show`.
  - `resources/js/` — MIRAGE UI pages (`InKindAid/Types.tsx`, `InKindAid/Index.tsx`), aid history section in `Families/Show.tsx` and `Orphans/Show.tsx`, and nav links in `AppShell.tsx`.
- **Do Not Modify:** Financial tables (`receipts`, `sponsorship_allocations`, `disbursements`, `treasury_transactions`, `association_expenses`), historical migrations, or shared `FRAMEWORK/` / `DESIGN_SYSTEM/`.

## 6. Data, Security, and Contract Impact

- **Data / Schema:** Reuse `in_kind_aid_types`, `in_kind_aid_disbursements`; minimal forward migration only. No new tables; no `DELETE` routes.
- **Permissions (`BR-26`, `BR-36`):** `aid.view`, `aid.manage`, `aid.create`, `aid.update`.
- **Routes:**
  - `GET /in-kind-aid-types` (paginated), `POST /in-kind-aid-types`, `PATCH /in-kind-aid-types/{inKindAidType}`
  - `GET /in-kind-aid` (paginated), `POST /in-kind-aid`, `PATCH /in-kind-aid/{inKindAidDisbursement}`
- **UI Reuse:** `AppShell`, `PageHeader`, `Card`, `DataTable`, `Pagination`, `Button`, `Dialog`, `FormField`, `Input`, `Select`, `StatusBadge`, `EmptyState`, `ToastContainer`.

## 7. Execution Slices *(check off sequentially as each passes verification)*

- [x] **S1 — Forward Migration, Models, Policies, Seeders, Controllers & Tests:** Minimal forward migration (`CHECK quantity > 0` + indexes), `InKindAidType` & `InKindAidDisbursement` models/policies/requests/controllers, `RoleSeeder` (`aid_officer` + `aid.*`), bounded aid history props on family/orphan profiles, routes, and Feature tests.
- [x] **S2 — MIRAGE React UI & Full Verification:** Build `InKindAid/Types.tsx`, `InKindAid/Index.tsx`, aid history sections in `Families/Show.tsx` & `Orphans/Show.tsx`, sidebar nav links (`AppShell.tsx`), and run PHPUnit, MariaDB `up → down → up`, `tsc`, Vitest, `npm run build`, and `NO_RAW_HEX`.

## 8. Acceptance Criteria

- [x] **AC1 (R1):** Unique aid type names enforced; inactive types hidden from new disbursement forms and rejected server-side while kept in historical records/filters.
- [x] **AC2 (R2):** Recording positive quantity linked to an active family (and optional active orphan belonging to that family) succeeds and logs `audit_logs`; ended families (`benefit_ended`), terminated orphans (`terminated`), mismatched orphan/family, and non-positive quantities are rejected (`422`).
- [x] **AC3 (R3):** Authorized editing updates the disbursement and logs `old_values` and `new_values` in `audit_logs`; zero `DELETE` routes exist.
- [x] **AC4 (R4):** Paginated `/in-kind-aid` list and family/orphan profile history display historical aid across years (including for families/orphans whose benefit ended later), filterable by year and type.
- [x] **AC5 (R5):** Unauthorized requests return `403`; zero warehouse tables and zero financial/treasury mutations exist.

## 9. Required Tests & Verification

- **Feature tests:** Aid type CRUD/deactivation, positive quantity & DB constraint check, active-only family/orphan enforcement (`422` for `benefit_ended`/`terminated`), orphan-belongs-to-family check, edit with `audit_logs` diff, historical visibility after benefit termination, year/type filtering, RBAC (`403`), zero `DELETE` routes, zero treasury writes.
- **Verification commands:** `php artisan test`, MariaDB `migrate → rollback → migrate`, `npx tsc --noEmit`, `vitest`, `npm run build`, `NO_RAW_HEX`.

## 10. Review Checklist

- [x] Scope strictly excludes warehouse inventory and financial/treasury mutations.
- [x] All queries obey `FRAMEWORK/CORE/DATA_AND_SECURITY.md` bounded reads (`paginate` / `limit`).
- [x] Audit logs verified on aid type changes, disbursement creation, and disbursement edits.
- [x] Ended families / terminated orphans blocked from new disbursements but preserved in history/reports.
- [x] No `DELETE` routes and no raw hex colors.

## 11. Completion Conditions

Phase may be marked `DONE` only when all acceptance criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 12. Verification Log

- **Checks run (`2027-01-02`):**
  - `php artisan test`: `152/152` passed (`2,159` assertions).
  - MariaDB `2027_01_06_000001_harden_in_kind_aid_disbursements_table`: `migrate` → `rollback` → `migrate` + `RoleSeeder` passed cleanly.
  - `npx tsc --noEmit`: `0` errors; `vitest`: `18/18` files (`46/46` tests, incl. `format.test.ts` `3/3`) passed; `npm run build`: passed; `NO_RAW_HEX=OK`.
- **Verdict:** `PASS` (`0 Critical / 0 Major / 0 Minor` open findings)
- **Notes / Open items:** None. Phase 06 closed.
