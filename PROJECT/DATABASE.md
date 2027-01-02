# DATABASE.md — Complete Database Schema (25 Base Tables + 3 Phase 03 Tables)

## Design Philosophy

Relational transactional schema (MySQL / MariaDB InnoDB) for the Orphan Sponsorship System with:
- **Strict topological ordering (`1`–`25` base tables migrated upfront in `phase_00`, plus `26`–`28` introduced via Phase 03 forward migrations):** Historical migrations are **never** edited or recreated; all structural updates use targeted forward migrations only.
- **Complete history & zero silent deletes:** Profiles, guardians, sponsorships, rate versions, sponsor account movements, allocations, dispositions, and posted financial entries are never hard-deleted. Corrections use linked reversal entries guarded by database `UNIQUE` constraints.
- **Three-way financial separation:** Distinct tracking of **Sponsor Unallocated Balance** (`sponsor_unallocated`), **Allocated Orphan Entitlement** (`orphan_restricted`, disbursed vs. undistributed), and **Actual Treasury Cash** (`sponsor_unallocated + orphan_restricted + association_general`).
- **Normalized rate breakdown:** `sponsorship_rate_items` links each rate version directly to `expense_categories` instead of opaque JSON blobs (Phase 05).
- **Exact precision:** All money columns use `DECIMAL(12, 2)`; financial periods use explicit `(billing_year, billing_month)` integers; PHP calculations use BCMath/exact strings only.
- **No individual HR/payroll:** Salaries are tracked strictly as aggregate monthly payments under `expense_categories` / `association_expenses`.

---

## Table Index: 28 Tables (25 Base + 3 Phase 03 Forward Tables)

```text
 1. roles
 2. users
 3. payment_methods
 4. age_brackets
 5. sponsorship_rates               (amended in Phase 02 forward migration 2026_12_31_000002)
 6. expense_categories
 7. sponsorship_rate_items
 8. expense_category_allocations    (UNUSED in Phase 05 v1 — Amendment 2027-01-02; base table retained)
 9. in_kind_aid_types
10. families                        (amended in Phase 01 forward migration 2026_12_31_000001)
11. orphans                         (forward amendment pending: remove 'paused' from sponsorship_status)
12. guardians
13. sponsors
14. sponsorships                    (forward amendment pending: active_sponsorship_key UNIQUE, remove 'paused', start_billing_year/month)
15. receipts                        (Phase 03 forward amendment: nullable share totals, UNIQUE reversed_receipt_id)
16. receipt_items                   (Phase 03 forward amendment: nullable receipt_id, add allocation_id & sponsor_id)
17. disbursements
18. disbursement_items              (FK receipt_item_id -> receipt_items.id preserved for Phase 04)
19. association_expenses            (Phase 05 minimal forward migration: UNIQUE reversed_expense_id, CHECK constraints, reporting index)
20. treasury_transactions           (Phase 03 forward amendment: 3 fund buckets, transfer/refund/donation types, is_internal_transfer, nullable payment_method_id)
21. in_kind_aid_disbursements
22. alerts                          (amended in Phase 02 forward migration 2026_12_31_000003)
23. attachments
24. audit_logs
25. system_settings
26. sponsor_account_transactions    (NEW — Phase 03 forward migration, append-only sponsor ledger)
27. sponsorship_allocations         (NEW — Phase 03 forward migration, internal allocation header)
28. sponsor_balance_dispositions    (NEW — Phase 03 forward migration, refund/donation/pending decisions)
```

---

## Tables in Detail

---

### 1. `roles`

**Purpose:** Stores system role definitions and their granted permission lists. Every staff account maps to one role, and Laravel Policies check those permissions on the server side for every route.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique role identifier |
| `code` | `VARCHAR(60)` | UNIQUE, NOT NULL | Immutable code (`system_admin`, `cashier`, `disbursement_officer`, etc.) |
| `name` | `VARCHAR(120)` | NOT NULL | Display name |
| `description` | `VARCHAR(255)` | NULLABLE | Summary of role responsibilities |
| `permissions` | `JSON` | NOT NULL | Granted permission keys (`view`, `create`, `update`, `approve`, `reverse`, `print`, `export`) |
| `is_system` | `BOOLEAN` | DEFAULT `false` | Protects built-in system roles from accidental removal |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Constraints:** `UNIQUE (code)`

**Relations:**
- `roles (1)` → `users (N)` via `users.role_id` (`RESTRICT`).

---

### 2. `users`

**Purpose:** Staff and administrator login accounts. Every operational, financial, and audit record references the user who created, approved, or reversed it.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique user ID |
| `role_id` | `BIGINT UNSIGNED` | FK → `roles.id`, RESTRICT | Assigned access role |
| `name` | `VARCHAR(255)` | NOT NULL | Staff full name |
| `username` | `VARCHAR(100)` | UNIQUE, NULLABLE | Optional login handle |
| `email` | `VARCHAR(255)` | UNIQUE, NOT NULL | Unique login email |
| `password` | `VARCHAR(255)` | NOT NULL | Hashed password |
| `phone` | `VARCHAR(30)` | NULLABLE | Contact phone |
| `is_active` | `BOOLEAN` | DEFAULT `true` | Active/suspended login flag |
| `last_login_at` | `TIMESTAMP` | NULLABLE | Last successful login time |
| `remember_token` | `VARCHAR(100)` | NULLABLE | Session remember token |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Indexes:** `INDEX (role_id)`, `INDEX (is_active)`, `UNIQUE (email)`, `UNIQUE (username)`

**Relations:**
- `users (N)` → `roles (1)` via `role_id`.
- `users (1)` → `sponsorship_rates (N)`, `expense_category_allocations (N)`, `sponsorships (N)`, `receipts (N)`, `disbursements (N)`, `association_expenses (N)`, `treasury_transactions (N)`, `in_kind_aid_disbursements (N)`, `attachments (N)`, `audit_logs (N)`, `system_settings (N)`.

---

### 3. `payment_methods`

**Purpose:** Configurable catalog of accepted payment methods (Cash, Bank Transfer, Cheque, etc.). Allows adding or retiring methods without code changes.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique method ID |
| `name` | `VARCHAR(80)` | UNIQUE, NOT NULL | Display name |
| `is_active` | `BOOLEAN` | DEFAULT `true` | Selectable for new transactions |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Constraints:** `UNIQUE (name)`

**Relations:**
- `payment_methods (1)` → `receipts (N)`, `disbursements (N)`, `association_expenses (N)`, `treasury_transactions (N)`.

---

### 4. `age_brackets`

**Purpose:** Defines the association's configurable age tiers (e.g., `0–6`, `6–12`, `12–18`). Brackets control which rate applies to an orphan, when advance transition alerts trigger, and whether sponsorship ends at the upper bound (e.g., boys at 18 vs. girls continuing per policy).

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique bracket ID |
| `name` | `VARCHAR(100)` | NOT NULL | Bracket label (e.g., `0-6`, `6-12`, `12-18`) |
| `min_age_years` | `TINYINT UNSIGNED` | NOT NULL | Inclusive lower age bound |
| `max_age_years` | `TINYINT UNSIGNED` | NULLABLE | Upper age bound (`NULL` = open-ended) |
| `gender_scope` | `ENUM` | DEFAULT `'all'` | `'all'`, `'male'`, `'female'` |
| `ends_sponsorship_at_max` | `BOOLEAN` | DEFAULT `false` | Flags sponsorship end when orphan reaches `max_age_years` |
| `alert_months_before` | `TINYINT UNSIGNED` | DEFAULT `3` | Lead time in months for advance alerts |
| `is_active` | `BOOLEAN` | DEFAULT `true` | Active bracket flag |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Relations:**
- `age_brackets (1)` → `sponsorship_rates (N)`, `orphans (N)`, `sponsorships (N)`.

---

### 5. `sponsorship_rates`

**Purpose:** Stores **effective-dated price versions** for each age bracket. The dates (`effective_from` / `effective_to`) are **NOT per orphan**—they version the price of the bracket over time so every orphan in that bracket inherits the active rate while past months remain permanently accurate.

