# SPEC.md — Phase 02: Sponsors, Age Brackets, Rates & Sponsorships

- **Phase:** `phase_02_sponsors_sponsorships`
- **Status:** `DONE` *(Final independent `REVIEW` verdict: `PASS WITH DOCUMENTED MINOR FINDINGS` on commit `14bb9d1`; `0 Critical / 0 Major / accepted Minor`)*
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Build independent sponsor profiles, configurable effective-dated age brackets & sponsorship rates (with orphan vs. aggregate association split), full sponsorship lifecycle tracking with overlap guards and paused-contract resolution, and concurrency-safe age-transition alerts.
- **In Scope:**
  - Models & factories for **pre-migrated** tables (already created in `phase_00` `S2` — **do NOT recreate any table**): `age_brackets`, `sponsorship_rates`, `sponsors`, `sponsorships`, `alerts`.
  - Targeted forward migrations **only where genuinely required** (preserving all historical migrations untouched):
    - `sponsorship_rates` (`S1`): enforce `B8` separation of duties with `created_by` (immutable, server-assigned), `last_modified_by` (tracks last actor editing a pending version; **do not** rely on `updated_at`), nullable `approved_by`, and nullable `approved_at`.
    - `alerts` (`S4`): enforce concurrency-safe deduplication with a non-null-safe stored generated `active_alert_key` (`VARCHAR(191)`) + `UNIQUE` index (safe against `NULL` bypass in both MariaDB `10.11` and SQLite `:memory:`).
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
    1. `sponsorship_rates` (`S1`, preserving `UPDATED_AT = null`):
       - Add `created_by` (`nullable` FK → `users.id` `RESTRICT` for legacy-row safety; always required and **server-assigned** from the authenticated user on new records, **`prohibited`** from client input, **immutable** after creation).
       - Add `last_modified_by` (`nullable` FK → `users.id` `RESTRICT`; set server-side to the authenticated actor on creation and on every edit to a **pending** version; **`prohibited`** from client input).
       - Make `approved_by` (`users.id` `RESTRICT`) **nullable** and add `approved_at` (`nullable` timestamp).
       - **Approval lifecycle (`B8`):** Creating or editing a pending rate version **never** closes the previous approved rate's `effective_to`. On `POST /sponsorship-rates/{rate}/approve`, inside `DB::transaction()`: lock parent `age_brackets` row (`lockForUpdate()`) first, then lock target `sponsorship_rates` row (`lockForUpdate()`); reject if already approved; reject with `403` if `actor_id === created_by` or `actor_id === last_modified_by`; only on successful approval close the previous approved active rate's `effective_to` (`new.effective_from - 1 day`) and set `approved_by` / `approved_at`. Once approved (`approved_by IS NOT NULL`), financial fields are immutable (changes require a new version). `SponsorshipService` rejects any rate where `approved_by IS NULL` (`422`).
    2. `alerts` (`S4`, reusing existing `000022` — **never recreating it**):
       - Do **not** alter `orphan_id`, `sponsorship_id`, `expense_category_id`, or `due_date` to `NOT NULL` globally, because future Phase 03/05 alert types (`overdue_payment`, `budget_overrun`) legitimately leave unrelated columns `NULL`.
       - Preflight duplicate check before creating the unique index: detect any pre-existing duplicate `status = 'open'` alerts sharing the same uniqueness tuple; **never** silently resolve or modify historical rows—if duplicates exist, report conflicting IDs/keys and abort migration safely with an actionable reconciliation message.
       - Add generated `active_alert_key` (`VARCHAR(191)`, `UNIQUE` index `alerts_active_unique_key`) encoding non-colliding sentinels (`0` for auto-increment IDs `>= 1`, `'NONE'` for missing `due_date`) **only when `status = 'open'`** (evaluates to `NULL` when `acknowledged`/`resolved`, allowing history & re-creation):
         - MariaDB `10.11` (`storedAs`): `CASE WHEN status = 'open' THEN CONCAT(alert_type, ':', COALESCE(orphan_id, 0), ':', COALESCE(sponsorship_id, 0), ':', COALESCE(expense_category_id, 0), ':', COALESCE(CAST(due_date AS CHAR), 'NONE')) ELSE NULL END`
         - SQLite `:memory:` (`virtualAs` — required because SQLite forbids `ALTER TABLE ADD COLUMN ... STORED` on non-empty tables): `CASE WHEN status = 'open' THEN alert_type || ':' || COALESCE(orphan_id, 0) || ':' || COALESCE(sponsorship_id, 0) || ':' || COALESCE(expense_category_id, 0) || ':' || COALESCE(due_date, 'NONE') ELSE NULL END`
       - The DB `UNIQUE` constraint is the final cross-process concurrency guard (`withoutOverlapping()` with `cache.default=file` protects a single server only). `AlertGenerationService` checks existing `(alert_type, orphan_id, sponsorship_id, due_date)` with `status IN ('open', 'acknowledged')` before insert, uses `age_brackets.alert_months_before` directly (preserving `0`, no `system_settings` fallback), uses `addYearsNoOverflow()`/`subMonthsNoOverflow()`, excludes sponsorships with `end_date < due_date`, and suppresses **only** `QueryException` matching `alerts_active_unique_key` (MariaDB `1062` / SQLite `19|2067` + `UNIQUE constraint failed: alerts.active_alert_key`) while rethrowing all unrelated integrity violations (FK, `NOT NULL`, `CHECK`).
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

