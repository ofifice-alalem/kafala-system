# EXECUTE.md — Phase Implementation Workflow

Use this workflow to implement an approved phase defined in `PROJECT/phases/<phase>/SPEC.md`.

## Objective

Deliver the exact scope of `SPEC.md` cleanly, with minimal risk, aligned with project architecture, and backed by actual verification evidence.

## Required Context

- `FRAMEWORK/AI_RULES.md`
- `FRAMEWORK/CORE/ENGINEERING.md`
- `FRAMEWORK/CORE/DATA_AND_SECURITY.md`
- `FRAMEWORK/CORE/TESTING_AND_DOCS.md`
- `PROJECT/phases/<phase>/SPEC.md`
- `PROJECT/ARCHITECTURE.md` and `PROJECT/DATABASE.md`
- `PROJECT/API_CONTRACT.md` (if decoupled)
- Relevant `DESIGN_SYSTEM/` docs/components (if the phase includes UI work)

## Procedure

1. **Validate readiness & approval gate:** Confirm `SPEC.md` status is `APPROVED`, unambiguous, boundaries (`Do Not Modify`) are clear, and all prerequisites are complete. If a blocker or contradiction exists, **stop and report it** before editing code.
2. **Inspect target areas:** Read the exact files and modules that will be modified. Identify existing helpers, patterns, and components to reuse.
3. **Implement incrementally in small vertical slices:**
   - Never dump a whole large phase in one unverified batch. If `SPEC.md` defines `Execution Slices`, complete and verify **one slice at a time** (mark `[x]` as each passes), keeping each slice cohesive and aligned with `FRAMEWORK/CORE/ENGINEERING.md` and `FRAMEWORK/CORE/DATA_AND_SECURITY.md`.
   - Implement in the dependency order defined by the approved `SPEC.md`. Backend, frontend, and tests may be developed together when appropriate, but shared UI foundations and contracts must be established before dependent features.
   - Enforce validation, authorization, and error handling at the proper boundaries.
   - For UI work, reuse approved `DESIGN_SYSTEM/` tokens, components, layouts, and patterns.
4. **Write / update tests:** Cover the new behavior, key business rules, permission boundaries, and critical edge cases per `FRAMEWORK/CORE/TESTING_AND_DOCS.md`.
5. **Verify & check regressions:** Run tests for the active slice/phase **and** relevant tests from previously completed phases to confirm nothing was broken. **Creating files or passing a build alone is never proof of completion—only verified behavior and passing tests count.** Inspect failures carefully and fix root causes before moving to the next slice.
6. **Self-review against `SPEC.md`:** Check every acceptance criterion and every item in the `SPEC.md` Review Checklist. Remove any temporary files or debug leftovers. Move status to `IN_REVIEW` once all slices pass.
7. **Sync docs (only if reality changed):** Update `PROJECT/` docs if an approved decision altered schema, business rules, architecture, or contracts.

## Stop Conditions

Pause immediately and ask the user if:
- A requirement contradicts `BUSINESS_RULES.md`, `DATABASE.md`, or `API_CONTRACT.md`.
- Solving a task requires changing a previously completed phase or shared `FRAMEWORK/` / `DESIGN_SYSTEM/` asset.
- Two consecutive fix attempts fail to resolve the same issue (switch to `RECOVERY.md`).

## Output Format

1. **Summary of Changes** (grouped by area, listing touched files)
2. **Acceptance Criteria Status** (met / unverified / blocked)
3. **Verification Results** (exact commands/checks run and outcomes)
4. **Notes / Follow-ups** (out-of-scope suggestions, risks, or open items)

## Reusable Trigger Prompt

> Follow `FRAMEWORK/WORKFLOWS/EXECUTE.md`, `FRAMEWORK/AI_RULES.md`, and `FRAMEWORK/CORE/ENGINEERING.md`. Implement `PROJECT/phases/<phase>/SPEC.md` strictly within scope, run verification, and report evidence.
