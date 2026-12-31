# SPEC.md — Phase 02: Sponsors, Age Brackets, Rates & Sponsorships

- **Phase:** `phase_02_sponsors_sponsorships`
- **Status:** `DRAFT`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Build independent sponsor profiles, configurable effective-dated age brackets & sponsorship rates (with orphan vs. association split), full sponsorship lifecycle tracking with overlap guards, and advance age-transition alerts.
- **In Scope:**
  - Migrations & models: `age_brackets`, `sponsorship_rates`, `sponsorship_rate_items`, `sponsors`, `sponsorships`, `alerts`.
  - Effective-dated rate history ensuring `total_amount = orphan_share + association_share` (`BR-09`).
  - Sponsorship creation with overlap detection (`409` unless explicitly overridden with permission) (`BR-05`).
  - Pause/end sponsorship preserving history and exposing gaps (`BR-06`).
  - Re-sponsoring always creates a new row.
  - Age-transition alert generator (default 3 months prior, configurable) (`BR-10`).
  - React screens using `AnnualPaymentTimeline`, `SponsorLineTimeline`, and `SponsorStemTimeline` (prepared for live payment data in Phase 03).
- **Out of Scope:** Actual cash collection receipts, disbursements, expenses, and treasury entries.

## 2. Requirements

- **R1:** Sponsor profiles are independent with unique immutable `sponsor_code`, optional `national_id` / `secondary_phone`, `sponsor_type` (`individual` / `organization` / `group`), and support multiple current/past sponsorships with `sponsorship_type` (`private` / `general`) and `duration_label`.
- **R2:** Changing a rate creates a new `sponsorship_rates` row with `effective_from` and closes the prior row—never alters past records.
- **R3:** Creating an overlapping active sponsorship for the same orphan fails with `409 Conflict` unless an authorized override is recorded.
- **R4:** Ending a sponsorship preserves both profiles and allows a new sponsor to link later without modifying the old contract.
- **R5:** Approaching age-bracket transitions (and boy max-age 18 policy) generate actionable `alerts` rows.

## 3. Dependencies & Prerequisites

- **Prior phases required:** `phase_01_families_orphans` (`DONE`).
- **Docs required:** `BUSINESS_RULES.md` (`BR-01`–`BR-06`, `BR-09`–`BR-11`), `DATABASE.md` (tables 4–5, 7, 13–14, 22), `ARCHITECTURE.md`.

## 4. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `app/`, `database/`, `routes/web.php`, `tests/Feature/` — migrations/models/services/policies/controllers for `age_brackets`, `sponsorship_rates`, `sponsors`, `sponsorships`, `alerts`, plus alert command/service.
  - `resources/js/` — sponsors, rates config, sponsorships lifecycle, alerts Inertia pages.
- **Do Not Modify:** `families`/`orphans`/`guardians` core logic (except updating cached `sponsorship_status` & `current_age_bracket_id`), shared `FRAMEWORK/` or `DESIGN_SYSTEM/`.

## 5. Data, Security, and Contract Impact

- **Data / Schema:** `age_brackets`, `sponsorship_rates`, `sponsors`, `sponsorships`, `alerts`.
- **Security:** `rates.manage`, `sponsors.*`, `sponsorships.*`, override permission checked server-side.
- **Routes:** `/sponsors`, `/age-brackets`, `/sponsorship-rates`, `/sponsorships`, `/sponsorships/{sponsorship}/pause`, `/sponsorships/{sponsorship}/end`, `/alerts`.
- **UI Reuse:** `DataTable`, `Tabs`, `DatePicker`, `Select`, `Dialog`, `Drawer`, `Alert`, `StatusBadge`, `SponsorLineTimeline` / `SponsorStemTimeline` / `AnnualPaymentTimeline`.

## 6. Execution Slices *(check off sequentially as each passes verification)*

- [ ] **S1 — Age Brackets & Rates:** Implement models/CRUD/policies for pre-migrated `age_brackets`, `sponsorship_rates`, and `sponsorship_rate_items`. Enforce `orphan_share + association_share = total_amount`.
- [ ] **S2 — Sponsors:** Create `sponsors` models/CRUD routes and independent sponsor profile Inertia page (including `sponsor_type`, `national_id`, `secondary_phone`, and filters).
- [ ] **S3 — Sponsorship Lifecycle & Concurrency Guard:** Implement `sponsorships` creation/pause/end (including `sponsorship_type` `private`/`general` and `duration_label`) inside `DB::transaction()` with `lockForUpdate()` on `orphans` row and documented overlap override.
- [ ] **S4 — Alerts Engine:** Create `alerts` table and idempotent daily Scheduler command (plus manual trigger) for age transitions and end-age rules.
- [ ] **S5 — UI Timelines & Integration Verification:** Wire sponsor timeline views (`AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`), run concurrency/regression tests, and confirm clean diff.

## 7. Acceptance Criteria

- [ ] **AC1 (R1):** One sponsor can sponsor two or more orphans simultaneously with separate contract rows.
- [ ] **AC2 (R2):** Rate update rejects mismatched `orphan_share + association_share != total_amount` (`422`) and preserves old rate versions.
- [ ] **AC3 (R3):** Overlapping sponsorship returns `409` without override and succeeds with documented `overlap_override_by` when authorized; creation locks the `orphans` row (`lockForUpdate()`) inside `DB::transaction()` to prevent concurrent overlap races.
- [ ] **AC4 (R4):** Ending sponsorship A and creating sponsorship B keeps both rows visible in orphan history.
- [ ] **AC5 (R5):** Alert generator flags an orphan within `alert_months_before` of crossing bracket boundary without duplicating open alerts.

## 8. Required Tests & Verification

- **Feature tests:** Rate split invariant, effective-dated non-retroactive rate change, overlap guard + override permission, stop & re-sponsor gap preservation, alert deduplication.

## 9. Review Checklist

- [ ] All requirements and acceptance criteria verified with evidence.
- [ ] Audit log entries created for rate changes, sponsorships, pauses/ends, and overrides.
- [ ] Zero raw hardcoded colors or duplicated UI primitives.

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 11. Verification Log

- **Checks run:** `<pending>`
- **Verdict:** `<pending>`
- **Notes / Open items:** `<pending>`