- [x] **S1 — Age Brackets & Rates:** Forward migration for `sponsorship_rates` `B8` approval tracking, `AgeBracket` & `SponsorshipRate` (`UPDATED_AT = null`) models/factories/policies/CRUD, RBAC allowlist keys (`B3`, `B4`, `B10`), exact decimal `total_amount = orphan_share + association_share` validation (`B2`), effective-dated versioning (`B1`), configurable age/gender eligibility (`B7`), and single-level creator-≠-approver workflow (`B8`). *(Defers `sponsorship_rate_items` & `expense_categories` to Phase 05.)*
- [x] **S2 — Sponsors:** `Sponsor` model, factory, transaction-safe immutable `SponsorCodeGenerator` (`SPN-0001+`), policy, CRUD/search/pagination routes, and independent sponsor profile Inertia pages (`sponsor_type`, `national_id`, `secondary_phone`, filters).
- [x] **S3 — Sponsorship Lifecycle & Concurrency Guard:** `Sponsorship` model, factory, policy, `SponsorshipService` inside `DB::transaction()` with `lockForUpdate()` on `orphans`, `409` overlap guard on `active` sponsorships, mandatory-reason `sponsorships.override` stored in `notes` + `AuditLogger` (`B9`), automatic permanent ending of older `paused` sponsorships when a new sponsorship starts (`B5`), non-resumable ended contracts, atomic derivation of `orphans.sponsorship_status` (`active > paused > ended > unsponsored`) (`B6`), and `current_age_bracket_id` sync.
- [x] **S4 — Alerts Engine:** Forward migration adding `active_alert_key` `UNIQUE` constraint to **existing** `alerts` table (`000022` — **not recreating it**), `Alert` model/factory/policy, concurrency-safe idempotent `AlertGenerationService`, daily Scheduler command (`kafala:generate-alerts` in `routes/console.php`), authorized manual trigger (`alerts.manage`), and `open → acknowledged/resolved` lifecycle with `AuditLogger`.
- [x] **S5 — UI Timelines & Integration Verification:** Wire `AnnualPaymentTimeline`, `SponsorLineTimeline`, and `SponsorStemTimeline` (ready for live Phase 03 payments), run PHPUnit (incl. concurrency/idempotency/separation-of-duties/RBAC/regression tests), Vitest, `typecheck`, `build`, raw HEX audit, and update Verification Log.

## 7. Acceptance Criteria

- [x] **AC1 (R1):** One sponsor can sponsor two or more orphans simultaneously with separate contract rows.
- [x] **AC2 (R2, B1, B2, B8):** Rate update rejects mismatched `orphan_share + association_share != total_amount` (`422`) using exact decimal math; `created_by` and `last_modified_by` are server-assigned (`prohibited` from client input) and `created_by` is immutable; creating a pending rate never alters the prior approved rate's `effective_to`; approval locks `age_brackets` + target rate, rejects self-approval by creator or last modifier (`403`), closes prior `effective_to` only upon successful approval, and marks approved financial fields immutable; unapproved rates (`approved_by IS NULL`) are rejected during sponsorship creation (`422`).
- [x] **AC3 (R3, B5, B9):** Overlapping `active` sponsorship returns `409` without `sponsorships.override`; succeeds with mandatory reason stored in `notes` + `AuditLogger` when authorized; creation locks `orphans` (`lockForUpdate()`) inside `DB::transaction()`. Creating a new sponsorship while an older one is `paused` permanently ends the older paused contract so it can never be resumed.
- [x] **AC4 (R4, B6):** Ending sponsorship A and creating sponsorship B keeps both rows visible in orphan history and derives `orphans.sponsorship_status` via `active > paused > ended > unsponsored`.
- [x] **AC5 (R5, B7):** Alert generator uses configurable `age_brackets` rules (zero hardcoded gender/age limits) and DB-enforced concurrency-safe deduplication (`active_alert_key` `UNIQUE` with `COALESCE` sentinels preventing `NULL` bypass in both MariaDB `10.11` and SQLite `:memory:`); an `acknowledged` alert continues to suppress duplicate generation, while a `resolved` alert may be regenerated when its underlying condition still qualifies, and duplicate-key conflicts are handled idempotently.
- [x] **AC6 (B3, B4, B10):** All Phase 02 authorization checks are strictly permission-based; `rates.approve` and `sponsorships.override` are independent assignable permissions; only `system_admin` may manage roles/permissions; unknown keys are rejected; all role/permission changes are audited.

