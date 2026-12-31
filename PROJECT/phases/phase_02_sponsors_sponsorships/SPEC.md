# SPEC.md — Phase 02: Sponsors, Age Brackets, Rates & Sponsorships

- **Phase:** `phase_02_sponsors_sponsorships`
- **Status:** `DRAFT` *(Recovered with approved decisions `B1–B10`; awaiting `REVIEW` before `APPROVED`)*
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Build independent sponsor profiles, configurable effective-dated age brackets & sponsorship rates (with orphan vs. aggregate association split), full sponsorship lifecycle tracking with overlap guards and paused-contract resolution, and concurrency-safe age-transition alerts.
- **In Scope:**
  - Models & factories for **pre-migrated** tables (already created in `phase_00` `S2` — **do NOT recreate any table**): `age_brackets`, `sponsorship_rates`, `sponsors`, `sponsorships`, `alerts`.
  - Targeted forward migrations **only where genuinely required** (preserving all historical migrations untouched):
    - `sponsorship_rates` approval tracking to enforce `B8` separation of duties (`created_by`, nullable `approved_by`, `approved_at`).
    - `alerts` concurrency-safe deduplication constraint (generated `active_alert_key` + `UNIQUE`, mirroring `guardians.active_guardian_key` and `receipt_items.active_collection_key`).
  - Configurable age brackets & gender eligibility rules (`B1`, `B7`) with zero hardcoded ranges, amounts, or continuation limits.
  - Effective-dated rate versioning enforcing exact decimal `total_amount = orphan_share + association_share` (`bccomp`/`bcadd`, never floats) (`BR-09`, `B1`, `B2`) and single-level creator-≠-approver separation of duties (`B8`).
  - Dynamic permission-based RBAC configurable solely by `system_admin` (`B3`, `B4`, `B10`).
  - Sponsorship creation with `lockForUpdate()` on `orphans`, `409` overlap guard with mandatory-reason authorized override stored in `notes` + `AuditLogger` (`BR-05`, `B9`), automatic permanent ending of older `paused` sponsorships when a new sponsorship starts (`B5`), and atomic derivation of `orphans.sponsorship_status` (`active > paused > ended > unsponsored`) (`B6`).
  - Concurrency-safe, idempotent age-transition & end-age alert generator (daily Scheduler + authorized manual trigger) (`BR-10`).
  - React screens reusing MIRAGE `AnnualPaymentTimeline`, `SponsorLineTimeline`, and `SponsorStemTimeline` (prepared for live payment data in Phase 03).
- **Out of Scope:**
  - Detailed `sponsorship_rate_items` and `expense_categories` administration, models, CRUD, or seed data (**deferred to Phase 05** per `B2`; existing DB tables are preserved untouched).
  - Multi-level approval workflows (`B8`).
  - Dedicated `overlap_override_reason` DB column (`B9`).
  - Actual cash collection receipts, disbursements, expenses, and treasury entries (Phases 03–05).

## 2. Requirements

- **R1:** Sponsor profiles are independent with unique immutable `sponsor_code`, optional `national_id` / `secondary_phone`, `sponsor_type` (`individual` / `organization` / `group`), and support multiple current/past sponsorships with `sponsorship_type` (`private` / `general`) and `duration_label`.
- **R2:** Changing a rate creates a new `sponsorship_rates` row with `effective_from` and closes the prior row—never alters past records (`B1`). Enforces `total_amount = orphan_share + association_share` with exact decimal math (`B2`) and requires a different user with `rates.approve` to approve the version (`B8`).
- **R3:** Creating an overlapping `active` sponsorship for the same orphan fails with `409 Conflict` unless an authorized `sponsorships.override` is recorded with a mandatory reason in `notes` + `AuditLogger` (`B9`). A `paused` sponsorship never blocks a new sponsorship; creating a new sponsorship permanently ends the older `paused` contract (`B5`).
- **R4:** Ending a sponsorship preserves both profiles and allows a new sponsor to link later without modifying the old contract (`BR-06`). `orphans.sponsorship_status` is derived atomically using `active > paused > ended > unsponsored` (`B6`).
- **R5:** Approaching age-bracket transitions and configured end-age rules (`B7`) generate actionable, non-duplicate `alerts` rows under concurrent execution (`BR-10`).

## 3. Approved Business & Architectural Decisions (`B1–B10`)

