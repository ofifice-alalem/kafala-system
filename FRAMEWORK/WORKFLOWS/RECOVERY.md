# RECOVERY.md — Failure Diagnosis and Recovery Workflow

Use this workflow when execution hits repeated errors, broken builds/tests, unexpected regressions, or a corrupted state. **Stop guessing and applying random patches.**

## Objective

Stabilize the system, identify the **true root cause**, apply the minimal verified fix, and prevent the failure from recurring.

## Required Context

- `FRAMEWORK/AI_RULES.md`
- `PROJECT/phases/<phase>/SPEC.md`
- Exact error message, stack trace, or failing test output
- Recent changes (diff / modified files)

## Procedure

1. **Freeze & preserve state:** Stop making speculative edits. Record the exact symptom, failing command, and error output.
2. **Reproduce deterministically:** Confirm a minimal, repeatable way to trigger the failure. If it cannot be reproduced, gather missing context (inputs, state, environment) before changing code.
3. **Trace the root cause:**
   - Isolate what changed most recently.
   - Read the actual failing path and surrounding boundaries—do not rely on guesses from memory.
   - Separate the **symptom** from the **cause** (e.g., bad input/contract upstream vs. broken logic downstream).
4. **Form one clear hypothesis:** State in one or two sentences what is broken and why.
5. **Apply the smallest targeted fix:**
   - Fix the root cause only; do not refactor unrelated code while recovering.
   - Avoid workarounds that hide the error (blanket error catching, disabling validation, skipping tests).
6. **Verify thoroughly:**
   - Re-run the exact failing reproduction step.
   - Run related tests to confirm no regression was introduced.
   - Add a regression test when the bug is non-trivial or could return.
7. **Decide whether to continue or escalate:**
   - If the fix succeeds and passes checks → resume the phase workflow.
   - If the root cause reveals a flawed requirement, contract mismatch, or architectural problem → **stop and escalate** with options before making broad changes.
   - If two structured attempts fail → step back, summarize everything tried and ruled out, and ask for direction.

## Output Format

1. **Symptom & Reproduction** (exact error and failing step)
2. **Root Cause** (confirmed cause, not guess)
3. **Fix Applied** (minimal change and touched files)
4. **Verification** (before/after result and regression checks)
5. **Prevention / Next Step** (regression test added, doc update, or escalation options)

## Reusable Trigger Prompt

> Follow `FRAMEWORK/WORKFLOWS/RECOVERY.md`. Stop patching blindly. Reproduce `<error>`, trace the true root cause, apply the minimal targeted fix, verify with evidence, and report findings.