## 8. Required Tests & Verification

- **Feature tests:**
  - `S1` Rate invariants & `B8`/`F1`/`F3`: exact decimal split (`422`), client-supplied `created_by`/`last_modified_by` rejected (`422` via `prohibited`), `created_by` immutable, creator self-approval rejected (`403`), last-modifier self-approval rejected (`403`), second authorized user approves successfully, unapproved rate (`approved_by IS NULL`) rejected on sponsorship creation (`422`), prior `effective_to` unchanged on pending creation and closed only upon successful approval, rollback leaves historical rates untouched, concurrent approval/effective-period integrity via `age_brackets` `lockForUpdate()`.
  - `S3` Sponsorships: `B5` paused-contract auto-termination & resume block, `B6` derived `sponsorship_status` priority matrix, overlap guard `409` + mandatory-reason `B9` override.
  - `S4` Alerts (`F2`): duplicate `open` alert blocked by DB `UNIQUE`, re-creation allowed after `acknowledged`/`resolved`, `NULL`-component edge cases (`COALESCE` sentinels) do not bypass uniqueness, concurrent duplicate-insert conflict handled idempotently, MariaDB `10.11` & SQLite `:memory:` compatibility.
  - Security & regression: dynamic RBAC & `B10` role-admin protection, audit logs, and full Phase 00/01 regression.
- **Frontend & static:** `npm run typecheck`, `npm test -- --run`, `npm run build`, raw HEX scan in `resources/js/`.

## 9. Review Checklist

- [x] All requirements and acceptance criteria verified with evidence.
- [x] Audit log entries created for rate versions/approvals, sponsorships, pauses/resumes/ends, overrides, and role/permission changes.
- [x] Zero raw hardcoded colors or duplicated UI primitives.
- [x] No Phase 05 `expense_categories` / `sponsorship_rate_items` code introduced into Phase 02.

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

- **Closeout Confirmation:** All execution slices (`S1–S5`), acceptance criteria (`AC1–AC6`), and review checklist items (`§9`) are verified with **`0 Critical / 0 Major`** findings and documented accepted minor findings/limitations recorded below. Phase 02 status is updated to `DONE`.

## 11. Verification Log