**Example:**
- Bracket `6–12`, Version 1: `145.00` (`2026-01-01` → `2026-12-31`).
- Bracket `6–12`, Version 2: `160.00` (`2027-01-01` → `NULL`, active now).

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique rate version ID |
| `age_bracket_id` | `BIGINT UNSIGNED` | FK → `age_brackets.id`, RESTRICT | Age bracket this price version governs |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL | Total monthly amount paid by sponsor |
| `orphan_share` | `DECIMAL(12,2)` | NOT NULL | Net monthly share restricted to the orphan |
| `association_share` | `DECIMAL(12,2)` | NOT NULL | Total association share (equals `SUM(sponsorship_rate_items.amount)`) |
| `effective_from` | `DATE` | NOT NULL | Date this price version takes effect |
| `effective_to` | `DATE` | NULLABLE | Date this version ended (`NULL` = currently active) |
| `approved_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | User who approved this rate |
| `notes` | `TEXT` | NULLABLE | Decision/approval notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Invariant:** `total_amount = orphan_share + association_share`.
**Indexes:** `INDEX (age_bracket_id, effective_from, effective_to)`

**Relations:**
- `sponsorship_rates (N)` → `age_brackets (1)` via `age_bracket_id`.
- `sponsorship_rates (N)` → `users (1)` via `approved_by`.
- `sponsorship_rates (1)` → `sponsorship_rate_items (N)` (per-category split).
- `sponsorship_rates (1)` → `sponsorships (N)`, `receipt_items (N)`.

---

### 6. `expense_categories`

**Purpose:** Master list of the association's financial expense categories (rent, aggregate salaries, electricity/water, maintenance, communications, etc.). Categories can be added, updated, or deactivated without affecting past months.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique category ID |
| `code` | `VARCHAR(60)` | UNIQUE, NOT NULL | Immutable code (`rent`, `aggregate_salaries`, etc.) |
| `name` | `VARCHAR(120)` | NOT NULL | Display name |
| `description` | `VARCHAR(255)` | NULLABLE | Category purpose |
| `is_aggregate_salary` | `BOOLEAN` | DEFAULT `false` | Marks the aggregate salaries bucket (no individual employee tracking) |
| `is_active` | `BOOLEAN` | DEFAULT `true` | Active category flag |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Constraints:** `UNIQUE (code)`

**Relations:**
- `expense_categories (1)` → `sponsorship_rate_items (N)`, `expense_category_allocations (N)`, `association_expenses (N)`, `alerts (N)`.

---

### 7. `sponsorship_rate_items`

**Purpose:** Normalized breakdown table linking each `sponsorship_rates` version to specific `expense_categories`. Replaces opaque JSON so reports can accurately query how much of a sponsorship's `association_share` goes to rent, aggregate salaries, or any other category.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique breakdown row ID |
| `sponsorship_rate_id` | `BIGINT UNSIGNED` | FK → `sponsorship_rates.id`, CASCADE | Parent rate version |
| `expense_category_id` | `BIGINT UNSIGNED` | FK → `expense_categories.id`, RESTRICT | Receiving association category |
| `amount` | `DECIMAL(12,2)` | NOT NULL | Fixed monthly amount allocated to this category per orphan |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Constraints:** `UNIQUE (sponsorship_rate_id, expense_category_id)`
**Invariant:** `SUM(amount)` for a rate version must equal `sponsorship_rates.association_share`.

**Relations:**
- `sponsorship_rate_items (N)` → `sponsorship_rates (1)` via `sponsorship_rate_id` (`CASCADE`).
- `sponsorship_rate_items (N)` → `expense_categories (1)` via `expense_category_id` (`RESTRICT`).

---

### 8. `expense_category_allocations` *(UNUSED in Phase 05 v1 — Amendment `2027-01-02`)*

**Purpose:** Base table migrated upfront in `phase_00` for planned monthly category budgets. **Excluded from Phase 05 v1** under the simplified actual-expense model: table is retained untouched in the database (historical migrations are never edited or dropped), with **no model, service, controller, or UI** in Phase 05 v1.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique allocation ID |
| `expense_category_id` | `BIGINT UNSIGNED` | FK → `expense_categories.id`, RESTRICT | Target expense category |
| `monthly_amount` | `DECIMAL(12,2)` | NOT NULL | Planned monthly budget amount |
| `effective_from` | `DATE` | NOT NULL | Effective start date |
| `effective_to` | `DATE` | NULLABLE | Effective end date (`NULL` = active) |
| `approved_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Approving user |
| `notes` | `TEXT` | NULLABLE | Approval notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Indexes:** `INDEX (expense_category_id, effective_from, effective_to)`

**Relations:**
- `expense_category_allocations (N)` → `expense_categories (1)` via `expense_category_id`.
- `expense_category_allocations (N)` → `users (1)` via `approved_by`.

---

### 9. `in_kind_aid_types`

**Purpose:** Reference catalog of non-cash aid types (blankets, rice, flour, clothing, etc.) with their measurement units.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique aid type ID |
| `name` | `VARCHAR(120)` | UNIQUE, NOT NULL | Aid type name |
| `unit` | `VARCHAR(40)` | NOT NULL | Unit (piece, bag, box, etc.) |
| `is_active` | `BOOLEAN` | DEFAULT `true` | Active flag |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Constraints:** `UNIQUE (name)`

**Relations:**
- `in_kind_aid_types (1)` → `in_kind_aid_disbursements (N)`.

---

### 10. `families`

**Purpose:** Shared household profile grouping siblings under one family (mother info, deceased father name, phones, address). Incomplete profiles may be saved and updated later while every child remains an independent `orphans` record.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique family ID |
| `family_code` | `VARCHAR(40)` | UNIQUE, NOT NULL | Permanent internal family code |
| `family_book_number` | `VARCHAR(60)` | NULLABLE, INDEX | Official family booklet / registry number (`رقم العائلة`) — groups siblings during import & search |
| `family_name` | `VARCHAR(255)` | NOT NULL | Display name |
| `deceased_father_name` | `VARCHAR(255)` | NULLABLE | Key search field linking siblings |
| `father_death_date` | `DATE` | NULLABLE | Date of death if known |
| `mother_name` | `VARCHAR(255)` | NULLABLE | Mother's name (`أم اليتيم`) |
| `mother_status` | `VARCHAR(80)` | NULLABLE | Mother status |
| `orphan_type` | `ENUM` | DEFAULT `'father_deceased'`, INDEX | `'father_deceased'` (`يتيم الأب`), `'both_parents_deceased'` (`يتيم الأبوين`) — single source of truth shared by all orphans in the family |
| `members_count` | `TINYINT UNSIGNED` | NULLABLE | Total household members (`عدد أفراد الأسرة`) |
| `primary_phone` | `VARCHAR(30)` | NULLABLE | Primary phone |
| `secondary_phone` | `VARCHAR(30)` | NULLABLE | Backup phone |
| `area` | `VARCHAR(120)` | NULLABLE | District / area |
| `address` | `TEXT` | NULLABLE | Full address |
| `status` | `ENUM` | DEFAULT `'active'` | `'active'`, `'benefit_ended'` |
| `benefit_ended_at` | `DATE` | NULLABLE | Benefit end date |
| `benefit_end_reason` | `TEXT` | NULLABLE | Reason for ending benefit |
| `notes` | `TEXT` | NULLABLE | Permission-gated social/admin notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Indexes:** `INDEX (family_book_number)`, `INDEX (family_name)`, `INDEX (deceased_father_name)`, `INDEX (orphan_type)`, `INDEX (primary_phone)`, `INDEX (area)`, `INDEX (status)`

**Relations:**
- `families (1)` → `orphans (N)` via `orphans.family_id`.
- `families (1)` → `in_kind_aid_disbursements (N)` via `in_kind_aid_disbursements.family_id`.

---

### 11. `orphans`

