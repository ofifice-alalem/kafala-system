# PROJECT.md — Orphan Sponsorship System (`منظومة كفالة الأيتام`)

## Identity

- **Name:** Orphan Sponsorship Management System (`منظومة كفالة الأيتام`)
- **Status:** `IN_PROGRESS` (`phase_00`, `phase_01`, `phase_02` [+ `AMENDMENT-2027-01`], `phase_03` [+ `AMENDMENT-2027-02`], `phase_04`, and `phase_05` `DONE`; `phase_06` `APPROVED`; `phase_07` `DRAFT`)
- **Summary:** A web-based charitable association system managing the complete orphan sponsorship lifecycle: families, independent orphan profiles, historical guardians, sponsors with independent unallocated financial accounts, sponsorship contracts (active/ended, strictly one active sponsor per orphan), effective-dated age-bracket rates, cash deposits & printable receipts, explicit allocations to orphan entitlements & full calendar billing months, disbursements to verified guardians, aggregate association expenses & three-bucket treasury ledger, in-kind aid disbursements, reporting, granular RBAC, and immutable audit logging.

## Roles / Users

| Role | Code | Responsibility |
|---|---|---|
| System Administrator | `system_admin` | Users, roles, permissions, global settings, audit review |
| Orphan & Family Registrar | `orphan_registrar` | Families, orphans, guardians, profile updates & benefit termination |
| Sponsorship Coordinator | `sponsorship_coordinator` | Sponsorship creation (explicit first billing month), ending, uncovered-gap visibility, age alerts |
| Collection / Cashier Officer | `cashier` | Sponsor cash deposits, receipt printing, explicit allocations, and reversals (if granted permissions) |
| Disbursement Officer | `disbursement_officer` | Orphan payouts to verified current guardians, signature/thumbprint receipts |
| Expenses Officer | `expenses_officer` | General expense categories, actual association expense recording & monthly/annual expense reports |
| In-Kind Aid Officer | `aid_officer` | In-kind aid disbursement records (no warehouse stock in v1) |
| Management & Auditor | `management_auditor` | Dashboards, reports, read-only review, approvals/corrections per policy |

## Core Scope

### In Scope (v1)
- Families, independent orphan profiles, historical guardians, and rich search.
- Independent sponsor profiles with **independent sponsor unallocated financial accounts** and append-only account ledgers.
- Sponsorship lifecycle with **two states only (`active`, `ended`)**, **strictly one active sponsor per orphan**, full history, explicit first billing month selection (full calendar months, no proration), and uncovered-month visibility (no sponsor debts).
- Configurable, effective-dated age brackets and sponsorship values with allocation breakdown (orphan net vs. association categories), resolved by billing month.
- **Two-step financial workflow:** (1) actual cash deposit receipts into `sponsor_unallocated` (printable, server-numbered, non-destructive Unallocate-First reversals), and (2) explicit internal allocation to eligible orphans and billing months creating orphan entitlements without double-counting cash.
- Explicit sponsor residual balance dispositions after sponsorship termination: **refund**, **explicit donation to association**, or **pending** (zero silent forfeiture or automatic donation).
- Separate tracking of **sponsor unallocated balance**, **allocated orphan entitlement** (disbursed vs. undistributed), and **actual treasury cash** across three buckets (`sponsor_unallocated`, `orphan_restricted`, `association_general`).
- Disbursements strictly to the verified current guardian (or authorized exception with mandatory note) with on-demand printable receipt containing numeric amounts and a blank signature/thumbprint box (no disbursement attachments; orphan stamp/thumbprint image remains exclusively in the orphan profile).
- General reusable expense categories, independent actual association expense recording (preserving financial period, actual payment date, and recording timestamp; aggregate salaries with zero individual employee payroll), and simple monthly/annual expense reports.
- In-kind aid **disbursements only** (no warehouse inventory management in v1).
- Dashboards, reports, printing, PDF/Excel export, granular permission-based RBAC, immutable audit logs, and backup awareness.

### Out of Scope (v1)
- Individual employee HR records or per-employee payroll management.
- Association monthly/annual budgets, category spending allocations/limits, budget overrun approval workflows, and partial-payment expense linking (excluded from Phase 05 v1 — Amendment `2027-01-02`).
- Warehouse inventory tracking for in-kind donations.
- Third-party payer accounts or workflows (physical delivery by another person is recorded under the registered sponsor).
- Sponsorship pause/resume workflows, sponsor receivables/debt accounting, automatic monthly entitlement generation, automatic allocation of residual deposits, partial allocation reversals, and partial deposit reversals.
- General fundraising campaigns, school/clothing sub-programs, social visit workflows, and external sponsor portal (deferred to future releases).

## Technology Choices

- **Backend / Server:** Laravel (Inertia.js controllers, session auth, policy-based RBAC, transactional integrity, migrations, FormRequest validation, BCMath exact decimal arithmetic)
- **Frontend / UI:** React + TypeScript via **Inertia.js** consuming the company **MIRAGE `DESIGN_SYSTEM/PACKAGES/REACT/`** package
- **Database / Storage:** MySQL / MariaDB (InnoDB, transactional, exact `DECIMAL(12,2)` money columns, foreign-key constraints) + private local storage for orphan profile files (no disbursement receipt attachments)
- **Integration Style:** Unified monolith (**Laravel + Inertia.js + React**)
- **Use `API_CONTRACT.md`?:** `NO` (`NOT APPLICABLE` — Inertia props replace a decoupled REST API)

## Pending Association Policy Items (Non-Blocking for Amended Core Model)

1. Final age brackets and monthly sponsorship amounts (configurable in admin UI).
2. End-of-sponsorship policy for boys (age 18) vs. girls (marriage/employment/independence) and exceptions.
3. Lead time for age-transition alerts (configurable per age bracket, default 3 months prior).
4. Exact split between orphan net share and association categories (optional future `sponsorship_rate_items` breakdown; not required by Phase 05 v1).
5. ~~Approval threshold/role for budget-category overruns (Phase 05).~~ *(SUPERSEDED — excluded from Phase 05 v1 per Amendment `2027-01-02`.)*
6. Required verification documents when disbursing to guardians (Phase 04).
7. Policy for carrying forward or reallocating association surplus (deferred beyond Phase 05 v1).
8. Backup cadence and document retention periods.

## Links & Key References

- Business Rules: `PROJECT/BUSINESS_RULES.md`
- Architecture: `PROJECT/ARCHITECTURE.md`
- Database Schema: `PROJECT/DATABASE.md`
- API Contract: `PROJECT/API_CONTRACT.md` (`NOT APPLICABLE` — Inertia.js)
- Roadmap: `PROJECT/ROADMAP.md`
- Source Functional Spec: `الوثيقة_المرجعية_الشاملة_منظومة_كفالة_الأيتام.md`
