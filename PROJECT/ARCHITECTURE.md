# ARCHITECTURE.md — Laravel + Inertia.js + React Architecture

Project-specific architecture following the **native conventions of a unified Laravel + Inertia.js + React monolith**. No separate REST API contract is required for v1.

---

## 1. Repository Layout (Actual Project Code)

```text
KAFALA_APP/
├── app/
│   ├── Http/
│   │   ├── Controllers/              # Inertia page & action controllers
│   │   ├── Middleware/               # HandleInertiaRequests (shared auth/flash/permissions)
│   │   └── Requests/                 # FormRequest server-side validation
│   ├── Models/                       # Eloquent models, casts, relationships
│   ├── Policies/                     # Permission-based authorization checks (never hardcoded roles)
│   ├── Services/                     # Transactional domain workflows (deposits, allocations, reversals, dispositions)
│   └── Support/                      # AuditLogger, ReceiptNumberGenerator, AllocationNumberGenerator, Date/Decimal helpers
├── database/
│   ├── migrations/                   # Ordered base migrations (1-25) + targeted forward migrations only
│   └── seeders/                      # Roles, payment methods, default settings
├── resources/
│   ├── css/                          # Imports MIRAGE tokens CSS
│   └── js/
│       ├── Components/               # Project-specific compositions using MIRAGE DESIGN_SYSTEM
│       ├── Layouts/                  # App shell wrapping DESIGN_SYSTEM AppLayout/Sidebar/Header
│       ├── Pages/                    # Inertia React pages (Auth, Dashboard, Families, Orphans, Sponsors, etc.)
│       └── app.tsx                   # Inertia + React entrypoint
├── routes/
│   └── web.php                       # Authenticated Inertia & action routes (CSRF protected)
├── storage/app/private/              # Private scanned receipts & attachments
└── tests/Feature/                    # Behavioral Inertia/HTTP & domain invariant tests
```

---

## 2. Logical Boundaries & Responsibilities

| Boundary | Responsibility | Allowed Dependencies |
|---|---|---|
| **Laravel Controllers / Requests** | Routing, session auth, FormRequest validation, Policy authorization, returning Inertia pages/redirects with flash messages | Domain Services & Models |
| **Domain Services** | Atomic multi-table operations (`SponsorDepositService`, `SponsorshipAllocationService`, `ReversalService`, `SponsorDispositionService`, `SponsorshipService`, `disbursements`, `treasury_transactions`, `audit_logs`) | Eloquent Models inside DB transactions |
| **Models & Migrations** | Data persistence, constraints, unique indexes, casts (`decimal:2`), append-only guards | Database layer |
| **Inertia React Pages** | Presentation, UX validation, print layouts, consuming MIRAGE `DESIGN_SYSTEM/PACKAGES/REACT/` | Inertia props, `router` / `useForm` helpers |

---

## 3. Key Technical Conventions

- **Authentication:** Standard Laravel session authentication with CSRF protection (rate-limited login). Authenticated user, role, permissions, and flash notifications are shared via `HandleInertiaRequests`.
- **Authorization (Dynamic Permission-Based RBAC):** Server-side Policies + middleware checking granular permissions (`families.*`, `orphans.*`, `guardians.*`, `age_brackets.*`, `rates.*`, `sponsors.*`, `sponsorships.*`, `receipts.*`, `allocations.*`, `sponsor_accounts.*`, `alerts.*`, etc.). Never hardcode operational permissions to role names; only `system_admin` manages roles and grants/revokes permissions. Never rely on UI hiding alone.
- **Transactional Integrity & Lock Ordering:** All financial posting and reversal workflows execute inside a single `DB::transaction()`. Consistent lock ordering prevents deadlocks and double-spending:
  1. Lock `sponsors` row (`lockForUpdate()`) **first** for any sponsor-balance operation (deposit, allocation, allocation reversal, deposit reversal, refund, donation).
  2. Lock relevant `orphans` rows in **ascending `id` order** for sponsorship creation and allocations.
  3. Lock target financial rows (`sponsorships`, `sponsorship_allocations`, `receipts`, `sponsor_balance_dispositions`).