**Purpose:** Independent beneficiary record with a permanent unique `orphan_code` unaffected by sponsor, guardian, or status changes. Tracks benefit lifecycle and cached age-bracket / sponsorship status.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Internal PK |
| `orphan_code` | `VARCHAR(40)` | UNIQUE, NOT NULL | Permanent immutable orphan ID |
| `legacy_serial` | `INT UNSIGNED` | NULLABLE, INDEX | Legacy Excel row serial (`ر.م`) for import traceability & reconciliation |
| `family_id` | `BIGINT UNSIGNED` | FK → `families.id`, RESTRICT | Linked household |
| `current_age_bracket_id` | `BIGINT UNSIGNED` | FK → `age_brackets.id`, RESTRICT, NULLABLE | Cached active age bracket |
| `full_name` | `VARCHAR(255)` | NOT NULL | Child's full name |
| `national_id` | `VARCHAR(60)` | NULLABLE, INDEX | National ID number (`الرقم الوطني`; `NULL` when foreign/unavailable) |
| `is_foreign` | `BOOLEAN` | DEFAULT `false` | True if non-national (`أجنبي`) |
| `gender` | `ENUM` | NOT NULL | `'male'`, `'female'` |
| `birth_date` | `DATE` | NOT NULL | Birth date (age is computed dynamically; never hardcoded) |
| `birth_order` | `TINYINT UNSIGNED` | NULLABLE | Child's order within family (`ترتيبه`) |
| `benefit_status` | `ENUM` | DEFAULT `'active'` | `'active'`, `'paused'`, `'terminated'` *(Phase 01 orphan benefit status — completely independent from sponsorship lifecycle; sponsorship pause/resume remains strictly prohibited per `BR-06`)* |
| `benefit_start_date` | `DATE` | NOT NULL | Start of association benefit |
| `benefit_end_date` | `DATE` | NULLABLE | End/termination date |
| `benefit_end_reason` | `TEXT` | NULLABLE | Termination reason |
| `sponsorship_status` | `ENUM` | DEFAULT `'unsponsored'` | Cached: `'sponsored'`, `'unsponsored'`, `'ended'` *(**Forward amendment pending (`AMENDMENT-2027-01`):** base migration `000011` includes `'paused'`, to be removed after preflight check)* |
| `exception_notes` | `TEXT` | NULLABLE | Documented policy exception |
| `notes` | `TEXT` | NULLABLE | General notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Indexes:** `UNIQUE (orphan_code)`, `INDEX (legacy_serial)`, `INDEX (national_id)`, `INDEX (family_id)`, `INDEX (full_name)`, `INDEX (benefit_status)`, `INDEX (sponsorship_status)`, `INDEX (birth_date)`

**Relations:**
- `orphans (N)` → `families (1)` via `family_id`.
- `orphans (N)` → `age_brackets (1)` via `current_age_bracket_id`.
- `orphans (1)` → `guardians (N)`, `sponsorships (N)`, `receipt_items (N)`, `disbursements (N)`, `in_kind_aid_disbursements (N)`, `alerts (N)`.

---

### 12. `guardians`

**Purpose:** Full historical chain of responsible guardians (mother, uncle, grandparent, etc.) authorized to collect disbursements on an orphan's behalf. Replacing a guardian closes the old record instead of deleting it.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique guardian record ID |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT | Represented orphan |
| `full_name` | `VARCHAR(255)` | NOT NULL | Guardian full name |
| `relationship` | `VARCHAR(80)` | NOT NULL | Relationship to orphan |
| `national_id` | `VARCHAR(60)` | NULLABLE | Optional verification ID |
| `phone` | `VARCHAR(30)` | NULLABLE | Contact phone |
| `address` | `TEXT` | NULLABLE | Residence address |
| `effective_from` | `DATE` | NOT NULL | Start date of guardianship |
| `effective_to` | `DATE` | NULLABLE | End date (`NULL` = current) |
| `is_current` | `BOOLEAN` | DEFAULT `true` | Active guardian indicator |
| `active_guardian_key` | `TINYINT` | STORED GENERATED (`IF(is_current = 1, 1, NULL)`) | Enforces at most one current guardian per orphan at DB level |
| `notes` | `TEXT` | NULLABLE | Change reason |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Constraints:** `UNIQUE (orphan_id, active_guardian_key)` (MySQL/MariaDB allows multiple `NULL`s, guaranteeing exactly one `is_current = true` row per orphan even under concurrent requests).
**Indexes:** `INDEX (orphan_id, is_current)`, `INDEX (full_name)`, `INDEX (phone)`

**Relations:**
- `guardians (N)` → `orphans (1)` via `orphan_id`.
- `guardians (1)` → `disbursements (N)` via `disbursements.guardian_id`.

---

### 13. `sponsors`

**Purpose:** Independent sponsor profile (individual or organization) with a permanent unique code. Can hold one or many current and historical sponsorships simultaneously.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique sponsor PK |
| `sponsor_code` | `VARCHAR(40)` | UNIQUE, NOT NULL | Permanent immutable sponsor ID |
| `full_name` | `VARCHAR(255)` | NOT NULL | Sponsor, co-sponsors, family, or organization name |
| `sponsor_type` | `ENUM` | DEFAULT `'individual'` | `'individual'`, `'organization'`, `'group'` (for shared/family sponsors) |
| `national_id` | `VARCHAR(60)` | NULLABLE, INDEX | Personal ID / card number (`بطاقة شخصية`, e.g., `208644/ط`) |
| `phone` | `VARCHAR(30)` | NULLABLE | Primary contact phone |
| `secondary_phone` | `VARCHAR(30)` | NULLABLE | Secondary / alternate phone |
| `email` | `VARCHAR(255)` | NULLABLE | Optional email |
| `address` | `TEXT` | NULLABLE | Optional address |
| `status` | `ENUM` | DEFAULT `'active'` | `'active'`, `'inactive'` |
| `notes` | `TEXT` | NULLABLE | Administrative notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Indexes:** `UNIQUE (sponsor_code)`, `INDEX (national_id)`, `INDEX (full_name)`, `INDEX (phone)`, `INDEX (status)`

**Relations:**
- `sponsors (1)` → `sponsorships (N)`, `receipts (N)`, `sponsor_account_transactions (N)`, `sponsorship_allocations (N)`, `sponsor_balance_dispositions (N)`.

---

### 14. `sponsorships`

**Purpose:** Time-bounded contract linking an independent `orphan` to an independent `sponsor`. Ending keeps both profiles intact and exposes uncovered historical gaps clearly.