- **B1 (Configurable Age Brackets & Rates):** Managed via admin UI; zero hardcoded age ranges or amounts; historical rate versions preserved without retroactive alteration; bracket changes must not silently corrupt existing sponsorships or rates.
- **B2 (Rate Items & Expense Categories):** Detailed `sponsorship_rate_items` and `expense_categories` administration deferred to **Phase 05**. Phase 02 manages aggregate `association_share` only and enforces `total_amount = orphan_share + association_share` using exact decimal arithmetic (`bcadd`/`bccomp`). Existing DB tables remain untouched.
- **B3 (Dynamic RBAC):** Permissions are configurable per role by `system_admin`. Authorization is strictly permission-based (never hardcoded to operational role names). Unknown permission keys are rejected server-side. All role/permission changes are audited.
- **B4 (Independent Sensitive Permissions):** `rates.approve` and `sponsorships.override` are independent permissions assignable by `system_admin` through role management—not bound to fixed role names.
- **B5 (Paused Sponsorship Lifecycle):** A `paused` sponsorship does not block creating a new sponsorship. Starting a new sponsorship while an older one is `paused` permanently ends the older paused contract (`status='ended'`, `end_date`, `end_reason`); it can never be resumed afterwards. If no newer sponsorship exists, a `paused` contract may be resumed. Complete history is preserved.
- **B6 (Derived Orphan Sponsorship Status):** Derived from sponsorship records respecting dates and historical states with strict priority: **`active > paused > ended > unsponsored`**.
- **B7 (Configurable Eligibility Rules):** Age and gender eligibility/continuation rules are configurable via `age_brackets` admin UI—no hardcoded limits or continuation rules; historical integrity preserved.
- **B8 (Rate Approval Separation of Duties):** The user who created or last modified a rate version cannot approve that same rate version. Another user with `rates.approve` must approve it. Single-level approval only (no multi-level workflow).
- **B9 (Overlap Override Reason):** Overlap override requires a mandatory reason stored in `sponsorships.notes` and recorded via `AuditLogger` (actor + context + reason). No dedicated DB column is added in Phase 02.
- **B10 (Role & Permission Administration):** Only `system_admin` may manage roles and grant/revoke permissions. Other roles receive only explicitly assigned permissions; self-escalation is prevented; all role/permission changes are audited.

## 4. Dependencies & Prerequisites

- **Prior phases required:** `phase_01_families_orphans` (`DONE`, commit `df29644`).
- **Docs required:** `BUSINESS_RULES.md` (`BR-01`–`BR-06`, `BR-09`–`BR-11`), `DATABASE.md` (tables 4–5, 13–14, 22), `ARCHITECTURE.md`.

## 5. Data, Security, and Contract Impact

- **Data / Schema (reusing existing pre-migrated tables — NO `CREATE TABLE`):**
  - Pre-migrated tables reused: `age_brackets` (`000004`), `sponsorship_rates` (`000005`, **`UPDATED_AT = null`**), `sponsors` (`000013`), `sponsorships` (`000014`), `alerts` (`000022`).
  - Tables preserved untouched (Phase 05): `expense_categories` (`000006`), `sponsorship_rate_items` (`000007`).
  - **Required targeted forward migrations (to be implemented only during `EXECUTE`, never editing historical migrations):**
    1. `sponsorship_rates` (`S1`): support `B8` separation of duties by tracking creator/modifier (`created_by`, nullable `approved_by`, `approved_at`) so pending versions cannot be self-approved.
    2. `alerts` (`S4`): add concurrency-safe deduplication constraint via generated `active_alert_key` (`CASE WHEN status = 'open' THEN ... ELSE NULL END`, MariaDB + SQLite compatible) + `UNIQUE` index so concurrent Scheduler/manual runs cannot create duplicate open alerts.
- **Security (Dynamic RBAC per `B3`, `B4`, `B10`):**
  - Add Phase 02 permission keys to `StoreRoleRequest::ALLOWED_PERMISSIONS` (preserving all Phase 00 & Phase 01 keys):
    - `age_brackets.view`, `age_brackets.manage`
    - `rates.view`, `rates.manage`, `rates.approve`
    - `sponsors.view`, `sponsors.create`, `sponsors.update`
    - `sponsorships.view`, `sponsorships.create`, `sponsorships.update`, `sponsorships.override`
    - `alerts.view`, `alerts.manage`
  - Only `system_admin` manages roles and assigns/revokes these permissions (`B10`). Do not hardcode operational role names in authorization checks (`B3`). Do not auto-grant `rates.manage`, `sponsors.*`, or `sponsorships.*` write permissions to `management_auditor`.
  - Unknown permission keys remain rejected via strict allowlist (`StoreRoleRequest` / `UpdateRoleRequest`).
- **Routes:** `/age-brackets`, `/sponsorship-rates`, `/sponsorship-rates/{rate}/approve`, `/sponsors`, `/sponsorships`, `/sponsorships/{sponsorship}/pause`, `/sponsorships/{sponsorship}/resume`, `/sponsorships/{sponsorship}/end`, `/alerts`, `/alerts/generate`.
- **UI Reuse:** `DataTable`, `Pagination`, `Tabs`, `DatePicker`, `Select`, `Dialog`, `Drawer`, `Alert`, `StatusBadge`, `SponsorLineTimeline` / `SponsorStemTimeline` / `AnnualPaymentTimeline`.

## 6. Execution Slices *(check off sequentially as each passes verification)*