- **Immutability & Append-Only Ledgers:** No delete route exists for posted financial records. `sponsor_account_transactions` and `treasury_transactions` are strictly append-only. Corrections use explicit reversal `POST` routes creating linked compensating records guarded by database `UNIQUE` constraints (`receipts.reversed_receipt_id`, `sponsorship_allocations.reversed_allocation_id`).
- **Three-Bucket Treasury, Transfer Grouping & Zero Double-Counting:** `treasury_transactions` separates `sponsor_unallocated`, `orphan_restricted`, and `association_general`, tags internal transfers with `is_internal_transfer = true` (`payment_method_id = NULL` allowed only for internal transfers), groups every multi-leg internal transfer under a UUID `transfer_group_id` (with `reversed_transfer_group_id` linking reversal groups to original groups), and enforces `UNIQUE (transaction_type, fund_bucket, direction, reference_type, reference_id)`. Actual cash totals sum non-internal cash flows; internal transfers (`allocation_transfer`, `allocation_reversal`, `sponsor_donation`, `surplus_transfer`) have zero net effect on total cash.
- **Pending Balance Reservation (`SponsorAccountBalance`):** All balance checks share one authoritative server-side contract inside `DB::transaction()` after `sponsors.lockForUpdate()`: `ledger_balance = SUM(credit) - SUM(debit)`, `pending_reserved = SUM(pending dispositions)`, `available_to_spend = ledger_balance - pending_reserved`. Reserved funds cannot be allocated, refunded, donated, or consumed by deposit reversal until explicitly executed or cancelled.
- **Money, Periods & Business Timezone (`R-MAJ-1`):** Use `DECIMAL(12,2)` in DB, BCMath exact string-based decimal calculations (`bcadd`, `bcsub`, `bccomp` — never PHP floats), and explicit integer `(billing_year, billing_month)` pairs for full calendar billing months (no daily proration). Keep `config('app.timezone') = 'UTC'` for UTC database timestamp storage, and introduce `config('app.business_timezone') = env('APP_TIMEZONE', 'Africa/Tripoli')` (with `APP_TIMEZONE=Africa/Tripoli` in `.env.example`, validated as a valid `DateTimeZone`) for all server-side current calendar-month checks—never browser/device timezone.
- **Private Attachments:** Scanned receipts and IDs live in private storage (`storage/app/private/`) and are served strictly through authenticated, permission-checked download routes—never public URLs.
- **UI & Design System:** Before using any shared component, inspect its actual props and rules in `DESIGN_SYSTEM/DOCUMENTATION/COMPONENTS_CATALOG.md`, `DESIGN_SYSTEM/DOCUMENTATION/USAGE_GUIDELINES.md`, and `DESIGN_SYSTEM/PACKAGES/REACT/components/`. Reuse `AppLayout`, `Sidebar`, `Header`, `DataTable`, `Tabs`, `StatCard`, `ConnectedKpiBar`, `OpenKpiStrip`, `AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`, `DatePicker`, `Select`, `DropdownMenu`, `Avatar`, `Dialog`, `Drawer`, `Alert`, `ToastContainer`.
- **Printable Receipts & Reports:** Dedicated print-friendly Inertia React views (`@media print`) for deposit receipts (Phase 03), disbursement receipts with signature/thumbprint box (Phase 04), and reports; PDF/Excel exports generated server-side and logged in `audit_logs`.

---

## 4. Architecture Decisions (ADR Log)

| ID | Date | Decision | Reason / Trade-off | Status |
|---|---|---|---|---|
| `ADR-01` | 2026-12-30 | Unified Laravel + Inertia.js + React monolith | Simpler auth/validation/routing than decoupled REST API while still reusing MIRAGE React components | `ACCEPTED` |
| `ADR-02` | 2026-12-30 | Append-only financial ledger with reversal routes | Preserves complete auditability and prevents silent edits/deletes of posted funds | `ACCEPTED` |
| `ADR-03` | 2026-12-30 | Explicit `fund_bucket` column on `treasury_transactions` | Extended on `2027-01-01` to **three** buckets (`sponsor_unallocated`, `orphan_restricted`, `association_general`) + `is_internal_transfer` flag to prevent double counting | `AMENDED` |
| `ADR-04` | 2026-12-30 | Aggregate salaries only (no HR/payroll tables) | Matches scope of the association spec and avoids unnecessary complexity | `ACCEPTED` |
| `ADR-05` | 2026-12-30 | Effective-dated sponsorship rates *(amended `2027-01-02`: monthly expense allocations excluded from Phase 05 v1)* | Allows changing sponsorship rate amounts without corrupting historical months while keeping Phase 05 as simple actual-expense recording | `AMENDED` |
| `ADR-06` | 2027-01-01 | Two-step sponsor account model (`receipts` deposit + `sponsorship_allocations` internal allocation) with append-only `sponsor_account_transactions` ledger | Separates cash receipt from orphan entitlement allocation; derives sponsor unallocated balance from ledger; supports residual balance disposition (`refund`/`donation`/`pending`); eliminates sponsor debts | `ACCEPTED` |
| `ADR-07` | 2027-01-01 | Reuse `receipt_items` for allocation entitlement lines (nullable `receipt_id`, added `allocation_id` + `sponsor_id`) | Preserves Phase 04 `disbursement_items.receipt_item_id` FK and existing `active_collection_key` UNIQUE guard without recreating tables | `ACCEPTED` |
| `ADR-08` | 2027-01-01 | Strict one-active-sponsor-per-orphan & active/ended-only lifecycle | Removes `paused`/`resumed` states and `sponsorships.override`; enforces `UNIQUE (orphan_id, active_sponsorship_key)` via forward migration (Phase 02 post-closeout correction) | `ACCEPTED` |
| `ADR-09` | 2027-01-01 | Unallocate-First reversal with separate `allocations.reverse` and `receipts.reverse` permissions | Prevents negative sponsor balances and blocks reversal of disbursed funds; `UNIQUE` self-reference prevents duplicate reversals | `ACCEPTED` |