> **Formal Post-Closeout Amendment (`AMENDMENT-2027-01` — Forward Migration Pending):**
> - Base migration `000014` currently has `status ENUM('active','paused','ended')` and `overlap_override_by`.
> - Migration declares `public $withinTransaction = false;` so SQLite `3.43.2` toggles `PRAGMA foreign_keys = OFF` **outside** the rebuild transaction, restores `PRAGMA foreign_keys = ON` in `finally`, and asserts `PRAGMA foreign_key_check` is empty (`R-CRIT-1`).
> - Required forward migration (with preflight check failing safely if any `sponsorships.status = 'paused'`, `orphans.sponsorship_status = 'paused'`, or duplicate `sponsorships.status = 'active'` orphan exists — leaving `orphans.benefit_status` untouched):
>   1. Shrink `status` to `ENUM('active', 'ended')` (remove `'paused'` completely).
>   2. Add `active_sponsorship_key` (`TINYINT`, nullable: `virtualAs` on SQLite / `storedAs` on MariaDB = `CASE WHEN status = 'active' THEN 1 ELSE NULL END`) + **`UNIQUE (orphan_id, active_sponsorship_key)`** (`sponsorships_one_active_per_orphan`) enforcing strictly one active sponsor per orphan.
>   3. Add `start_billing_year` (`SMALLINT UNSIGNED NULL`) and `start_billing_month` (`TINYINT UNSIGNED NULL`) with **pair-completeness `CHECK`** on both MariaDB `10.11.14` and SQLite `3.43.2` (`R-MAJ-3`): `((start_billing_year IS NULL AND start_billing_month IS NULL) OR (start_billing_year IS NOT NULL AND start_billing_year >= 2000 AND start_billing_month BETWEEN 1 AND 12))`. Legacy rows remain `NULL` until explicitly completed via `PATCH /sponsorships/{sponsorship}/first-billing-month` (`R-MAJ-2`).
>   4. Preserve `overlap_override_by` untouched as a **deprecated legacy column** (never written on new records; `sponsorships.override` permission removed).
>   5. `down()` rollback reverses these changes safely on both MariaDB and SQLite (`$withinTransaction = false`) and aborts if non-null `start_billing_year`/`start_billing_month` data would be silently lost (`R-MIN-1`).

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique sponsorship ID |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT | Sponsored orphan |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | Sponsor |
| `age_bracket_id` | `BIGINT UNSIGNED` | FK → `age_brackets.id`, RESTRICT | Bracket snapshot at creation |
| `sponsorship_rate_id` | `BIGINT UNSIGNED` | FK → `sponsorship_rates.id`, RESTRICT | Rate version snapshot at creation |
| `sponsorship_type` | `ENUM` | DEFAULT `'private'` | `'private'` (`خاصة`), `'general'` (`عامة`) |
| `duration_label` | `VARCHAR(40)` | NULLABLE | Commitment period label (`مدة الكفالة`, e.g., `سنة`) |
| `legacy_serial` | `INT UNSIGNED` | NULLABLE, INDEX | Legacy Excel row serial (`ر.م`) for import traceability |
| `start_date` | `DATE` | NOT NULL | Contract creation/signing date (distinct from first billing month) |
| `start_billing_year` | `SMALLINT UNSIGNED` | NULLABLE (legacy) / REQUIRED (new) | Explicitly selected first covered billing year (`BR-07`, *pending forward migration*) |
| `start_billing_month` | `TINYINT UNSIGNED` | NULLABLE (legacy) / REQUIRED (new), `CHECK 1..12` | Explicitly selected first covered billing month (`1..12`, full month, no proration, *pending forward migration*) |
| `end_date` | `DATE` | NULLABLE | Termination date (`NULL` = active) |
| `status` | `ENUM` | DEFAULT `'active'` | Target: **`'active'`, `'ended'`** (*no `'paused'` after forward migration*) |
| `active_sponsorship_key` | `TINYINT` | GENERATED (`CASE WHEN status = 'active' THEN 1 ELSE NULL END`) | DB guard enforcing strictly one active sponsorship per orphan (*pending forward migration*) |
| `end_reason` | `TEXT` | NULLABLE | Termination reason |
| `overlap_override_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | **DEPRECATED / LEGACY** — preserved for history only; never written on new records (`BR-05`) |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Creating user |
| `notes` | `TEXT` | NULLABLE | Notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Constraints & Indexes:** `UNIQUE (orphan_id, active_sponsorship_key)` (`sponsorships_one_active_per_orphan`), `INDEX (orphan_id, status, start_date, end_date)`, `INDEX (sponsor_id, status)`

**Relations:**
- `sponsorships (N)` → `orphans (1)`, `sponsors (1)`, `age_brackets (1)`, `sponsorship_rates (1)`, `users (1)` (`created_by`, legacy `overlap_override_by`).
- `sponsorships (1)` → `receipt_items (N)`, `alerts (N)`, `sponsor_balance_dispositions (N)`.

---

### 15. `receipts`

**Purpose:** Official **sponsor cash deposit receipt** issued when funds are actually received from **one** registered sponsor. Deposits credit the sponsor's unallocated account balance (`sponsor_account_transactions`) and enter `treasury_transactions` under `sponsor_unallocated`. **Deposits are strictly separate from allocations.** Immutable once posted (corrections use full reversal rows under Unallocate-First).

> **Phase 03 Forward Migration (reusing existing `000015` — do NOT recreate):**
> - Make `orphan_share_total` and `association_share_total` **`NULLABLE`** (`DEFAULT NULL`) so new deposit receipts never pretend an orphan/association allocation has already occurred, while preserving any historical non-null rows untouched.
> - Add **`UNIQUE (reversed_receipt_id)`** (`receipts_reversed_receipt_unique`) enforcing at most one reversal row per original receipt (both MariaDB and SQLite permit multiple `NULL`s).
> - Verified direction of existing column: on a reversal row, `reversal.reversed_receipt_id = original.id` while `original.status = 'reversed'`.
> - Add `CHECK (total_amount > 0)` and `CHECK (reversed_receipt_id IS NULL OR reversed_receipt_id <> id)` (MariaDB `CHECK` / SQLite `BEFORE INSERT` & `BEFORE UPDATE` triggers).
> - Service-level transactional checks on reversal: original row must have `status = 'posted'` and `reversed_receipt_id IS NULL` (cannot reverse a reversal row); reversal row copies exact `sponsor_id`, `payment_method_id`, and `total_amount` from original; `available_to_spend >= original.total_amount`.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique receipt ID |
| `receipt_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | Server-generated printable receipt number |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | Single registered paying sponsor |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT | Actual payment method |
| `payment_date` | `DATE` | NOT NULL | Actual collection date |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | Full cash deposited into sponsor's unallocated balance |
| `orphan_share_total` | `DECIMAL(12,2)` | **NULLABLE** (`DEFAULT NULL`) | **Legacy / unused on deposits** — shares live exclusively on `sponsorship_allocations` (`BR-15`) |
| `association_share_total` | `DECIMAL(12,2)` | **NULLABLE** (`DEFAULT NULL`) | **Legacy / unused on deposits** — shares live exclusively on `sponsorship_allocations` (`BR-15`) |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_receipt_id` | `BIGINT UNSIGNED` | FK → `receipts.id`, RESTRICT, NULLABLE, **`UNIQUE`** | Self-reference on **reversal row** pointing to original receipt ID |
| `reversal_reason` | `TEXT` | NULLABLE | Mandatory reason on reversal |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Posting employee |
| `notes` | `TEXT` | NULLABLE | Deposit notes (may note physical payer if delivered by another person; no third-party account) |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Constraints:** `UNIQUE (receipt_number)`, `UNIQUE (reversed_receipt_id)` (`receipts_reversed_receipt_unique`), `CHECK (total_amount > 0)`.

**Relations:**
- `receipts (N)` → `sponsors (1)`, `payment_methods (1)`, `users (1)`.
- `receipts (1)` → `receipt_items (N)` *(legacy nullable compatibility only; new Phase 03 allocations link via `receipt_items.allocation_id`)*.
- `receipts (1)` → `receipts (0..1)` self-reference via `reversed_receipt_id` (`reversal` → `original`).

---

### 16. `receipt_items`

**Purpose:** **Allocated orphan entitlement line items** (one row per orphan and full calendar billing month). **Reused** under the two-step model to preserve the existing Phase 04 foreign key `disbursement_items.receipt_item_id` and existing DB unique guard `receipt_items_unique_active_collection`.

> **Pending Amendment (`AMENDMENT-2027-02`, DRAFT — not implemented):** `receipt_items` will gain `line_kind ENUM('base','top_up') DEFAULT 'base'` and nullable `base_item_id` (FK, required iff `top_up`); `active_collection_key` becomes `CASE WHEN is_active = 1 AND line_kind = 'base' THEN 1 ELSE NULL END` so one active base line per orphan-month remains enforced while top-up lines are unlimited. Forward migration only; SQLite rebuild per `P2-CORR-1`. See Phase 03 SPEC §9.3.


> **Phase 03 Forward Migration (reusing existing `000016` — do NOT recreate):**
> - Make `receipt_id` **`NULLABLE`** (new allocation lines set `receipt_id = NULL` because funds originate from the sponsor's account balance rather than a single deposit receipt).
> - Add `allocation_id` (`BIGINT UNSIGNED`, nullable for legacy safety, FK → `sponsorship_allocations.id` `RESTRICT`, indexed; **required and server-assigned** on all new allocations).
> - Add `sponsor_id` (`BIGINT UNSIGNED`, nullable for legacy safety, FK → `sponsors.id` `RESTRICT`, indexed; **required and server-assigned**, must match `sponsorship_allocations.sponsor_id` and `sponsorships.sponsor_id` to prevent cross-sponsor leakage).
> - Keep existing `active_collection_key` generated column and `UNIQUE (orphan_id, billing_year, billing_month, active_collection_key)` intact.
> - **Exclusive Parent & Exact-Sum DB Constraints** (MariaDB `CHECK` / SQLite `BEFORE INSERT` & `BEFORE UPDATE` triggers):
>   - `((receipt_id IS NULL AND allocation_id IS NOT NULL) OR (receipt_id IS NOT NULL AND allocation_id IS NULL))` — strictly **XOR** (never both parents, never neither).
>   - `(allocation_id IS NULL OR sponsor_id IS NOT NULL)` — allocation-owned rows always carry `sponsor_id`.
>   - `(total_amount > 0 AND orphan_share >= 0 AND association_share >= 0 AND total_amount = orphan_share + association_share)`.
> - **Safe SQLite Table-Rebuild Requirement:** Because SQLite cannot `ALTER TABLE` to change `receipt_id` nullability alongside generated column `active_collection_key` and existing triggers/FKs, the SQLite branch of the forward migration must execute a safe table rebuild inside a transaction (`PRAGMA foreign_keys = OFF` → create new table with identical base columns + nullable `receipt_id` + `allocation_id` + `sponsor_id` + `active_collection_key` → copy all existing rows → swap tables → recreate all indexes, `receipt_items_unique_active_collection`, `billing_month` triggers, and new XOR/amount triggers → `PRAGMA foreign_keys = ON` → assert `PRAGMA foreign_key_check` is empty). MariaDB uses standard `ALTER TABLE`, preserving all existing data, indexes, and the Phase 04 `disbursement_items.receipt_item_id` FK.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique entitlement line ID |
| `allocation_id` | `BIGINT UNSIGNED` | FK → `sponsorship_allocations.id`, RESTRICT, NULLABLE (legacy) / REQUIRED (new) | Parent internal allocation (`sponsorship_allocations`) |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT, NULLABLE (legacy) / REQUIRED (new) | Owning sponsor (must equal allocation & sponsorship sponsor) |
| `receipt_id` | `BIGINT UNSIGNED` | FK → `receipts.id`, RESTRICT, **NULLABLE** | Legacy only (`NULL` for new allocations) |
| `sponsorship_id` | `BIGINT UNSIGNED` | FK → `sponsorships.id`, RESTRICT | Active eligible sponsorship (must belong to `sponsor_id`) |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT | Benefiting orphan |
| `sponsorship_rate_id` | `BIGINT UNSIGNED` | FK → `sponsorship_rates.id`, RESTRICT | Historical approved rate snapshot effective for `(billing_year, billing_month)` |
| `billing_year` | `SMALLINT UNSIGNED` | NOT NULL | Covered calendar year |
| `billing_month` | `TINYINT UNSIGNED` | NOT NULL, `CHECK 1..12` | Covered calendar month (`1..12`, full month, no proration) |
| `is_retroactive` | `BOOLEAN` | DEFAULT `false` | True when covering an uncovered month preceding the sponsorship creation date (`BR-07`) |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | Full allocated orphan-month amount (`orphan_share + association_share`) |
| `orphan_share` | `DECIMAL(12,2)` | NOT NULL, `CHECK (>= 0)` | Orphan-restricted portion |
| `association_share` | `DECIMAL(12,2)` | NOT NULL, `CHECK (>= 0)` | Association portion |
| `is_active` | `BOOLEAN` | DEFAULT `true` | Flipped to `false` on allocation reversal |
| `active_collection_key` | `TINYINT` | STORED GENERATED (`CASE WHEN is_active = 1 THEN 1 ELSE NULL END`) | Existing DB guard preventing double-allocation of an active orphan-month |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Constraints:** `UNIQUE (orphan_id, billing_year, billing_month, active_collection_key)` (`receipt_items_unique_active_collection`).
**Indexes:** `INDEX (allocation_id)`, `INDEX (sponsor_id)`, `INDEX (receipt_id)`, `INDEX (sponsorship_id)`, `INDEX (orphan_id, billing_year, billing_month, is_active)`

**Relations:**
- `receipt_items (N)` → `sponsorship_allocations (1)`, `sponsors (1)`, `sponsorships (1)`, `orphans (1)`, `sponsorship_rates (1)`, `receipts (0..1)` (legacy).
- `receipt_items (1)` → `disbursement_items (N)` (Phase 04 compatibility preserved).

---

### 17. `disbursements`

**Purpose:** Official payout receipt issued when collected orphan entitlements are handed to the verified current guardian. Supports printing with a signature/thumbprint area and is immutable once posted.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique disbursement ID |
| `disbursement_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | Printable payout number |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT | Benefiting orphan |
| `guardian_id` | `BIGINT UNSIGNED` | FK → `guardians.id`, RESTRICT | Receiving guardian |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT | Delivery method |
| `disbursement_date` | `DATE` | NOT NULL | Actual payout date |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL | Payout total (`<= restricted balance`) |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_disbursement_id` | `BIGINT UNSIGNED` | FK → `disbursements.id`, RESTRICT, NULLABLE | Original disbursement on reversal |
| `reversal_reason` | `TEXT` | NULLABLE | Mandatory reversal reason |
| `exception_note` | `TEXT` | NULLABLE | Required if paid to non-current guardian |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Executing officer |
| `notes` | `TEXT` | NULLABLE | Notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Relations:**
- `disbursements (N)` → `orphans (1)`, `guardians (1)`, `payment_methods (1)`, `users (1)`.
- `disbursements (1)` → `disbursement_items (N)`.
- `disbursements (1)` → `disbursements (0..1)` self-reference via `reversed_disbursement_id`.

---

### 18. `disbursement_items`

**Purpose:** Allocates a payout receipt to specific collected orphan-month lines (`receipt_items`) for complete traceability of paid vs. pending months.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique line ID |
| `disbursement_id` | `BIGINT UNSIGNED` | FK → `disbursements.id`, RESTRICT | Parent disbursement |
| `receipt_item_id` | `BIGINT UNSIGNED` | FK → `receipt_items.id`, RESTRICT, NULLABLE | Linked collected month line (FIFO-allocated automatically when paying a lump sum from balance) |
| `billing_year` | `SMALLINT UNSIGNED` | NULLABLE | Year covered |
| `billing_month` | `TINYINT UNSIGNED` | NULLABLE | Month covered (`1..12`) |
| `amount` | `DECIMAL(12,2)` | NOT NULL | Disbursed amount |
| `is_active` | `BOOLEAN` | DEFAULT `true` | Flipped to `false` on reversal |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Relations:**
- `disbursement_items (N)` → `disbursements (1)` via `disbursement_id`.
- `disbursement_items (N)` → `receipt_items (1)` via `receipt_item_id`.

---

### 19. `association_expenses`

**Purpose:** Records **independent actual association expense payments** by reusable `expense_categories` and financial month (`billing_year`, `billing_month`). Repeated category and month combinations are explicitly allowed (each payment is an independent record—no partial-payment linking, no unique constraint on category+month). Preserves three distinct dates: expense period `(billing_year, billing_month)`, actual payment date (`payment_date`), and automatic recording timestamp (`created_at`). Aggregate salaries only—zero individual employee records.

> **Phase 05 Minimal Forward Migration (reusing existing `000019` — do NOT recreate):**
> - Add **`UNIQUE (reversed_expense_id)`** (`association_expenses_reversed_expense_id_unique`) preventing duplicate concurrent reversals (mirroring Phase 04 `disbursements`).
> - Add `CHECK (amount > 0)` and `CHECK (reversed_expense_id IS NULL OR reversed_expense_id <> id)` (MariaDB `CHECK` / SQLite `BEFORE INSERT` & `BEFORE UPDATE` triggers).
> - Add reporting index `INDEX (billing_year, billing_month, expense_category_id, status)` for monthly/annual expense reports.
> - **Explicitly NO unique constraint** on `(expense_category_id, billing_year, billing_month)` so repeated payments in the same category and month remain allowed (`BR-21`).
> - **Reversal Row Convention:** Reversal rows are stored with `status = 'posted'`, `reversed_expense_id = original.id` (copying category, payment method, period, payment date, and amount from the original), while the original is marked `status = 'reversed'`. All expense report aggregations MUST filter `WHERE status = 'posted' AND reversed_expense_id IS NULL`.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique expense ID |
| `voucher_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | Server-generated voucher number |
| `expense_category_id` | `BIGINT UNSIGNED` | FK → `expense_categories.id`, RESTRICT | Reusable general expense category |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT | Payment method |
| `billing_year` | `SMALLINT UNSIGNED` | NOT NULL | Financial period year (`BR-20`) |
| `billing_month` | `TINYINT UNSIGNED` | NOT NULL, `CHECK 1..12` | Financial period month (`1..12`, `BR-20`) |
| `payment_date` | `DATE` | NOT NULL | Actual payment date, independent of billing month & `created_at` (`BR-20`) |
| `amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | Actual paid amount |
| `is_overrun` | `BOOLEAN` | DEFAULT `false` | **UNUSED in Phase 05 v1** (remains default `false` — Amendment `2027-01-02`) |
| `overrun_approved_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | **UNUSED in Phase 05 v1** (remains `NULL` — Amendment `2027-01-02`) |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_expense_id` | `BIGINT UNSIGNED` | FK → `association_expenses.id`, RESTRICT, NULLABLE, **`UNIQUE`** | Self-reference on reversal row pointing to original expense ID |
| `reversal_reason` | `TEXT` | NULLABLE | Mandatory reason on reversal |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Recording user |
| `notes` | `TEXT` | NULLABLE | Optional short description / notes |
| `created_at` | `TIMESTAMP` | — | Automatic recording timestamp (`BR-20`) |

**Relations:**
- `association_expenses (N)` → `expense_categories (1)`, `payment_methods (1)`, `users (1)` (`created_by`, `overrun_approved_by`).
- `association_expenses (1)` → `association_expenses (0..1)` self-reference via `reversed_expense_id`.

---

### 20. `treasury_transactions`

**Purpose:** Append-only treasury ledger covering **three strictly separated fund buckets**: `sponsor_unallocated`, `orphan_restricted`, and `association_general`. Distinguishes actual physical cash flows (`is_internal_transfer = false`) from balanced internal accounting transfers (`is_internal_transfer = true`) so actual cash is **never** double-counted.

> **Phase 03 Forward Migration (reusing existing `000020` — do NOT recreate):**
> - Extend `fund_bucket` ENUM to `('sponsor_unallocated', 'orphan_restricted', 'association_general')`.
> - Extend `transaction_type` ENUM to `('deposit', 'deposit_reversal', 'allocation_transfer', 'allocation_reversal', 'sponsor_refund', 'sponsor_donation', 'receipt', 'receipt_reversal', 'disbursement', 'disbursement_reversal', 'expense', 'expense_reversal', 'surplus_transfer', 'adjustment')` (`'receipt'` / `'receipt_reversal'` retained as superseded legacy values for historical safety).
> - Make `payment_method_id` **`NULLABLE`** (`NULL` permitted **only** when `is_internal_transfer = true`; required by server validation on all physical cash flows).
> - Add `is_internal_transfer` (`BOOLEAN`, `DEFAULT false`).
> - Add **`transfer_group_id`** (`CHAR(36)` UUID, `NULLABLE`, indexed `treasury_transfer_group_idx`): **`NULL`** for single-leg physical cash flows (`is_internal_transfer = false`); **required (`NOT NULL`)** on all multi-leg internal transfers (`is_internal_transfer = true`) so every leg of one logical transfer shares one group ID.
> - Add **`reversed_transfer_group_id`** (`CHAR(36)` UUID, `NULLABLE`, indexed): set **only** on reversal internal transfer legs (`allocation_reversal`), pointing to the original transfer's `transfer_group_id` to distinguish and link reversal groups to original groups.
> - Add **`UNIQUE (transaction_type, fund_bucket, direction, reference_type, reference_id)`** (`treasury_unique_leg_per_event`): prevents duplicate posting of any transfer or cash leg while permitting all multi-leg internal transfers (distinct `(fund_bucket, direction)` per leg) and reversals (distinct `transaction_type` + reversal row `reference_id`). *Zero-amount share rule:* omit any leg whose amount is `0.00` (e.g., if `association_share_total = 0.00`), preserving `CHECK (amount > 0)` and `SUM(in) = SUM(out)` per `transfer_group_id`.
> - Add `CHECK (amount > 0)` and `CHECK ((is_internal_transfer = 0 AND transfer_group_id IS NULL) OR (is_internal_transfer = 1 AND transfer_group_id IS NOT NULL))` (MariaDB `CHECK` / SQLite triggers).
> - **Atomic Balancing & Anomaly Detection:** Services post all legs of a `transfer_group_id` inside one `DB::transaction()` and assert `bccomp(sumIn, sumOut, 2) === 0` before commit. Phase 05/07 reconciliation queries group by `transfer_group_id WHERE is_internal_transfer = 1` and flag any group with `SUM(in) <> SUM(out)` or `COUNT(*) < 2` as an integrity anomaly.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique entry ID |
| `direction` | `ENUM` | NOT NULL | `'in'`, `'out'` |
| `fund_bucket` | `ENUM` | NOT NULL | **`'sponsor_unallocated'`**, **`'orphan_restricted'`**, **`'association_general'`** |
| `transaction_type` | `ENUM` | NOT NULL | `'deposit'`, `'deposit_reversal'`, `'allocation_transfer'`, `'allocation_reversal'`, `'sponsor_refund'`, `'sponsor_donation'`, legacy `'receipt'`/`'receipt_reversal'`, `'disbursement'`, `'disbursement_reversal'`, `'expense'`, `'expense_reversal'`, `'surplus_transfer'`, `'adjustment'` |
| `is_internal_transfer` | `BOOLEAN` | DEFAULT `false` | `true` for balanced internal transfers (zero net impact on total actual cash) |
| `transfer_group_id` | `CHAR(36)` | NULLABLE, INDEX | UUID grouping all legs of one logical internal transfer (`NOT NULL` when `is_internal_transfer = true`; `NULL` otherwise) |
| `reversed_transfer_group_id` | `CHAR(36)` | NULLABLE, INDEX | On `allocation_reversal` legs: links back to the original transfer's `transfer_group_id` |
| `reference_type` | `VARCHAR(60)` | NOT NULL | Source entity (`receipt`, `sponsorship_allocation`, `sponsor_balance_disposition`, `disbursement`, `association_expense`) |
| `reference_id` | `BIGINT UNSIGNED` | NOT NULL | Source entity ID (reversal legs point to the **reversal row's** ID) |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT, **NULLABLE** | Required for physical cash movements; `NULL` for internal transfers |
| `amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | Positive movement amount |
| `transaction_date` | `DATE` | NOT NULL | Movement date |
| `billing_year` | `SMALLINT UNSIGNED` | NULLABLE | Related year |
| `billing_month` | `TINYINT UNSIGNED` | NULLABLE | Related month |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Acting user |
| `notes` | `TEXT` | NULLABLE | Context note |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Constraints & Indexes:** `UNIQUE (transaction_type, fund_bucket, direction, reference_type, reference_id)` (`treasury_unique_leg_per_event`), `INDEX (transfer_group_id)`, `INDEX (reversed_transfer_group_id)`, `INDEX (reference_type, reference_id)`, `INDEX (fund_bucket, transaction_date)`, `INDEX (is_internal_transfer, fund_bucket, transaction_date)`

