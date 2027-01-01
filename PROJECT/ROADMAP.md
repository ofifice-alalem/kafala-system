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

| Phase | Folder | Objective | Tables Introduced / Amended | Depends On | Status |
|---|---|---|---|---|---|
| Phase 00 | `phases/phase_00_foundation/` | Laravel + Inertia.js + React bootstrap, **all 25 base migrations (`DATABASE.md` 1–25)**, MIRAGE UI shell, session auth, RBAC, audit logs, settings | **All 25 base tables migrated upfront** (+ core seeders) | — | `DONE` |
| Phase 01 | `phases/phase_01_families_orphans/` | Families, independent orphans, historical guardians, rich search, benefit termination | `families`, `orphans`, `guardians` (+ `S7` forward migration) | `phase_00` | `DONE` |
| Phase 02 | `phases/phase_02_sponsors_sponsorships/` | Sponsors, age brackets, effective-dated rates, sponsorships, age alerts *(+ **Post-Closeout Amendment `AMENDMENT-2027-01` — DONE & VERIFIED**: one-active-sponsor guard, removed pause/resume & `sponsorships.override`, explicit start billing month, business timezone, legacy completion)* | `age_brackets`, `sponsorship_rates`, `sponsors`, `sponsorships`, `alerts` *(+ `2027_01_01_000001` forward migration)* | `phase_01` | `DONE` *(`AMENDMENT-2027-01` verified)* |
| Phase 03 | `phases/phase_03_collections_receipts/` | Independent sponsor accounts & ledger, cash deposits & printable receipts, explicit billing-month allocation & historical rates, Unallocate-First reversals, residual balance dispositions (`refund`/`donation`/`pending`), 3-bucket treasury inflows/transfers | Forward amendments to `receipts`, `receipt_items`, `treasury_transactions` + new tables `sponsor_account_transactions`, `sponsorship_allocations`, `sponsor_balance_dispositions` | `phase_02` + `AMENDMENT-2027-01` | `DONE` *(closed `2027-01-01`, `872d748`, incl. `AMENDMENT-2027-02`)* |
| Phase 04 | `phases/phase_04_entitlements_disbursements/` | Allocated orphan entitlements vs. disbursed/restricted balance, atomic FIFO guardian payouts, on-demand printable signature/thumbprint receipt (no disbursement attachments), reversals | `disbursements`, `disbursement_items` (+ `UNIQUE (reversed_disbursement_id)` forward migration) | `phase_03` | `DONE` *(closed `2027-01-01`, `e3a3655`)* |
| Phase 05 | `phases/phase_05_expenses_treasury/` | Expense categories, monthly allocations, aggregate expenses/salaries, overruns, surplus & 3-bucket treasury isolation | `expense_categories`, `expense_category_allocations`, `association_expenses` | `phase_03` | `DRAFT` |
| Phase 06 | `phases/phase_06_in_kind_aid/` | In-kind aid types & disbursement records linked to families/orphans (no inventory) | `in_kind_aid_types`, `in_kind_aid_disbursements` | `phase_01` | `DRAFT` |
| Phase 07 | `phases/phase_07_dashboards_reports/` | Executive monthly dashboard, sponsor/account/allocation/uncovered-month/orphan/expense/aid reports, PDF/Excel exports | — (read/report layer) | `phase_04`, `phase_05`, `phase_06` | `DRAFT` |

> **Migration Strategy:** All **25 base tables** defined in `DATABASE.md` (`1`–`25`) were migrated upfront during `phase_00` (`S2`). Historical migrations are **never edited or recreated**. All subsequent schema adjustments (including Phase 02 `AMENDMENT-2027-01` and Phase 03 tables `26`–`28` + amendments) use targeted **forward migrations only**.

> **Dependency Note:** **Phase 02 Post-Closeout Corrective Amendment (`AMENDMENT-2027-01`)** (`P2-CORR-1`–`P2-CORR-3`) is now **completed and independently verified** (`ff631b8`); `phase_03_collections_receipts` is unblocked for specification approval and `S1` execution. Independent phases (`phase_04`/`phase_05` after `phase_03`, or `phase_06` after `phase_01`) may proceed in parallel only when file ownership and schema changes do not conflict.

## Change Log

