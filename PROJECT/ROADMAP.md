# ROADMAP.md — Execution Roadmap (`منظومة كفالة الأيتام`)

Single overview of all v1 execution phases, dependencies, and status. **No phase starts execution until its `SPEC.md` is explicitly marked `APPROVED`.**

## Status Legend

- `PENDING` — Not started
- `DRAFT` — Spec drafted, awaiting review/approval
- `APPROVED` — Spec approved and ready to execute
- `IN_PROGRESS` — Currently being implemented
- `IN_REVIEW` — Implemented, awaiting review/verification
- `DONE` — Verified and completed
- `BLOCKED` — Waiting on a dependency or policy decision

## Phases

| Phase | Folder | Objective | Tables Introduced | Depends On | Status |
|---|---|---|---|---|---|
| Phase 00 | `phases/phase_00_foundation/` | Laravel + Inertia.js + React bootstrap, **all 25 migrations (`DATABASE.md` 1–25)**, MIRAGE UI shell, session auth, RBAC, audit logs, settings | **All 25 tables migrated upfront** (+ core seeders) | — | `DONE` |
| Phase 01 | `phases/phase_01_families_orphans/` | Families, independent orphans, historical guardians, rich search, benefit termination | `families`, `orphans`, `guardians` | `phase_00` | `DONE` |
| Phase 02 | `phases/phase_02_sponsors_sponsorships/` | Sponsors, age brackets, effective-dated rates, sponsorships, overlap guards, age alerts | `age_brackets`, `sponsorship_rates`, `sponsorship_rate_items`, `sponsors`, `sponsorships`, `alerts` | `phase_01` | `DONE` |
| Phase 03 | `phases/phase_03_collections_receipts/` | Multi-orphan/multi-month collection receipts, duplicate-month guard, printing, reversals | `receipts`, `receipt_items`, `treasury_transactions` (inflows) | `phase_02` | `DRAFT` |
| Phase 04 | `phases/phase_04_entitlements_disbursements/` | 3-metric separation, guardian payouts, printable signature/thumbprint receipt, private attachments, reversals | `disbursements`, `disbursement_items`, `attachments` | `phase_03` | `DRAFT` |
| Phase 05 | `phases/phase_05_expenses_treasury/` | Expense categories, monthly allocations, aggregate expenses/salaries, overruns, surplus & treasury isolation | `expense_categories`, `expense_category_allocations`, `association_expenses` | `phase_03` | `DRAFT` |
| Phase 06 | `phases/phase_06_in_kind_aid/` | In-kind aid types & disbursement records linked to families/orphans (no inventory) | `in_kind_aid_types`, `in_kind_aid_disbursements` | `phase_01` | `DRAFT` |
| Phase 07 | `phases/phase_07_dashboards_reports/` | Executive monthly dashboard, sponsor/orphan/collection/expense/aid reports, PDF/Excel exports | — (read/report layer) | `phase_04`, `phase_05`, `phase_06` | `DRAFT` |

> **Migration Strategy:** All **25 database tables** defined in `DATABASE.md` (`1`–`25`) are migrated upfront in strict topological FK order during **`phase_00` (`S2`)** before feature phases begin. Subsequent phases implement domain logic, UI, and tests against the already-migrated schema—no deferred/temporary foreign keys are needed.

> **Dependency Note:** This Roadmap defines **dependency constraints, not a rigid sequential order**. Execute independent phases or work units in parallel only when their file ownership, schema changes, and contracts do not conflict (for example, `phase_04` and `phase_05` after `phase_03`, or `phase_06` after `phase_01`). Consolidated treasury reconciliation reports are finalized in `phase_07` once all upstream phases are `DONE`.

## Change Log

- `2026-12-30` — Initial v1 roadmap created from `الوثيقة_المرجعية_الشاملة_منظومة_كفالة_الأيتام.md`.
- `2026-12-31` — Synced `phase_00_foundation` to `DONE` (verified `S1`–`S7`, `AC1`–`AC5`) and `phase_01_families_orphans` to `APPROVED`.
- `2026-12-31` — Added and executed `phase_01_families_orphans` `S7` moving `orphan_type` from `orphans` to `families` as the single source of truth (paternal-lineage family definition).
- `2026-12-31` — Closed `phase_01_families_orphans` as `DONE` (`S1`–`S7`, `AC1`–`AC6`, commits `4fc6739` and `7d2a24b`, `RECOVERY REVIEW PASS`).
- `2026-12-31` — Approved `phase_02_sponsors_sponsorships` specification (`APPROVED`, final independent `REVIEW` = `PASS` on commit `085d2d8`, `0 Critical / 0 Major / 0 Minor`).
- `2027-01-01` — Closed `phase_02_sponsors_sponsorships` as `DONE` (`S1`–`S5`, `AC1`–`AC6`, final independent `REVIEW` = `PASS WITH DOCUMENTED MINOR FINDINGS` on commit `14bb9d1`, `0 Critical / 0 Major`; accepted minor findings and verification limitations preserved in Phase 02 `SPEC.md`).