**Relations:**
- `treasury_transactions (N)` → `payment_methods (0..1)`, `users (1)`.
- Polymorphic reference to `receipts`, `sponsorship_allocations`, `sponsor_balance_dispositions`, `disbursements`, or `association_expenses` via `(reference_type, reference_id)`.

---

### 21. `in_kind_aid_disbursements`

**Purpose:** Logs non-cash aid handed to a family or specific orphan (blankets, food baskets, etc.). v1 records disbursements only with no warehouse inventory tables.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique record ID |
| `aid_type_id` | `BIGINT UNSIGNED` | FK → `in_kind_aid_types.id`, RESTRICT | Aid item type |
| `family_id` | `BIGINT UNSIGNED` | FK → `families.id`, RESTRICT | Recipient family |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT, NULLABLE | Optional specific orphan |
| `quantity` | `DECIMAL(10,2)` | NOT NULL | Quantity distributed |
| `disbursement_date` | `DATE` | NOT NULL | Handover date |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Staff member |
| `notes` | `TEXT` | NULLABLE | Notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Relations:**
- `in_kind_aid_disbursements (N)` → `in_kind_aid_types (1)`, `families (1)`, `orphans (0..1)`, `users (1)`.

---

### 22. `alerts`

**Purpose:** Actionable system alerts for upcoming age-bracket transitions, sponsorship end rules, and operational uncovered-month follow-ups (`overdue_payment` — strictly operational awareness, **never** sponsor debt or receivable per `BR-31`). *(Note: `budget_overrun` ENUM value is retained in schema for migration safety but unused in Phase 05 v1 per Amendment `2027-01-02`.)*

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique alert ID |
| `alert_type` | `ENUM` | NOT NULL | `'age_transition'`, `'sponsorship_end'`, `'overdue_payment'`, `'budget_overrun'` |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT, NULLABLE | Related orphan |
| `sponsorship_id` | `BIGINT UNSIGNED` | FK → `sponsorships.id`, RESTRICT, NULLABLE | Related sponsorship |
| `expense_category_id` | `BIGINT UNSIGNED` | FK → `expense_categories.id`, RESTRICT, NULLABLE | Related category |
| `title` | `VARCHAR(180)` | NOT NULL | Short title |
| `message` | `TEXT` | NOT NULL | Actionable details |
| `due_date` | `DATE` | NULLABLE | Transition/due date |
| `status` | `ENUM` | DEFAULT `'open'` | `'open'`, `'acknowledged'`, `'resolved'` |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Relations:**
- `alerts (N)` → `orphans (0..1)`, `sponsorships (0..1)`, `expense_categories (0..1)`.