- `2026-12-30` — Initial v1 roadmap created from `الوثيقة_المرجعية_الشاملة_منظومة_كفالة_الأيتام.md`.
- `2026-12-31` — Synced `phase_00_foundation` to `DONE` (verified `S1`–`S7`, `AC1`–`AC5`) and `phase_01_families_orphans` to `APPROVED`.
- `2026-12-31` — Added and executed `phase_01_families_orphans` `S7` moving `orphan_type` from `orphans` to `families` as the single source of truth.
- `2026-12-31` — Closed `phase_01_families_orphans` as `DONE` (`S1`–`S7`, `AC1`–`AC6`, commits `4fc6739` and `7d2a24b`, `RECOVERY REVIEW PASS`).
- `2026-12-31` — Approved `phase_02_sponsors_sponsorships` specification (`APPROVED`, commit `085d2d8`).
- `2027-01-01` — Closed `phase_02_sponsors_sponsorships` as `DONE` (`S1`–`S5`, `AC1`–`AC6`, final independent `REVIEW` = `PASS WITH DOCUMENTED MINOR FINDINGS` on commit `14bb9d1`; closeout commit `52720ff`).
- `2027-01-01` — Review-fix commit `8fc91ef` resolved decimal float cast (`SponsorshipRateService`), `AlertGenerationService` loop query, and Phase 00/01 minor/medium defects (84/84 PHPUnit, 33/33 Vitest).
- `2027-01-01` — **Formal Business Model Amendment (`AMENDMENT-2027-01`):** Documentation-only update incorporating independent sponsor accounts, two-step deposit/allocation model, 3-bucket treasury, residual balance dispositions, Unallocate-First reversals, one-active-sponsor invariant, and removal of pause/resume lifecycle. Added Phase 02 post-closeout corrective prerequisite (**PENDING IMPLEMENTATION**) and redesigned `phase_03_collections_receipts` (`S1–S6`, `DRAFT`).
- `2027-01-01` — **Documentation-Only RECOVERY (`32e008c` follow-up):** Resolved all review findings (`C-1` pending balance reservation via shared `SponsorAccountBalance`, `C-2` `transfer_group_id` & per-leg uniqueness on `treasury_transactions`, `M-1`–`M-7` canonical ledger references, `receipt_items` XOR + safe SQLite rebuild, reversal self-reference & sum checks, `M-4` open policy questions & historical age reference date, Phase 04 `S2` wording, full `PROJECT_ar/` parity, linear Phase 03 `S1→S6` dependencies + `Expected files`/`Verification`, and `m-2`–`m-7`).
- `2027-01-01` — **Documentation-Only RECOVERY (`M-4` Finalization & `NM-1`):** Incorporated owner-approved `D1`–`D4` billing policies (`benefit_start_date` minimum first billing month, no future-month allocation, immediate `'sponsored'` status on active creation, `YYYY-MM-01` age reference date) and `NM-1` (`pending` disposition execution transitions `disposition_type` to `'refund'` or `'donation'`). `phase_03` remains `DRAFT` pending owner approval and Phase 02 `AMENDMENT-2027-01` execution.
- `2027-01-01` — **Closed `AMENDMENT-2027-01` (`DONE & VERIFIED`):** Completed and independently reviewed `P2-CORR-1` (`27e02ff`), `P2-CORR-2` (`eb7c2f6`), and `P2-CORR-3` (`ff631b8`) (`94/94` PHPUnit / `1154 assertions`, `0` TS errors, `12/12` / `33/33` Vitest, `npm run build` passed, `NO_RAW_HEX`). `phase_03_collections_receipts` remains `DRAFT` and is now unblocked for approval and execution.
- `2027-01-01` — **Approved `phase_03_collections_receipts` specification (`APPROVED`, `53c769d`):** Following independent pre-approval `REVIEW = PASS` (`0 Critical / 0 Major / 0 Minor`) on `53c769d`, recorded owner approval transitioning Phase 03 from `DRAFT` to `APPROVED` (`S1`–`S6` not yet started).
- `2027-01-01` — **Opened `AMENDMENT-2027-02` (DRAFT, documentation only):** Owner-approved future-month allocation (no cap, supersedes `D2`), price-rise shortfall (not covered until topped up; operational indicator) and price-drop surplus (stays with orphan as charity). Adds `receipt_items.line_kind`/`base_item_id` design and slices `AM2-S1`–`AM2-S3` (none started). Phase 03 cannot close before they are verified. See Phase 03 SPEC §9.
- `2027-01-01` — **Closed `phase_03_collections_receipts` (`DONE — VERIFIED`, `872d748`):** Completed and independently reviewed `S1` (`313af5c`+`ba852b5`), `S2` (`40aca01`), `S3` (`682e270`), `S4` (`08d4e36`), `S5` (`e32f27b`), `S6` (`a03b52f`, `d3c9bd2`, `872d748`), and `AMENDMENT-2027-02` (`AM2-S1`–`AM2-S3`, `a13e2b0`–`4a9dbf9`, `872d748`). Verdict: **`PASS WITH MINOR NOTES`** (`0 Critical / 0 Major / 1 Minor [m-2 accepted v1 limitation]`). Evidence: `121/121` PHPUnit (`1596 assertions`), `0` TS errors, `15/15` / `39/39` Vitest, `npm run build` passed, `NO_RAW_HEX`, `0` Phase 03 `DELETE` routes, MariaDB `[7] Ran`. Phase 04 prerequisite is now **MET**.
- `2027-01-01` — **Closed `phase_04_entitlements_disbursements` (`DONE — VERIFIED`, `e3a3655`):** Owner-approved simplification (`25de9e9`) removed disbursement attachments from Phase 04 scope (orphan stamp/thumbprint remains exclusively in the orphan profile; printable receipts generated on demand with numeric amounts only and a blank signature/thumbprint box). Completed and independently reviewed `S1` (`f8becf6`, `PASS`, MariaDB `up → down → up` `[8] Ran`), `S2` (`e0167ea`, `PASS WITH MINOR NOTES`, `m-1` closed in `S4`), `S3` (`ef4a4d7`, `PASS`), and `S4` (`f532e4f`, `PASS WITH MINOR NOTES`, `0 Critical / 0 Major / 2 Minor [m-1, m-2]`). Evidence: `133/133` PHPUnit (`1914 assertions`), `0` TS errors, `17/17` / `43/43` Vitest, `npm run build` passed, `NO_RAW_HEX=OK`, `0` Phase 04 `DELETE` routes, `0` attachment routes.
