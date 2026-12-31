# ARCHITECTURE.md — Laravel + Inertia.js + React Architecture

Project-specific architecture following the **native conventions of a unified Laravel + Inertia.js + React monolith**. No separate REST API contract is required for v1.

---

## 1. Repository Layout (Actual Project Code)

*(Kept outside this documentation repo.)*

```text
orphan-sponsorship/
├── app/
│   ├── Http/
│   │   ├── Controllers/              # Inertia page & action controllers
│   │   ├── Middleware/               # HandleInertiaRequests (shared auth/flash/permissions)
│   │   └── Requests/                 # FormRequest server-side validation
│   ├── Models/                       # Eloquent models, casts, relationships
│   ├── Policies/                     # Role & permission authorization checks
│   ├── Services/                     # Transactional domain workflows (only where multi-step)
│   └── Support/                      # AuditLogger, ReceiptNumberGenerator, Date helpers
├── database/
│   ├── migrations/                   # Ordered migrations matching PROJECT/DATABASE.md
│   └── seeders/                      # Roles, payment methods, default settings
├── resources/
│   ├── css/                          # Imports MIRAGE tokens CSS
│   └── js/
│       ├── Components/               # Project-specific compositions using MIRAGE DESIGN_SYSTEM
│       ├── Layouts/                  # App shell wrapping DESIGN_SYSTEM AppLayout/Sidebar/Header
│       ├── Pages/                    # Inertia React pages (Auth, Dashboard, Families, Orphans, etc.)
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
| **Domain Services** | Atomic multi-table operations (`receipts` posting/reversal, `disbursements`, `sponsorships` overlap checks, `treasury_transactions`, `audit_logs`) | Eloquent Models inside DB transactions |
| **Models & Migrations** | Data persistence, constraints, unique indexes, casts (`decimal:2`) | Database layer |
| **Inertia React Pages** | Presentation, UX validation, print layouts, consuming MIRAGE `DESIGN_SYSTEM/PACKAGES/REACT/` | Inertia props, `router` / `useForm` helpers |

---

## 3. Key Technical Conventions

- **Authentication:** Standard Laravel session authentication with CSRF protection (rate-limited login). Authenticated user, role, permissions, and flash notifications are shared via `HandleInertiaRequests`.
- **Authorization (RBAC):** Server-side Policies + middleware checking granular permissions (`view`, `create`, `update`, `approve`, `reverse`, `print`, `export`) per module. Never rely on UI hiding alone.
- **Transactional Integrity:** All financial posting and reversal workflows (`receipts`, `disbursements`, `association_expenses`) execute inside a single `DB::transaction()` updating `treasury_transactions` and writing `audit_logs` atomically.
- **Immutability:** No delete route exists for posted financial records; corrections use explicit reversal `POST` routes preserving original records and linking compensating entries.
- **Money & Periods:** Use `DECIMAL(12,2)` in DB, exact decimal strings/calculations where precision matters, and explicit integer `(billing_year, billing_month)` pairs for financial periods.
- **Private Attachments:** Scanned receipts and IDs live in private storage (`storage/app/private/`) and are served strictly through authenticated, permission-checked download routes—never public URLs.
- **UI & Design System:** Before using any shared component, inspect its actual props and rules in `DESIGN_SYSTEM/DOCUMENTATION/COMPONENTS_CATALOG.md`, `DESIGN_SYSTEM/DOCUMENTATION/USAGE_GUIDELINES.md`, and `DESIGN_SYSTEM/PACKAGES/REACT/components/`. Reuse `AppLayout`, `Sidebar`, `Header`, `DataTable`, `Tabs`, `StatCard`, `ConnectedKpiBar`, `OpenKpiStrip`, `AnnualPaymentTimeline`, `SponsorLineTimeline`, `SponsorStemTimeline`, `DatePicker`, `Select`, `DropdownMenu`, `Avatar`, `Dialog`, `Drawer`, `Alert`, `ToastContainer`. Respect uniform `border-2` semantic alerts, quiet KPI numerals, and balanced 2-column Drawer footers.
- **Printable Receipts & Reports:** Dedicated print-friendly Inertia React views (`@media print`) for collection receipts, disbursement receipts (with signature/thumbprint box), and reports; PDF/Excel exports generated server-side and logged in `audit_logs`.

---

## 4. Architecture Decisions (ADR Log)

| ID | Date | Decision | Reason / Trade-off | Status |
|---|---|---|---|---|
| `ADR-01` | 2026-12-30 | Unified Laravel + Inertia.js + React monolith | Simpler auth/validation/routing than decoupled REST API while still reusing MIRAGE React components | `ACCEPTED` |
| `ADR-02` | 2026-12-30 | Append-only financial ledger with reversal routes | Preserves complete auditability and prevents silent edits/deletes of posted funds | `ACCEPTED` |
| `ADR-03` | 2026-12-30 | Explicit `fund_bucket` column on `treasury_transactions` | Guarantees hard separation of orphan-restricted funds vs. association-available funds | `ACCEPTED` |
| `ADR-04` | 2026-12-30 | Aggregate salaries only (no HR/payroll tables) | Matches scope of the association spec and avoids unnecessary complexity | `ACCEPTED` |
| `ADR-05` | 2026-12-30 | Effective-dated rates & monthly allocations | Allows changing policy amounts without corrupting historical months | `ACCEPTED` |