---

### 23. `attachments`

**Purpose:** Metadata for private scanned documents (signed/thumbprinted payout receipts, ID copies, approval letters) stored outside public web paths and served via authorized download routes.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique attachment ID |
| `attachable_type` | `VARCHAR(80)` | NOT NULL | Owning entity |
| `attachable_id` | `BIGINT UNSIGNED` | NOT NULL | Owning record ID |
| `original_name` | `VARCHAR(255)` | NOT NULL | Sanitized filename |
| `storage_path` | `VARCHAR(500)` | NOT NULL | Private storage key |
| `mime_type` | `VARCHAR(100)` | NOT NULL | Verified MIME type |
| `size_bytes` | `BIGINT UNSIGNED` | NOT NULL | File size |
| `uploaded_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Uploading user |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Relations:**
- `attachments (N)` → `users (1)` via `uploaded_by`.
- Polymorphic owner via `(attachable_type, attachable_id)`.

---

### 24. `audit_logs`

**Purpose:** Immutable accountability log tracking every sensitive creation, update, reversal, permission change, and report export. Never stores passwords or secrets.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique log ID |
| `user_id` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | Acting user (`NULL` for system jobs) |
| `action` | `VARCHAR(80)` | NOT NULL | Event key |
| `entity_type` | `VARCHAR(80)` | NOT NULL | Affected entity |
| `entity_id` | `BIGINT UNSIGNED` | NULLABLE | Affected record ID |
| `old_values` | `JSON` | NULLABLE | Prior state snapshot |
| `new_values` | `JSON` | NULLABLE | New state snapshot |
| `reason` | `TEXT` | NULLABLE | Justification/reversal reason |
| `ip_address` | `VARCHAR(45)` | NULLABLE | Client IP |
| `created_at` | `TIMESTAMP` | — | Event timestamp |

**Relations:**
- `audit_logs (N)` → `users (0..1)` via `user_id`.

---

### 25. `system_settings`

**Purpose:** Configurable association-wide policies stored outside hardcoded logic (alert lead time, receipt numbering prefix, currency label, association details for print headers).

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique setting ID |
| `key` | `VARCHAR(100)` | UNIQUE, NOT NULL | Setting key |
| `value` | `JSON` | NOT NULL | Setting value |
| `description` | `VARCHAR(255)` | NULLABLE | Human explanation |
| `updated_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | Last updating user |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Relations:**
- `system_settings (N)` → `users (0..1)` via `updated_by`.