- [ ] **S1 — Age Brackets & Rates:** Forward migration for `sponsorship_rates` `B8` approval tracking, `AgeBracket` & `SponsorshipRate` (`UPDATED_AT = null`) models/factories/policies/CRUD, RBAC allowlist keys (`B3`, `B4`, `B10`), exact decimal `total_amount = orphan_share + association_share` validation (`B2`), effective-dated versioning (`B1`), configurable age/gender eligibility (`B7`), and single-level creator-≠-approver workflow (`B8`). *(Defers `sponsorship_rate_items` & `expense_categories` to Phase 05.)*
- [ ] **S2 — Sponsors:** `Sponsor` model, factory, transaction-safe immutable `SponsorCodeGenerator` (`SPN-0001+`), policy, CRUD/search/pagination routes, and independent sponsor profile Inertia pages (`sponsor_type`, `national_id`, `secondary_phone`, filters).
- [ ] **S3 — Sponsorship Lifecycle & Concurrency Guard:** `Sponsorship` model, factory, policy, `SponsorshipService` inside `DB::transaction()` with `lockForUpdate()` on `orphans`, `409` overlap guard on `active` sponsorships, mandatory-reason `sponsorships.override` stored in `notes` + `AuditLogger` (`B9`), automatic permanent ending of older `paused` sponsorships when a new sponsorship starts (`B5`), non-resumable ended contracts, atomic derivation of `orphans.sponsorship_status` (`active > paused > ended > unsponsored`) (`B6`), and `current_age_bracket_id` sync.
- [ ] **S4 — Alerts Engine:** Forward migration adding `active_alert_key` `UNIQUE` constraint to **existing** `alerts` table (`000022` — **not recreating it**), `Alert` model/factory/policy, concurrency-safe idempotent `AlertGenerationService`, daily Scheduler command (`kafala:generate-alerts` in `routes/console.php`), authorized manual trigger (`alerts.manage`), and `open → acknowledged/resolved` lifecycle with `AuditLogger`.
- [ ] **S5 — UI Timelines & Integration Verification:** Wire `AnnualPaymentTimeline`, `SponsorLineTimeline`, and `SponsorStemTimeline` (ready for live Phase 03 payments), run PHPUnit (incl. concurrency/idempotency/separation-of-duties/RBAC/regression tests), Vitest, `typecheck`, `build`, raw HEX audit, and update Verification Log.

## 7. Acceptance Criteria

- [ ] **AC1 (R1):** One sponsor can sponsor two or more orphans simultaneously with separate contract rows.
- [ ] **AC2 (R2, B1, B2, B8):** Rate update rejects mismatched `orphan_share + association_share != total_amount` (`422`) using exact decimal math, preserves old rate versions, and prevents a rate's creator/last modifier from approving the same rate while allowing another user with `rates.approve` to approve it.
- [ ] **AC3 (R3, B5, B9):** Overlapping `active` sponsorship returns `409` without `sponsorships.override`; succeeds with mandatory reason stored in `notes` + `AuditLogger` when authorized; creation locks `orphans` (`lockForUpdate()`) inside `DB::transaction()`. Creating a new sponsorship while an older one is `paused` permanently ends the older paused contract so it can never be resumed.
- [ ] **AC4 (R4, B6):** Ending sponsorship A and creating sponsorship B keeps both rows visible in orphan history and derives `orphans.sponsorship_status` via `active > paused > ended > unsponsored`.
- [ ] **AC5 (R5, B7):** Alert generator uses configurable `age_brackets` rules (zero hardcoded gender/age limits) and DB-enforced concurrency-safe deduplication (`active_alert_key` `UNIQUE`) without duplicating open alerts.
- [ ] **AC6 (B3, B4, B10):** All Phase 02 authorization checks are strictly permission-based; `rates.approve` and `sponsorships.override` are independent assignable permissions; only `system_admin` may manage roles/permissions; unknown keys are rejected; all role/permission changes are audited.

## 8. Required Tests & Verification

- **Feature tests:** Exact decimal rate split invariant, effective-dated non-retroactive versioning, `B8` self-approval rejection & second-user approval, `B5` paused-contract auto-termination & resume block, `B6` derived `sponsorship_status` priority matrix, overlap guard `409` + mandatory-reason `B9` override, `S4` concurrent/repeated alert deduplication (`UNIQUE`), dynamic RBAC & `B10` role-admin protection, audit logs, and full Phase 00/01 regression.
- **Frontend & static:** `npm run typecheck`, `npm test -- --run`, `npm run build`, raw HEX scan in `resources/js/`.

## 9. Review Checklist

- [ ] All requirements and acceptance criteria verified with evidence.
- [ ] Audit log entries created for rate versions/approvals, sponsorships, pauses/resumes/ends, overrides, and role/permission changes.
- [ ] Zero raw hardcoded colors or duplicated UI primitives.
- [ ] No Phase 05 `expense_categories` / `sponsorship_rate_items` code introduced into Phase 02.

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 11. Verification Log

- **Checks run:** `<pending — planning recovery only; no code or migrations executed>`
- **Verdict:** `DRAFT` (ready for independent `REVIEW` of recovered Phase 02 `SPEC.md`)
- **Notes / Open items:**
  - Confirm exact target MariaDB/SQLite expression for `alerts.active_alert_key` during `S4` implementation review.
  - Default role-to-permission assignments in `RoleSeeder` (if any beyond keeping `system_admin = ['*']`) remain explicit admin configuration per `B3`/`B10`.
