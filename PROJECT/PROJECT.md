# PROJECT.md — Orphan Sponsorship System (`منظومة كفالة الأيتام`)

## Identity

- **Name:** Orphan Sponsorship Management System (`منظومة كفالة الأيتام`)
- **Status:** `DISCOVERY` (documentation finalized, awaiting association policy approvals and `phase_00` execution approval)
- **Summary:** A web-based charitable association system managing the complete orphan sponsorship lifecycle: families, independent orphan profiles, historical guardians, sponsors, sponsorship contracts, effective-dated age-bracket rates, sponsor collections & receipts, orphan entitlements & disbursements, aggregate association expenses & treasury ledger, in-kind aid disbursements, reporting, permissions, and audit logging.

## Roles / Users

| Role | Code | Responsibility |
|---|---|---|
| System Administrator | `system_admin` | Users, roles, permissions, global settings, audit review |
| Orphan & Family Registrar | `orphan_registrar` | Families, orphans, guardians, profile updates & benefit termination |
| Sponsorship Coordinator | `sponsorship_coordinator` | Sponsorship creation, suspension, ending, historical gaps, age alerts |
| Collection / Cashier Officer | `cashier` | Sponsor receipts, payment recording, receipt printing & reversals (if permitted) |
| Disbursement Officer | `disbursement_officer` | Orphan payouts to verified current guardians, signature/thumbprint receipts |
| Expenses Officer | `expenses_officer` | Expense categories, monthly allocations, aggregate expense payments |
| In-Kind Aid Officer | `aid_officer` | In-kind aid disbursement records (no warehouse stock in v1) |
| Management & Auditor | `management_auditor` | Dashboards, reports, read-only review, approvals/corrections per policy |

## Core Scope

### In Scope (v1)
- Families, independent orphan profiles, historical guardians, and rich search.
- Independent sponsor profiles supporting one-to-many orphan sponsorships.
- Sponsorship lifecycle with full history, gap tracking, and optional past-month coverage guards.
- Configurable, effective-dated age brackets and sponsorship values with allocation breakdown (orphan net vs. association categories).
- Actual collection receipts (multi-orphan / multi-month) with formal printable receipts and non-destructive reversals.
- Separate tracking of **due**, **collected**, **disbursed**, and **collected-not-yet-disbursed** orphan balances.
- Disbursements strictly to the verified current guardian with printable signature/thumbprint receipt and scanned attachment upload.
- Association expense categories, monthly allocations, and aggregate expense payments (**including aggregate salaries with zero individual employee payroll**).
- Treasury ledger strictly separating **orphan-restricted funds** from **association-available funds**, plus surplus/deficit reporting.
- In-kind aid **disbursements only** (no warehouse inventory management in v1).
- Dashboards, reports, printing, PDF/Excel export, granular RBAC, immutable audit logs, and backup awareness.

### Out of Scope (v1)
- Individual employee HR records or per-employee payroll management.
- Warehouse inventory tracking for in-kind donations.
- General donations, fundraising campaigns, school/clothing sub-programs, social visit workflows, and external sponsor portal (deferred to future releases).

## Technology Choices

- **Backend / Server:** Laravel (Inertia.js controllers, session auth, policy-based RBAC, transactional integrity, migrations, FormRequest validation)
- **Frontend / UI:** React + TypeScript via **Inertia.js** consuming the company **MIRAGE `DESIGN_SYSTEM/PACKAGES/REACT/`** package
- **Database / Storage:** MySQL / MariaDB (InnoDB, transactional, exact `DECIMAL` money columns, foreign-key constraints) + private local/object storage for scanned receipt attachments
- **Integration Style:** Unified monolith (**Laravel + Inertia.js + React**)
- **Use `API_CONTRACT.md`?:** `NO` (`NOT APPLICABLE` — Inertia props replace a decoupled REST API)

## Pending Association Approvals (Before Locking v1 Policy Values)

1. Final age brackets and monthly sponsorship amounts.
2. End-of-sponsorship policy for boys (age 18) vs. girls (marriage/employment/independence) and exceptions.
3. Lead time for age-transition alerts (e.g., 3 months prior).
4. Exact split between orphan net share and association categories (deducted on collection vs. internal allocation).
5. Policy on covering un-sponsored past months when starting a new sponsorship.
6. Approval threshold/role for budget-category overruns.
7. Approval roles for receipt/disbursement posting, correction, and reversal.
8. Required verification documents when disbursing to guardians.
9. Policy for carrying forward or reallocating association surplus.
10. Backup cadence and document retention periods.

## Links & Key References

- Business Rules: `PROJECT/BUSINESS_RULES.md`
- Architecture: `PROJECT/ARCHITECTURE.md`
- Database Schema: `PROJECT/DATABASE.md`
- API Contract: `PROJECT/API_CONTRACT.md` (`NOT APPLICABLE` — Inertia.js)
- Roadmap: `PROJECT/ROADMAP.md`
- Source Functional Spec: `الوثيقة_المرجعية_الشاملة_منظومة_كفالة_الأيتام.md`
