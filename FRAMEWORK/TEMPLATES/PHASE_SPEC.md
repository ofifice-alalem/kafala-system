# PHASE_SPEC.md — Phase Specification Template

Copy this template into `PROJECT/phases/<phase_name>/SPEC.md` before executing a phase. For small and medium phases, use a single `SPEC.md`. Only split into sub-tasks or sub-specs when size or complexity clearly justifies it. For large or high-risk phases, you may add a separate `REVIEW.md` alongside it.

---

## Metadata

- **Phase:** `<phase_id_and_name>`
- **Status:** `DRAFT` | `APPROVED` | `IN_PROGRESS` | `IN_REVIEW` | `DONE`
- **Owner / Reviewer:** `<name or role>`

## 1. Goal & Scope

- **Goal:** `<clear statement of what this phase delivers>`
- **In Scope:**
  - `<item 1>`
  - `<item 2>`
- **Out of Scope (Non-Goals):**
  - `<explicitly excluded item>`

## 2. Requirements

Number each requirement so acceptance criteria and tests can reference it directly.

- **R1:** `<requirement description>`
- **R2:** `<requirement description>`
- **R3:** `<requirement description>`

## 3. Dependencies & Prerequisites

- **Prior phases required:** `<none or phase names>`
- **Docs required:** `<e.g., BUSINESS_RULES.md, DATABASE.md, API_CONTRACT.md>`
- **External / Design dependencies:** `<e.g., DESIGN_SYSTEM components or third-party credentials>`

## 4. Expected Files & Change Boundaries

List the known modules, boundaries, or areas expected to change (aligned with `PROJECT/ARCHITECTURE.md`):

- **Allowed to modify:**
  - `<area or path 1>` — `<purpose>`
  - `<area or path 2>` — `<purpose>`
- **Do Not Modify:**
  - `<unrelated modules, completed phases, shared FRAMEWORK/ or DESIGN_SYSTEM/ assets>`

## 5. Data, Security, and Contract Impact

- **Data / Schema changes:** `<none or summary of changes and migration safety>`
- **Authorization & ownership rules:** `<who can perform which actions on which resources>`
- **Validation & edge cases:** `<key invalid inputs, duplicates, limits, concurrency>`
- **API / Contract changes:** `<none or summary updated in API_CONTRACT.md>`
- **UI / Design System reuse:** `<none or list of approved DESIGN_SYSTEM components/patterns>`

## 6. Acceptance Criteria

Each criterion must be objective and verifiable.

- [ ] **AC1 (R1):** `<observable expected behavior>`
- [ ] **AC2 (R2):** `<observable expected behavior>`
- [ ] **AC3 (R3):** `<observable expected behavior>`

## 7. Required Tests & Verification

- **Unit tests:** `<key logic/rules to cover>`
- **Integration tests:** `<data, permission, and boundary flows>`
- **End-to-end / manual checks:** `<critical user journeys if applicable>`
- **Commands / checks to run:** `<exact verification steps for this project>`

## 8. Review Checklist

- [ ] All requirements (`R*`) and acceptance criteria (`AC*`) are satisfied.
- [ ] No out-of-scope changes, unused code, or temporary files remain.
- [ ] Architecture and separation of concerns match `PROJECT/ARCHITECTURE.md` and `ENGINEERING.md`.
- [ ] Input validation, authorization, ownership checks, and secret safety meet `DATA_AND_SECURITY.md`.
- [ ] UI work reuses approved `DESIGN_SYSTEM/` tokens and components (if applicable).
- [ ] Relevant `PROJECT/` documentation is updated if rules, schema, or contracts changed.
- [ ] All required tests and checks were executed and passed (evidence attached).

## 9. Completion Conditions

This phase may be marked `DONE` **only** when:
1. Every acceptance criterion and checklist item above is verified.
2. Zero `Critical` or `Major` review findings remain open.
3. Verification output is recorded clearly, with any unverified item explicitly disclosed.

## 10. Verification Log *(fill after execution)*

- **Checks run:** `<commands and summary results>`
- **Verdict:** `PASS` | `PASS WITH MINOR NOTES` | `FAIL`
- **Notes / Open items:** `<none or details>`
