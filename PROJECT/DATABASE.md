# DATABASE.md — Complete Database Schema (25 Tables, Strict Topological FK Order)

## Design Philosophy

Relational transactional schema (MySQL / MariaDB InnoDB) for the Orphan Sponsorship System with:
- **Strict topological ordering (`1`–`25`):** Every referenced table (`PK`) appears **before** any table holding a foreign key (`FK`) to it—zero forward FK references.
- **Complete history & zero silent deletes:** Profiles, guardians, sponsorships, rate versions, and posted financial entries are never hard-deleted. Corrections use linked reversal entries.
- **Hard financial separation:** Distinct tracking of **Due**, **Collected**, **Disbursed**, **Orphan-Restricted Balance**, and **Association-Available Balance**.
- **Normalized rate breakdown:** `sponsorship_rate_items` links each rate version directly to `expense_categories` instead of opaque JSON blobs.
- **Exact precision:** All money columns use `DECIMAL(12, 2)`; financial periods use explicit `(billing_year, billing_month)` integers.
- **No individual HR/payroll:** Salaries are tracked strictly as aggregate monthly payments under `expense_categories` / `association_expenses`.

---

## Table Index: 25 Tables

```text
 1. roles
 2. users
 3. payment_methods
 4. age_brackets
 5. sponsorship_rates
 6. expense_categories
 7. sponsorship_rate_items
 8. expense_category_allocations
 9. in_kind_aid_types
10. families
11. orphans
12. guardians
13. sponsors
14. sponsorships
15. receipts
16. receipt_items
17. disbursements
18. disbursement_items
19. association_expenses
20. treasury_transactions
21. in_kind_aid_disbursements
22. alerts
23. attachments
24. audit_logs
25. system_settings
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

### 8. `expense_category_allocations`

**Purpose:** Effective-dated planned monthly budget (`مخصص`) for each expense category. Planned budget is kept strictly separate from actual cash spent so variance, surplus, and overruns remain transparent without altering past months.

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
| `benefit_status` | `ENUM` | DEFAULT `'active'` | `'active'`, `'paused'`, `'terminated'` |
| `benefit_start_date` | `DATE` | NOT NULL | Start of association benefit |
| `benefit_end_date` | `DATE` | NULLABLE | End/termination date |
| `benefit_end_reason` | `TEXT` | NULLABLE | Termination reason |
| `sponsorship_status` | `ENUM` | DEFAULT `'unsponsored'` | Cached: `'sponsored'`, `'unsponsored'`, `'paused'`, `'ended'` |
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
- `sponsors (1)` → `sponsorships (N)`, `receipts (N)`.

---

### 14. `sponsorships`

**Purpose:** Time-bounded contract linking an independent `orphan` to an independent `sponsor`. Ending or pausing keeps both profiles intact and exposes uncovered historical gaps clearly.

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
| `start_date` | `DATE` | NOT NULL | Contract start date |
| `end_date` | `DATE` | NULLABLE | End date (`NULL` = active) |
| `status` | `ENUM` | DEFAULT `'active'` | `'active'`, `'paused'`, `'ended'` |
| `end_reason` | `TEXT` | NULLABLE | Pause/end reason |
| `overlap_override_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | Approver for exceptional overlap |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Creating user |
| `notes` | `TEXT` | NULLABLE | Notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |
| `updated_at` | `TIMESTAMP` | — | Updated timestamp |

**Indexes:** `INDEX (orphan_id, status, start_date, end_date)`, `INDEX (sponsor_id, status)`

**Relations:**
- `sponsorships (N)` → `orphans (1)`, `sponsors (1)`, `age_brackets (1)`, `sponsorship_rates (1)`, `users (1)` (`created_by`, `overlap_override_by`).
- `sponsorships (1)` → `receipt_items (N)`, `alerts (N)`.

---

### 15. `receipts`

**Purpose:** Official collection receipt header issued when funds are **actually received** from a sponsor. Supports multi-orphan/multi-month payments and is immutable once posted (corrections use reversals).

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique receipt ID |
| `receipt_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | Printable receipt number |
| `sponsor_id` | `BIGINT UNSIGNED` | FK → `sponsors.id`, RESTRICT | Paying sponsor |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT | Payment method |
| `payment_date` | `DATE` | NOT NULL | Actual collection date |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL | Total collected (`SUM(receipt_items.total_amount)`) |
| `orphan_share_total` | `DECIMAL(12,2)` | NOT NULL | Total restricted to orphans |
| `association_share_total` | `DECIMAL(12,2)` | NOT NULL | Total allocated to association |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_receipt_id` | `BIGINT UNSIGNED` | FK → `receipts.id`, RESTRICT, NULLABLE | Self-reference to original receipt on reversal |
| `reversal_reason` | `TEXT` | NULLABLE | Mandatory reversal reason |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Posting cashier |
| `notes` | `TEXT` | NULLABLE | Receipt notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Relations:**
- `receipts (N)` → `sponsors (1)`, `payment_methods (1)`, `users (1)`.
- `receipts (1)` → `receipt_items (N)`.
- `receipts (1)` → `receipts (0..1)` self-reference via `reversed_receipt_id`.

---

### 16. `receipt_items`

