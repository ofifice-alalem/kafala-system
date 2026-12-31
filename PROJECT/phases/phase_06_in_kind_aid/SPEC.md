# SPEC.md — Phase 06: In-Kind Aid Disbursements

- **Phase:** `phase_06_in_kind_aid`
- **Status:** `DRAFT`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Record non-cash in-kind aid disbursements (blankets, food baskets, clothing, etc.) handed to families or specific orphans with full historical lookup—**without warehouse inventory management in v1**.
- **In Scope:**
  - Migrations & models: `in_kind_aid_types`, `in_kind_aid_disbursements`.
  - API & React UI to manage aid types, record aid disbursements, and view aid history inside family/orphan profiles and filterable list.
- **Out of Scope:** Donation intake inventory, warehouse stock quantities, or stock valuation (`BR-24`).

## 2. Requirements

- **R1:** Staff can configure aid types with name and unit (`in_kind_aid_types`).
- **R2:** Staff can record aid handed to a family (and optionally a specific orphan) with type, quantity, date, and notes.
- **R3:** Family and orphan profiles display historical aid received across years.
- **R4:** Every disbursement logs an `audit_logs` entry.

## 3. Dependencies & Prerequisites

- **Prior phases required:** `phase_01_families_orphans` (`DONE`).
- **Docs required:** `BUSINESS_RULES.md` (`BR-24`, `BR-25`), `DATABASE.md` (tables 9, 21), `ARCHITECTURE.md`.

## 4. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `app/`, `database/`, `routes/web.php`, `tests/Feature/` — migrations/models/requests/policies/controllers for `in_kind_aid_types`, `in_kind_aid_disbursements`.
  - `resources/js/` — aid types config, aid disbursement UI, family/orphan aid history tab.
- **Do Not Modify:** Financial tables (`receipts`, `disbursements`, `treasury_transactions`, `association_expenses`), shared `FRAMEWORK/` or `DESIGN_SYSTEM/`.

## 5. Data, Security, and Contract Impact

- **Data / Schema:** `in_kind_aid_types`, `in_kind_aid_disbursements`.
- **Security:** `aid.manage`, `aid.view`, `aid.create` permissions enforced server-side.
- **Routes:** `/in-kind-aid-types`, `/in-kind-aid`.
- **UI Reuse:** `DataTable`, `Pagination`, `Drawer`, `Dialog`, `DatePicker`, `Select`, `FormField`, `ToastContainer`.

## 6. Acceptance Criteria

- [ ] **AC1 (R1):** Unique aid type names enforced; inactive types hidden from new entries while kept in history.
- [ ] **AC2 (R2):** Recording positive quantity linked to family (and optional orphan belonging to that family) succeeds.
- [ ] **AC3 (R3):** Orphan/family profile shows historical aid across multiple years filterable by year and type.
- [ ] **AC4 (R4):** Zero stock/warehouse tables introduced; audit log written on creation.

## 7. Required Tests & Verification

- **Feature tests:** Positive quantity validation, orphan-belongs-to-family check, history filter by year/type, unauthorized `403` checks.

## 8. Review Checklist

- [ ] Scope strictly excludes warehouse inventory.
- [ ] Audit log verified on aid disbursement.
- [ ] Actual diff stays within allowed boundaries.

## 9. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 10. Verification Log

- **Checks run:** `<pending>`
- **Verdict:** `<pending>`
- **Notes / Open items:** `<pending>`