- **Checks run:** Documentation-only specification approval following final independent `REVIEW` on commit `085d2d8` (no application code or migrations executed).
- **Verdict:** `APPROVED` (final specification review: **`PASS`**, `0 Critical / 0 Major / 0 Minor`, commit `085d2d8`).
- **S5 Verification & Independent Review (commit `cc01f8b`, baseline `a6a684c` — verdict: `PASS WITH DOCUMENTED MINOR FINDINGS`, accepted: `ACCEPT S5 WITH DOCUMENTED MINOR FINDINGS`):**
  - `php artisan test`: **80/80 passed**, **1055 assertions** (`9175ms` in independent review; `8824ms` in execute) — includes [Phase02IntegrationTest.php](file:///home/taqniya/Desktop/Data/kafala-system/KAFALA_APP/tests/Feature/Phase02IntegrationTest.php).
  - `npm run typecheck`: **0 errors**.
  - `npm test -- --run`: **12 test files / 33/33 passed** (`10.30s` in independent review; `10.92s` in execute) — includes `sponsorship-timeline.test.ts`, `Sponsors/Show.test.tsx`, `Orphans/Show.test.tsx`, `Sponsorships/Index.test.tsx`, `Alerts/Index.test.tsx`.
  - `npm run build`: **passed** (`6.87s`, `app-D505vC0N.js` `609.45 kB` — existing non-blocking cumulative bundle-size warning `> 500 kB`).
  - Raw HEX color audit under `KAFALA_APP/resources/js/`: **`NONE`**.
  - Browser E2E verification: not executed (no Playwright/browser E2E environment configured).
- **Final Independent Phase 02 Review & Closeout Record:**
  - **Operation:** Final independent Phase 02 `REVIEW` (strict read-only).
  - **Reviewed HEAD:** `14bb9d1` (`S1`: `664b56e`, `S2`: `5a9e8a8`, `S3`: `66f41bb`, `S4`: `80391e2`, `S5`: `cc01f8b`, `S5` doc closeout: `14bb9d1`).
  - **Verdict:** `PASS WITH DOCUMENTED MINOR FINDINGS`.
  - **Recommendation:** `READY FOR CLOSEOUT WITH ACCEPTED MINOR FINDINGS`.
  - **Findings summary:** `0 Critical`, `0 Major`, documented accepted `Minor` findings and verification limitations below.
  - **Final independent verification results (on `14bb9d1`):**
    - `php artisan test`: **80/80 passed**, **1055 assertions** (`8202ms`).
    - `npm run typecheck`: **0 errors**.
    - `npm test -- --run`: **12 test files / 33/33 passed** (`9.83s`).
    - `npm run build`: **passed** (`6.59s`, `app-D505vC0N.js` `609.45 kB` — exceeds `500 kB` warning threshold).
    - `php artisan migrate:status`: **31/31 Ran**.
    - `php artisan schedule:list`: `0 0 * * * php artisan kafala:generate-alerts`.
    - `php artisan route:list` (Phase 02): 19 permission-guarded routes; **0 `DELETE` routes**.
    - Raw HEX color audit under `KAFALA_APP/resources/js/`: **`NONE`**.
    - Phase 05 boundary check (`ExpenseCategory` / `sponsorship_rate_items`): **none introduced**.
    - **Not performed:** browser E2E testing and genuine multi-process parallel concurrency testing against MariaDB.
- **Unified Accepted Deferred Findings & Limitations (`S1–S5`):**
  - **Minor implementation findings (deferred, not resolved in Phase 02):**
    - **S1 (`664b56e`):** `SponsorshipRateService::normalizeDecimal()` (`app/Services/SponsorshipRateService.php:219-221`) uses `(float)` conversion during decimal normalization before `bcadd`/`bccomp` (accepted precision-related minor finding; the financial input-normalization path is not described as fully exact/defect-free).
    - **S2 (`5a9e8a8`):** `SponsorCodeGenerator::next()` (`app/Support/SponsorCodeGenerator.php:11-23`) has no automatic retry loop for concurrent code collisions; the DB `UNIQUE` constraint remains the final integrity safeguard.
    - **S4 (`80391e2`):** `findNextBracket()` is queried inside the alert-generation loop in `AlertGenerationService.php:94`.
  - **Verification limitations:**
    - **S3 (`66f41bb`) & S4 (`80391e2`):** No genuine multi-process parallel concurrency test was executed against MariaDB; sequential SQLite `:memory:` tests do not prove real MariaDB parallel concurrency behavior.
    - **S5 (`cc01f8b`):** Browser E2E verification was not performed because the required environment (Playwright/browser E2E) was unavailable.
  - **Tooling warnings (cumulative):**
    - **S1–S5:** Vite production bundle size `609.45 kB` exceeds the `500 kB` warning threshold (`app-D505vC0N.js`).
  - **Configuration note:** Default role-to-permission assignments in `RoleSeeder` (if any beyond keeping `system_admin = ['*']`) remain explicit admin configuration per `B3`/`B10`.

---

## 12. Post-Closeout Corrective Amendment (`AMENDMENT-2027-01` — **COMPLETED & VERIFIED**)

> **Status:** `DONE — VERIFIED` (commits `27e02ff` [`P2-CORR-1`], `eb7c2f6` [`P2-CORR-2`], `ff631b8` [`P2-CORR-3`]; prerequisite before `phase_03_collections_receipts` execution is now **MET**).  
> **Historical Integrity:** Sections `§1–§11` above preserve the original Phase 02 closeout record (`52720ff`, `14bb9d1`, `cc01f8b`) unchanged. Review-fix commit `8fc91ef` (`2027-01-01`) subsequently resolved the `S1` float-cast normalization finding in `SponsorshipRateService` / rate FormRequests and the `S4` bracket-lookup-in-loop finding in `AlertGenerationService` (`84/84` PHPUnit, `33/33` Vitest); `SponsorCodeGenerator` collision retry remains open as a minor item. All three corrective slices below (`P2-CORR-1`–`P2-CORR-3`) have been implemented, independently reviewed, and verified.

### Why This Amendment Is Required
Following the Phase 02 closeout, the project owner approved the formal business model amendment (`2027-01-01`, recorded in `BUSINESS_RULES.md` `BR-05`, `BR-06`, `BR-07`, `BR-27`). Two previously implemented Phase 02 behaviors and one missing column directly conflict with the approved model:

1. **Multiple Active Sponsorships (`sponsorships.override`) — PROHIBITED (`BR-05`):**
   - *Prior Phase 02 behavior:* `SponsorshipService::create()` allowed creating overlapping active sponsorships when the actor held `sponsorships.override` with mandatory reason in `notes`.
   - *New mandatory invariant:* An orphan may have **only ONE active sponsorship** at any moment. A new sponsorship must be **rejected** while another active sponsorship exists; the existing contract must first be ended explicitly. **No permission may bypass this invariant.**
   - *Decision on `sponsorships.override`:* No valid independent purpose exists once single-active-sponsor uniqueness is absolute. **Remove `sponsorships.override`** from `StoreRoleRequest::ALLOWED_PERMISSIONS`, `SponsorshipPolicy::override()`, `SponsorshipService`, `StoreSponsorshipRequest`, `RoleSeeder`, and UI. Preserve the existing DB column `sponsorships.overlap_override_by` untouched as a **deprecated legacy column** for historical integrity (never written on new records).

2. **Pause / Resume Sponsorship Lifecycle (`paused` / `resumed`) — REMOVED (`BR-06`):**
   - *Prior Phase 02 behavior:* `sponsorships.status` included `'paused'`, with `POST /sponsorships/{sponsorship}/pause`, `POST /sponsorships/{sponsorship}/resume`, `SponsorshipService::pause()`/`resume()`, `PauseSponsorshipRequest`, auto-termination of paused contracts on new sponsorship creation (`B5`), and `orphans.sponsorship_status` priority `active > paused > ended > unsponsored` (`B6`).
   - *New mandatory lifecycle:* Only two sponsorship states exist: **`active`** and **`ended`**. Missing payments never pause or end a sponsorship. Derived `orphans.sponsorship_status` priority is strictly **`active ('sponsored') > ended ('ended') > 'unsponsored'`**.
   - *Required removals in corrective code task:* Remove `pause` / `resume` routes, `PauseSponsorshipRequest`, `SponsorshipService::pause()`/`resume()`, `paused` filter/UI controls, any pause-related alerts, and tests asserting pause/resume behavior.

3. **Explicit First Covered Billing Month (`BR-07`) — ADDED:**
   - *Gap:* `sponsorships` currently records `start_date` (`DATE`) only, without distinguishing contract creation/signing date from the explicitly selected full first covered calendar billing month (no daily proration).
   - *Required addition:* Add `start_billing_year` (`SMALLINT UNSIGNED`) and `start_billing_month` (`TINYINT UNSIGNED`, `CHECK 1..12`) to `sponsorships` via forward migration (nullable for legacy rows awaiting backfill; **required** on all new sponsorships).

### Required Post-Closeout Corrective Work (COMPLETED & VERIFIED)

- [x] **P2-CORR-1 (Forward Migration — MariaDB `10.11.14` & SQLite `3.43.2` Safe — `R-CRIT-1`, `R-MAJ-3`, `R-MIN-1`):**
  - **Migration Transaction Control (`R-CRIT-1`):** Declare **`public $withinTransaction = false;`** on the migration class so Laravel's migrator does not wrap SQLite DDL inside a transaction (SQLite silently ignores `PRAGMA foreign_keys = OFF` inside an active transaction).
  - **Preflight Audit & Safe Remediation (Mandatory before any DDL):** Inspect and abort cleanly with explicit conflicting IDs if **any** of the following exist: (a) `sponsorships.status = 'paused'`, (b) `orphans.sponsorship_status = 'paused'`, or (c) any orphan having `>1` `sponsorships.status = 'active'` row. **Never** confuse with `orphans.benefit_status = 'paused'` (separate Phase 01 domain, preserved untouched). **Never** silently mutate, merge, or delete historical rows, and **never** auto-infer `start_billing_year`/`start_billing_month` from `start_date` (legacy live row `sponsorships.id = 1` has `start_date = 2026-12-31` vs. `benefit_start_date = 2027-01-01` and must remain `NULL` until explicitly completed via `R-MAJ-2`).
  - **Schema Updates:**
    - Add `active_sponsorship_key` (`CASE WHEN status = 'active' THEN 1 ELSE NULL END`, `virtualAs` on SQLite / `storedAs` on MariaDB) + `UNIQUE (orphan_id, active_sponsorship_key)` (`sponsorships_one_active_per_orphan`).
    - Narrow `sponsorships.status` to `ENUM('active', 'ended')` and `orphans.sponsorship_status` to `ENUM('sponsored', 'unsponsored', 'ended')` *(leaving `orphans.benefit_status` untouched)*.
    - Add `start_billing_year` (`SMALLINT UNSIGNED NULL`) and `start_billing_month` (`TINYINT UNSIGNED NULL`) to `sponsorships` with **pair-completeness DB constraint (`R-MAJ-3`)** enforced on both MariaDB (`CHECK`) and SQLite (`CHECK` in rebuilt table):
      `((start_billing_year IS NULL AND start_billing_month IS NULL) OR (start_billing_year IS NOT NULL AND start_billing_year >= 2000 AND start_billing_month BETWEEN 1 AND 12))`.
    - Preserve `sponsorships.overlap_override_by` untouched as a deprecated historical DB column.
  - **Safe SQLite `3.43.2` Upgrade Sequence (`R-CRIT-1`):**
    1. Assert `DB::transactionLevel() === 0` (no active transaction).
    2. Execute `DB::statement('PRAGMA foreign_keys = OFF')` **outside** the transaction.
    3. Inside `try { DB::transaction(function () { ... }); } finally { DB::statement('PRAGMA foreign_keys = ON'); }`:
       - Rebuild `sponsorships` (temp table with narrowed `CHECK (status IN ('active','ended'))`, `start_billing_year`/`start_billing_month` + pair-completeness `CHECK`, `active_sponsorship_key` `VIRTUAL` generated column, all FKs, defaults, and `overlap_override_by` preserved → copy all rows → drop old → rename → recreate `sponsorships_one_active_per_orphan`, `sponsorships_orphan_period_idx`, `sponsorships_sponsor_status_idx`, `legacy_serial` index).
       - Rebuild `orphans` (temp table with narrowed `CHECK (sponsorship_status IN ('sponsored','unsponsored','ended'))`, keeping `benefit_status` with `'paused'` intact and all FKs/defaults → copy all rows → drop old → rename → recreate all existing indexes & `UNIQUE (orphan_code)`).
    4. In `finally`, always restore `PRAGMA foreign_keys = ON` even on exception (never leave FKs disabled).
    5. After commit and restoring `PRAGMA foreign_keys = ON`, execute **`PRAGMA foreign_key_check`** across the DB and **throw `RuntimeException`** if any violation row is returned (since toggling `PRAGMA foreign_keys = ON` alone does not validate existing rows).
  - **Safe `down()` Rollback Strategy (`R-MIN-1`):**
    - Uses the identical `$withinTransaction = false` outside-transaction `PRAGMA foreign_keys = OFF/ON` + `PRAGMA foreign_key_check` pattern on SQLite and `ALTER TABLE` on MariaDB.
    - Drops `sponsorships_one_active_per_orphan`, `active_sponsorship_key`, pair-completeness `CHECK`, and `start_billing_year`/`start_billing_month`, and widens `sponsorships.status` back to `('active','paused','ended')` and `orphans.sponsorship_status` back to `('sponsored','unsponsored','paused','ended')` while preserving all existing rows.
    - **Data-loss guard on rollback:** If any row has non-null `start_billing_year`/`start_billing_month` that would be lost by dropping those columns, `down()` must **abort safely** (unless an explicit non-production/test reset context is used) rather than silently truncating recorded billing-start data.

- [x] **P2-CORR-2 (Backend Lifecycle, Timezone, Legacy Completion, `D1`/`D4` & RBAC — `R-MAJ-1`, `R-MAJ-2`, `R-MAJ-4`):**
  - **Business Timezone Configuration (`R-MAJ-1`, `M-4`):**
    - Keep `KAFALA_APP/config/app.php` `'timezone' => 'UTC'` unchanged (preserving UTC timestamp storage).
    - Add `'business_timezone' => env('APP_TIMEZONE', 'Africa/Tripoli')` in `config/app.php` and `APP_TIMEZONE=Africa/Tripoli` in `.env.example`.
    - Centralize timezone access and validation in a single helper (`App\Support\BusinessTimezone`) that reads `config('app.business_timezone')`, validates it via `new \DateTimeZone(...)`, and throws an explicit exception on empty/invalid configuration; all server-side current billing-month checks use this helper—never browser/device timezone. `AlertGenerationService::generate()` remains outside `P2-CORR-2` scope.
  - **Remove Pause/Resume & `sponsorships.override` (`M-3`, `m-2`):**
    - Remove `sponsorships.override` from `StoreRoleRequest::ALLOWED_PERMISSIONS`, `SponsorshipPolicy::override()`, `SponsorshipService`, `StoreSponsorshipRequest` (`override_overlap`), and `RoleSeeder`; remove `overlap_override_by` from `Sponsorship` `#[Fillable]` (read-only historical relation only).
    - Remove `pause`/`resume` routes, `PauseSponsorshipRequest`, `SponsorshipService::pause()`/`resume()`, `SponsorshipController::pause()`/`resume()`, and `'paused'` sponsorship filters (keeping `orphans.benefit_status = 'paused'` untouched).
    - **Single-active-sponsorship enforcement & transaction boundary (`M-3`):** Remove `rangesOverlap()` from `SponsorshipService::create()` completely. Inside `DB::transaction()`, lock `orphans` (`lockForUpdate()`), reject **any** existing `status = 'active'` sponsorship for that orphan (`lockForUpdate()->exists()`) with `409 Conflict` regardless of date overlap, and wrap the `DB::transaction()` call in `try/catch (QueryException)` **outside** the transaction so any rollback completes cleanly before mapping **only** confirmed `sponsorships_one_active_per_orphan` violations (`1062` MariaDB with `sponsorships_one_active_per_orphan` / `19|2067` SQLite with `UNIQUE constraint failed: sponsorships.orphan_id, sponsorships.active_sponsorship_key`) to `HTTP 409`, rethrowing all unrelated DB exceptions.
    - **Audit payload (`m-2`):** Include `start_billing_year` and `start_billing_month` in `sponsorship.created` `newValues` and remove `sponsorship.created_with_override`, `overlapping_sponsorship_ids`, and `overlap_override_by` from creation audit logs.
  - **`D1` & `D4` in `SponsorshipService::create()` (`R-MAJ-4`, `M-1`, `m-1`):**
    - Require `start_billing_year` (`integer`, `min:2000`) and `start_billing_month` (`integer`, `between:1,12`) on every new sponsorship.
    - **`D1`:** Validate `(start_billing_year, start_billing_month) >= (benefit_start_date.year, benefit_start_date.month)` (never restricted by `sponsorships.start_date`), **and** query the sole authoritative allocation table `receipt_items` (`WHERE orphan_id = ? AND is_active = 1 ORDER BY billing_year DESC, billing_month DESC LIMIT 1`) rejecting any `(start_billing_year, start_billing_month) <= (last_year, last_month)`. Never use receipt creation date or `sponsorships.start_date` as a substitute.
    - **`D3`:** Update `syncOrphanStatus()` to strict priority `active ('sponsored') > ended ('ended') > 'unsponsored'`, setting `'sponsored'` immediately on active creation even when first billing month is in the future.
    - **`D4` Contract Creation Snapshot (`M-1`, `m-1`):** Compute the reference date `$billingMonthStart = CarbonImmutable::create($year, $month, 1)->startOfDay()` and evaluate **both** (a) orphan age as of `$billingMonthStart` (replacing `$orphan->age`, explicitly rejecting `$billingMonthStart < birth_date` / negative age, while preserving the existing inclusive age-bracket check `min_age_years <= age <= max_age_years` unchanged in `P2-CORR-2`), and (b) the approved `sponsorship_rate_id` effective window (`effective_from <= $billingMonthStart <= effective_to`, replacing `sponsorships.start_date`). Documented as the **initial contract snapshot only**; Phase 03 `S3` must independently re-evaluate age on `YYYY-MM-01` and effective rate for **each** individual billing month allocated.
  - **Legacy `NULL` First Billing Month Completion (`R-MAJ-2`, `M-2`):**
    - Add authorized endpoint **`PATCH /sponsorships/{sponsorship}/first-billing-month`** gated by existing `sponsorships.update` permission (`SponsorshipPolicy::update()`).
    - Runs inside `DB::transaction()` locking `orphans` then `sponsorships` (`lockForUpdate()`): permitted **only** when both `start_billing_year IS NULL` and `start_billing_month IS NULL` on any legacy sponsorship (`active` or `ended`). Rejects already-populated records deterministically with **`HTTP 409 Conflict`** (immutable once set; concurrent attempts cannot overwrite each other), and never mutates `age_bracket_id`, `sponsorship_rate_id`, or `status`.
    - Validates against `D1` (`>= benefit_start_date` month) and queries `receipt_items` (`is_active = 1`) for **both** (a) other sponsorships of the same orphan (`sponsorship_id != $locked->id`): `(year, month)` must be strictly `>` their latest active allocated month, and (b) this sponsorship (`sponsorship_id = $locked->id`): `(year, month)` must be `<=` its earliest active allocated month (if any). If historical allocation data is inconsistent/incomplete and cannot satisfy these checks, reject cleanly with `422` requiring explicit administrative review (never auto-backfill).
    - Writes immutable `audit_logs` event **`sponsorship.first_billing_month_completed`** capturing sponsorship ID, old values (`null`/`null`), new values, actor, and timestamp.

- [x] **P2-CORR-3 (UI, Integration & Comprehensive Tests — `R-MIN-2`):**
  - Update `Sponsorships/Index.tsx`, `Orphans/Index.tsx`, `Orphans/Show.tsx`, `Sponsors/Show.tsx`, `Families/Show.tsx`, `sponsorship-timeline.ts`, and TS types: remove pause/resume & override UI; add `start_billing_year`/`start_billing_month` inputs displayed separately from `start_date`; display legacy `NULL` values safely as **`"غير محدد (سجل قديم — يتطلب استكمالاً)"`** with the completion action visible **only** to users with `sponsorships.update` and **only** on eligible `NULL` legacy rows; keep `orphans.benefit_status` UI distinct from `sponsorship_status`.
  - **Required Verification Tests:**
    - *Database (`P2-CORR-1`):* SQLite `3.43.2` rebuild with `$withinTransaction = false`, `PRAGMA foreign_keys` outside transaction, `PRAGMA foreign_key_check` empty, `finally` restoration on error, `down()` rollback safety; MariaDB `10.11.14` schema check; `UNIQUE (orphan_id, active_sponsorship_key)` rejects 2nd active and permits multiple ended; pair-completeness `CHECK` rejects half-null/invalid month/invalid year; preflight aborts on `sponsorships.status='paused'`, `orphans.sponsorship_status='paused'`, and multiple active.
    - *Application & Security (`P2-CORR-2`):* duplicate active `409` + unique-violation mapping (unrelated DB error rethrown); ending releases active slot; `pause`/`resume` routes absent (`404`/`405`); `sponsorships.override` rejected (`422`); `D1` (`benefit_start_date` + `receipt_items` last covered month), `D3` (immediate `'sponsored'` even for future first month), `D4` (`YYYY-MM-01` initial snapshot); timezone tests (`Africa/Tripoli` default, `APP_TIMEZONE` override, UTC-vs-Tripoli month-boundary flip, browser timezone ignored); legacy completion (`PATCH /sponsorships/{id}/first-billing-month` success, `403` unauthorized, reject already-populated, concurrent safety, `D1` check, `audit_logs` `sponsorship.first_billing_month_completed`, zero inference from `start_date`); **`R-MIN-2`:** `orphans.benefit_status = 'paused'` continues working cleanly unaffected by sponsorship lifecycle changes.
    - *Frontend (`P2-CORR-3`):* Vitest + `npm run typecheck` + `npm run build` proving UI removes pause/resume/override, renders legacy `NULL` badge/action safely, and distinguishes `benefit_status` vs. `sponsorship_status`.

### Acceptance Gate & Amendment Closeout Verification Record
- **Gate Status:** **MET** — `P2-CORR-1`, `P2-CORR-2`, and `P2-CORR-3` are implemented, independently reviewed, and verified. `phase_03_collections_receipts` is now unblocked for specification approval and `S1` analysis/execution.
- **Verified Commits & Independent Review Verdicts:**
  - `P2-CORR-1` (`27e02ff`): Independent `REVIEW` = `PASS WITH DOCUMENTED MINOR FINDINGS` (MariaDB `10.11.14` live migration applied; `P2Corr1MigrationTest`: `5/5 passed`, `34 assertions`).
  - `P2-CORR-2` (`eb7c2f6`, following doc `RECOVERY` `265c001`): Independent `REVIEW` = `PASS WITH MINOR NOTES` (`m-1` `max:9999` validation subsequently resolved in `P2-CORR-3`).
  - `P2-CORR-3` (`ff631b8`): Independent `REVIEW` = `PASS WITH MINOR NOTES` (`0 Critical / 0 Major / 1 Minor`).
- **Final Independent Verification Evidence (on `ff631b8`):**
  - `php artisan test`: **`94/94 passed`**, **`1154 assertions`** (`9896ms`).
  - `npm run typecheck`: **`0 errors`**.
  - `npm test -- --run`: **`12/12` test files / `33/33 passed`** (`9.21s`).
  - `npm run build`: **passed** (`6.50s`, `app-C3EeGLes.js` `612.68 kB` — existing non-blocking cumulative bundle-size warning `> 500 kB`).
  - Raw HEX color audit under `KAFALA_APP/resources/js/`: **`NO_RAW_HEX`**.
  - Frontend/backend obsolete-symbol audit (`pause`/`resume`/`sponsorships.override`/`override_overlap`): **`CLEAN`**.
- **Accepted Minor Finding & Limitations (`AMENDMENT-2027-01`):**
  - `P2-CORR-3` `m-1`: Direct unit-level simulation of an unrelated DB `QueryException` rethrow in `SponsorshipService::create()` is not separately mocked (code path verified by inspection in `isOneActivePerOrphanViolation()`).
  - Browser E2E testing and genuine multi-process parallel MariaDB concurrency tests remain unavailable in the current environment (consistent with Phase 02 closeout limitations).