**Purpose:** Line-by-line distribution of a receipt across individual orphans and months. Enforces the double-collection guard so no orphan-month can be collected twice across active receipts.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique item ID |
| `receipt_id` | `BIGINT UNSIGNED` | FK → `receipts.id`, RESTRICT | Parent receipt |
| `sponsorship_id` | `BIGINT UNSIGNED` | FK → `sponsorships.id`, RESTRICT | Related sponsorship |
| `orphan_id` | `BIGINT UNSIGNED` | FK → `orphans.id`, RESTRICT | Benefiting orphan |
| `sponsorship_rate_id` | `BIGINT UNSIGNED` | FK → `sponsorship_rates.id`, RESTRICT | Applied rate snapshot |
| `billing_year` | `SMALLINT UNSIGNED` | NOT NULL | Covered year |
| `billing_month` | `TINYINT UNSIGNED` | NOT NULL | Covered month (`1..12`) |
| `is_retroactive` | `BOOLEAN` | DEFAULT `false` | True when covering an unpaid past period |
| `total_amount` | `DECIMAL(12,2)` | NOT NULL | Full orphan-month amount |
| `orphan_share` | `DECIMAL(12,2)` | NOT NULL | Orphan-restricted portion |
| `association_share` | `DECIMAL(12,2)` | NOT NULL | Association portion |
| `is_active` | `BOOLEAN` | DEFAULT `true` | Flipped to `false` on receipt reversal |
| `active_collection_key` | `TINYINT` | STORED GENERATED (`IF(is_active = 1, 1, NULL)`) | DB-level guard preventing double-collection of an active orphan-month |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Constraints:** `UNIQUE (orphan_id, billing_year, billing_month, active_collection_key)` (guarantees DB-level uniqueness for active rows while permitting re-collection after reversal).
**Indexes:** `INDEX (receipt_id)`, `INDEX (sponsorship_id)`, `INDEX (orphan_id, billing_year, billing_month, is_active)`

**Relations:**
- `receipt_items (N)` → `receipts (1)`, `sponsorships (1)`, `orphans (1)`, `sponsorship_rates (1)`.
- `receipt_items (1)` → `disbursement_items (N)`.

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

**Purpose:** Records actual association expense payments by category and financial month. Multiple partial payments aggregate cleanly under one category/month (including aggregate salaries—zero individual employee records).

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique expense ID |
| `voucher_number` | `VARCHAR(50)` | UNIQUE, NOT NULL | Paper voucher reference |
| `expense_category_id` | `BIGINT UNSIGNED` | FK → `expense_categories.id`, RESTRICT | Expense category |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT | Payment method |
| `billing_year` | `SMALLINT UNSIGNED` | NOT NULL | Financial period year |
| `billing_month` | `TINYINT UNSIGNED` | NOT NULL | Financial period month (`1..12`) |
| `payment_date` | `DATE` | NOT NULL | Actual payment date (independent of billing month) |
| `amount` | `DECIMAL(12,2)` | NOT NULL | Paid amount |
| `is_overrun` | `BOOLEAN` | DEFAULT `false` | Exceeded monthly allocation |
| `overrun_approved_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT, NULLABLE | Overrun approver |
| `status` | `ENUM` | DEFAULT `'posted'` | `'posted'`, `'reversed'` |
| `reversed_expense_id` | `BIGINT UNSIGNED` | FK → `association_expenses.id`, RESTRICT, NULLABLE | Original expense on reversal |
| `reversal_reason` | `TEXT` | NULLABLE | Mandatory reversal reason |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Recording user |
| `notes` | `TEXT` | NULLABLE | Notes |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Relations:**
- `association_expenses (N)` → `expense_categories (1)`, `payment_methods (1)`, `users (1)` (`created_by`, `overrun_approved_by`).
- `association_expenses (1)` → `association_expenses (0..1)` self-reference via `reversed_expense_id`.

---

### 20. `treasury_transactions`

**Purpose:** Append-only cash ledger storing **only actual cash movements**. Explicit `fund_bucket` guarantees hard isolation between `orphan_restricted` funds and `association_general` funds.

| Field | Type | Constraints | Description |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, AUTO_INCREMENT | Unique entry ID |
| `direction` | `ENUM` | NOT NULL | `'in'`, `'out'` |
| `fund_bucket` | `ENUM` | NOT NULL | `'orphan_restricted'`, `'association_general'` |
| `transaction_type` | `ENUM` | NOT NULL | `'receipt'`, `'receipt_reversal'`, `'disbursement'`, `'disbursement_reversal'`, `'expense'`, `'expense_reversal'`, `'surplus_transfer'`, `'adjustment'` |
| `reference_type` | `VARCHAR(60)` | NOT NULL | Source entity name |
| `reference_id` | `BIGINT UNSIGNED` | NOT NULL | Source entity ID |
| `payment_method_id` | `BIGINT UNSIGNED` | FK → `payment_methods.id`, RESTRICT | Payment method |
| `amount` | `DECIMAL(12,2)` | NOT NULL | Positive movement amount |
| `transaction_date` | `DATE` | NOT NULL | Actual cash movement date |
| `billing_year` | `SMALLINT UNSIGNED` | NULLABLE | Related year |
| `billing_month` | `TINYINT UNSIGNED` | NULLABLE | Related month |
| `created_by` | `BIGINT UNSIGNED` | FK → `users.id`, RESTRICT | Acting user |
| `notes` | `TEXT` | NULLABLE | Context note |
| `created_at` | `TIMESTAMP` | — | Created timestamp |

**Relations:**
- `treasury_transactions (N)` → `payment_methods (1)`, `users (1)`.
- Polymorphic reference to `receipts`, `disbursements`, or `association_expenses` via `(reference_type, reference_id)`.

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

**Purpose:** Actionable system alerts for upcoming age-bracket transitions, sponsorship end rules, overdue payments, and monthly budget overruns.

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