---

## New Phase 03 Tables (Forward Migrations Only — Never Modify Base `1–25`)

---

### 26. `sponsor_account_transactions` *(NEW — Phase 03 S1)*

**Purpose:** Append-only financial ledger for each sponsor's independent unallocated account (`BR-12`, `BR-15`, `BR-33`). **Single source of truth** for the sponsor's available unallocated balance (`SUM(credit) - SUM(debit)` computed inside `DB::transaction()` after `sponsors` row `lockForUpdate()`). Never updated or deleted; corrections use reversal entries.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique ledger entry ID |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | Owning sponsor account |
| `transaction_type` | `ENUM` | NOT NULL | `'deposit'`, `'deposit_reversal'`, `'allocation'`, `'allocation_reversal'`, `'refund'`, `'donation'` |
| `direction` | `ENUM` | NOT NULL | `'credit'` (`deposit`, `allocation_reversal`), `'debit'` (`deposit_reversal`, `allocation`, `refund`, `donation`) |
| `amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | Always positive movement amount |
| `reference_type` | `VARCHAR(60)` | NOT NULL | Source entity (`receipt`, `sponsorship_allocation`, `sponsor_balance_disposition`) |
| `reference_id` | `BIGINT UNSIGNED` | NOT NULL | Source entity ID |
| `reason` | `TEXT` | NULLABLE | Mandatory on reversals, refunds, and donations |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Acting user |
| `created_at` | `TIMESTAMP` | NOT NULL | Immutable creation timestamp (no `updated_at`) |

**Canonical `(reference_type, reference_id)` & Direction Mapping (`M-1`):**

| `transaction_type` | `direction` | `reference_type` | `reference_id` (always points to the posted event row) |
|---|---|---|---|
| `'deposit'` | `'credit'` | `'receipt'` | `original_receipt.id` (`reversed_receipt_id IS NULL`) |
| `'deposit_reversal'` | `'debit'` | `'receipt'` | `reversal_receipt.id` (`reversed_receipt_id = original.id`) |
| `'allocation'` | `'debit'` | `'sponsorship_allocation'` | `original_allocation.id` (`reversed_allocation_id IS NULL`) |
| `'allocation_reversal'` | `'credit'` | `'sponsorship_allocation'` | `reversal_allocation.id` (`reversed_allocation_id = original.id`) |
| `'refund'` | `'debit'` | `'sponsor_balance_disposition'` | `disposition.id` (`disposition_type = 'refund'`) |
| `'donation'` | `'debit'` | `'sponsor_balance_disposition'` | `disposition.id` (`disposition_type = 'donation'`) |

**Constraints & Indexes:**
- `UNIQUE (transaction_type, reference_type, reference_id)` (`sponsor_ledger_unique_event`) — prevents duplicate ledger postings for the same source event (safe because reversal entries reference the **reversal row's** ID).
- `INDEX (sponsor_id, created_at, id)` (`sponsor_ledger_sponsor_timeline_idx`).
- **Symmetric MariaDB & SQLite Enforcement:**
  - **MariaDB `10.11`:** `CHECK (amount > 0)` and `CHECK ((transaction_type IN ('deposit','allocation_reversal') AND direction = 'credit') OR (transaction_type IN ('deposit_reversal','allocation','refund','donation') AND direction = 'debit'))`.
  - **SQLite `:memory:`:** `BEFORE INSERT` and `BEFORE UPDATE` triggers enforcing identical `amount > 0` and `transaction_type ↔ direction` rules (plus Eloquent `updating`/`deleting` append-only `LogicException` guards).

**Relations:**
- `sponsor_account_transactions (N)` → `sponsors (1)`, `users (1)`.

---

### 27. `sponsorship_allocations` *(NEW — Phase 03 S1)*

**Purpose:** Header record for an explicit internal allocation operation moving funds from a single sponsor's unallocated account balance to one or more eligible orphan/month entitlement lines (`receipt_items`) (`BR-15`, `BR-16`, `BR-18`). Reversal creates a separate compensating row pointing to the original via `reversed_allocation_id` (`UNIQUE`).

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique allocation ID |
| `allocation_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | Server-generated allocation reference |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | Funding sponsor (must match every child `receipt_items.sponsor_id` and `sponsorships.sponsor_id`) |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | Total deducted from sponsor balance (`orphan_share_total + association_share_total`) |
| `orphan_share_total` | `DECIMAL(12,2)` | NOT NULL, `CHECK (>= 0)` | Sum of orphan shares transferred to `orphan_restricted` |
| `association_share_total` | `DECIMAL(12,2)` | NOT NULL, `CHECK (>= 0)` | Sum of association shares transferred to `association_general` |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_allocation_id` | `BIGINT UNSIGNED` | FK → `sponsorship_allocations.id`, RESTRICT, NULLABLE, **`UNIQUE`** | Self-reference on **reversal row** pointing to original allocation ID |
| `reversal_reason` | `TEXT` | NULLABLE | Mandatory reason on reversal |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Acting user |
| `posted_at` | `TIMESTAMP` | NOT NULL | Posting timestamp |
| `reversed_at` | `TIMESTAMP` | NULLABLE | Reversal timestamp (set on original when reversed) |
| `notes` | `TEXT` | NULLABLE | Notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Constraints & Indexes:**
- `UNIQUE (allocation_number)`.
- `UNIQUE (reversed_allocation_id)` (`sponsorship_allocations_reversed_unique`) — prevents duplicate reversals (reversal row points to original row).
- `INDEX (sponsor_id, status, created_at)`.
- **Symmetric MariaDB `CHECK` / SQLite `BEFORE INSERT` & `BEFORE UPDATE` Triggers:**
  - `total_amount > 0 AND orphan_share_total >= 0 AND association_share_total >= 0 AND total_amount = orphan_share_total + association_share_total`.
  - `reversed_allocation_id IS NULL OR reversed_allocation_id <> id` (prevents self-referencing reversal).
- **Service Transactional Checks:** Original row must have `status = 'posted'` and `reversed_allocation_id IS NULL` (cannot reverse a reversal row); reversal row copies exact `sponsor_id`, `total_amount`, `orphan_share_total`, and `association_share_total` from original; zero included `receipt_items` may have active Phase 04 `disbursement_items`.

**Relations:**
- `sponsorship_allocations (N)` → `sponsors (1)`, `users (1)`.
- `sponsorship_allocations (1)` → `receipt_items (N)` via `receipt_items.allocation_id`.
- `sponsorship_allocations (1)` → `sponsorship_allocations (0..1)` self-reference via `reversed_allocation_id`.

---

### 28. `sponsor_balance_dispositions` *(NEW — Phase 03 S1)*

**Purpose:** Records explicit sponsor decisions for remaining unallocated funds (especially after sponsorship termination): **`refund`**, **`donation`**, or **`pending`** (`BR-32`). Separates a recorded pending decision (zero financial movement) from an executed financial disposition (`executed`). Silence or termination never implies donation.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique disposition ID |
| `disposition_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | Server-generated disposition reference |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | Sponsor whose unallocated balance is being decided |
| `sponsorship_id` | `BIGINT UNSIGNED` | FK → `sponsorships.id`, RESTRICT, NULLABLE | Optional link to the ended sponsorship triggering balance review |
| `disposition_type` | `ENUM` | NOT NULL | `'refund'`, `'donation'`, `'pending'` |
| `amount` | `DECIMAL(12,2)` | NOT NULL, `CHECK (> 0)` | Amount covered by this decision (`<= available_to_spend` at creation; consumes its own reservation when executing `pending`) |
| `status` | `ENUM` | DEFAULT `'pending'` | `'pending'`, `'executed'`, `'cancelled'` |
| `decision_date` | `DATE` | NOT NULL | Date sponsor communicated the decision |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT, NULLABLE | Required for `refund`; `NULL` for `donation` / `pending` |
| `transaction_reference` | `VARCHAR(120)` | NULLABLE | Bank/cheque/payout reference (when applicable for `refund`) |
| `reason` | `TEXT` | NOT NULL | Mandatory explanation / decision summary |
| `evidence_note` | `TEXT` | NULLABLE | Supporting evidence reference (written request, call log, receipt ref) |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Employee recording the decision |
| `executed_at` | `TIMESTAMP` | NULLABLE | Timestamp when financial movement executed (`NULL` for `pending`/`cancelled`) |
| `executed_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | Employee executing the movement |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Constraints & Indexes:**
- `UNIQUE (disposition_number)`.
- `INDEX (sponsor_id, status, disposition_type)`.
- `INDEX (sponsorship_id)`.
- `CHECK (amount > 0)`.

**Status, Pending Reservation & Integrity Rules (`C-1`, `BR-32`):**
- **Pending Reservation Formula (`SponsorAccountBalance`):**
  - `ledger_balance = SUM(credit) - SUM(debit)` from `sponsor_account_transactions`.
  - `pending_reserved = SUM(amount)` from `sponsor_balance_dispositions WHERE sponsor_id = ? AND status = 'pending'`.
  - `available_to_spend = ledger_balance - pending_reserved`.
- **`pending`:** Reserves its full `amount` immediately (`available_to_spend >= amount` checked under `sponsors.lockForUpdate()`). Writes **zero** entries to `sponsor_account_transactions` or `treasury_transactions`. Reserved funds **cannot** be allocated, refunded, donated via another disposition, or consumed by deposit reversal.
  - **Cancellation (`status: pending -> cancelled`):** Locks `sponsors` then disposition row (`lockForUpdate()`), verifies `status === 'pending'`, sets `status = 'cancelled'` with mandatory reason + `audit_logs` — releases the reservation **exactly once** (zero ledger/treasury movement).
  - **Execution (`status: pending -> executed`, `NM-1`):** Locks `sponsors` then disposition row (`lockForUpdate()`), verifies `status === 'pending'` and `disposition_type === 'pending'`, updates **`disposition_type` to its final value (`'refund'` requiring `payment_method_id`, OR `'donation'` requiring `evidence_note`)**, transitions `status = 'executed'` with `executed_at`/`executed_by`, and atomically writes the ledger `debit` and treasury movement — consuming its own reserved amount **exactly once**. Any failure rolls back cleanly leaving the `pending` reservation intact.
  - **Never Consent to Donate:** A `pending` disposition must never be interpreted as consent to donate.
- **`refund` (`executed`):** Writes `debit` (`refund`) in `sponsor_account_transactions` + physical cash `out` (`sponsor_refund`, `is_internal_transfer = false`, `transfer_group_id = NULL`, `payment_method_id` required) from `sponsor_unallocated`.
- **`donation` (`executed`):** Writes `debit` (`donation`) in `sponsor_account_transactions` + balanced internal transfer (`sponsor_donation`, `is_internal_transfer = true`, shared `transfer_group_id`, `payment_method_id = NULL`) `out` `sponsor_unallocated` / `in` `association_general`.
- **Immutability in v1:** Reversal of an already-`executed` refund or donation is **outside v1 scope**.
- Duplicate execution is blocked by row lock + `status === 'pending'` check + `UNIQUE (transaction_type, reference_type, reference_id)` on `sponsor_account_transactions`.

---

## Cross-Table Invariants Enforced via Transaction & Locking (`BR-34`)

SQL/InnoDB cannot natively enforce cross-table balance checks or sponsor-ownership equality across `sponsorship_allocations`, `receipt_items`, and `sponsorships`. Every financial service enforces:
1. Single `DB::transaction()`.
2. Fixed lock order: **`sponsors` row (`lockForUpdate()`) first** → relevant **`orphans` rows ascending by `id`** (allocations) → target contract/allocation/receipt/disposition rows.
3. Exact BCMath balance check via shared `SponsorAccountBalance` **after** acquiring locks: `available_to_spend >= requested_amount` (never negative sponsor balance, never double-spending `pending_reserved`).
4. Cross-sponsor ownership check: `allocation.sponsor_id === sponsorship.sponsor_id === receipt_item.sponsor_id`.
5. Phase 04 disbursement check: allocation reversal queries active `disbursement_items` joined to `receipt_items` where `allocation_id = original.id` and rejects with `409` if any exists.
6. Phase 05 `association_general` balance guard: expense posting acquires `lockForUpdate()` on the dedicated `system_settings` anchor row (`treasury_association_general_lock`) inside `DB::transaction()` before computing `SUM(in) - SUM(out)` for `fund_bucket = 'association_general'`, rejecting (`422`) any expense where `amount > available balance` so concurrent expenses cannot produce a negative `association_general` balance.
