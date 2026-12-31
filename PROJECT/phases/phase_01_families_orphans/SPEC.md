# SPEC.md — Phase 01: Families, Orphans & Historical Guardians

- **Phase:** `phase_01_families_orphans`
- **Status:** `APPROVED`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Implement independent family, orphan, and historical guardian management with permanent unique codes, multi-field search, and non-destructive benefit termination.
- **In Scope:**
  - Migrations & models: `families`, `orphans`, `guardians` (plus temporary nullable FK link for `age_brackets` handled cleanly in order).
  - Immutable auto-generated `family_code` and `orphan_code` (`BR-02`).
  - Historical guardian assignment (auto-closes previous guardian `effective_to` and `is_current=false`) (`BR-04`).
  - Search by orphan name, `orphan_code`, `national_id`, `legacy_serial`, `family_book_number`, deceased father name, mother/guardian name, phone, family name, and area.
  - Full support for `orphan_type` (`father_deceased` / `both_parents_deceased`), `is_foreign`, `birth_order`, `family_book_number`, and `members_count`.
  - Non-destructive benefit termination with date & reason (`BR-03`, `BR-08`).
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

- **Data / Schema:** Uses pre-migrated `families`, `orphans`, and `guardians` tables (`DATABASE.md` 10–12, already migrated in `phase_00` including `FK` on `orphans.current_age_bracket_id`). Enforce `UNIQUE (orphan_code)`, `UNIQUE (family_code)`, and `UNIQUE (orphan_id, active_guardian_key)`.
- **Security:** Permission-gated access (`families.*`, `orphans.*`, `guardians.*`); protect sensitive social/family notes from unauthorized roles.
- **Routes:** `/families`, `/orphans`, `/orphans/{orphan}/terminate-benefit`, `/orphans/{orphan}/guardians`.
- **UI Reuse:** `DataTable`, `Pagination`, `Tabs`, `Drawer` (filter), `Dialog`, `FormField`, `DatePicker`, `Select`, `StatusBadge`, `Avatar`.

## 6. Acceptance Criteria

- [ ] **AC1 (R1):** Family with 4 children stores 4 independent orphan rows with unique `orphan_code` values that cannot be mutated.
- [ ] **AC2 (R2):** Optional family fields accept `null` and can be updated later cleanly.
- [ ] **AC3 (R3):** Search by deceased father name, `family_book_number`, `national_id`, `legacy_serial`, phone, area, or `orphan_code` returns accurate paginated results, and forms persist `orphan_type`, `is_foreign`, `birth_order`, and `members_count`.
- [ ] **AC4 (R4):** Changing guardian inside a transaction marks the old guardian `is_current=false` with `effective_to` set, and creates the new `is_current=true` guardian.
- [ ] **AC5 (R5):** No hard-delete route exists; terminating benefit retains full record and writes an `audit_logs` entry.

## 7. Required Tests & Verification

- **Feature tests:** Unique code enforcement, multi-child family creation, multi-field search accuracy, guardian chain swap atomicity, termination without delete, unauthorized `403` checks.

## 8. Review Checklist

- [ ] All requirements and acceptance criteria verified with evidence.
- [ ] Transactions wrap guardian replacement cleanly.
- [ ] Unbounded queries prevented (pagination enforced).
- [ ] Actual diff stays strictly within allowed boundaries.

## 9. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 10. Verification Log

- **Checks run:** `<pending>`
- **Verdict:** `<pending>`
- **Notes / Open items:** `<pending>`
