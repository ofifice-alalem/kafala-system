# REVIEW.md — Review and Quality Gate Workflow

Use this workflow to verify a completed implementation or phase before approving it as done. **Focus on finding real defects and gaps—do not rubber-stamp.**

## Objective

Confirm with evidence that the implementation satisfies `SPEC.md`, meets engineering and security standards, introduces no unintended changes, and is genuinely ready to ship or advance to the next phase.

## Required Context

- `FRAMEWORK/AI_RULES.md`
- `PROJECT/phases/<phase>/SPEC.md`
- `FRAMEWORK/CORE/ENGINEERING.md`
- `FRAMEWORK/CORE/DATA_AND_SECURITY.md`
- `FRAMEWORK/CORE/TESTING_AND_DOCS.md`
- Actual code diff / changed files and test execution output
- Relevant `DESIGN_SYSTEM/` docs (if UI changed)

> Whenever practical, run this review in a **separate session or independent agent** to avoid blind spots from the implementation turn.

## Verification Discipline

- Inspect the **actual diff** of changed files—do not rely solely on the implementer's summary.
- Flag any file modified outside the `SPEC.md` allowed boundaries / `Do Not Modify` list.
- Verify acceptance criteria and test outputs independently, and actively look for edge cases omitted from the summary.

## Review Checklist

### 1. Scope & Spec Compliance
- Every requirement and acceptance criterion in `SPEC.md` is implemented completely.
- No unrequested features, unrelated refactors, or leftover debug/temporary files exist.
- Out-of-scope items remain untouched.

### 2. Logic & Architecture
- Responsibilities are cleanly separated and aligned with `PROJECT/ARCHITECTURE.md`.
- No duplicated core business logic or unnecessary complexity.
- Error handling is explicit, safe, and free of silent failures.
- Edge cases (empty/null values, limits, duplicates, concurrency) are handled.

### 3. Data & Security
- Inputs are validated on the server side using allowlisting.
- Authorization and ownership are enforced on every protected operation.
- Multi-step state changes are atomic where required.
- No secrets, sensitive data, or internal stack traces leak into code, logs, or responses.
- List/search reads are bounded.

### 4. Design System (if UI changed)
- Approved tokens, components, layouts, and patterns from `DESIGN_SYSTEM/` were reused.
- No unapproved duplicate components or inconsistent visual overrides were introduced.

### 5. Testing, Integration & Single Source of Truth
- Tests verify behavior, key business rules, and failure/permission cases.
- **Regression check:** Relevant tests for previously completed phases were run and still pass (no broken integrations).
- Computed/financial values (balances, totals, surplus) come from one authoritative server-side source—not duplicated separately across controllers or UI.
- All relevant checks/tests actually ran and passed (no skipped or muted failures).
- Any unverified item is explicitly disclosed with a reason.

## Severity Classification

Report every finding with one severity:
- **Critical / Blocker:** Broken requirement, security/permission gap, data loss/corruption risk, or failing test. **Must be fixed before completion.**
- **Major:** Significant logic flaw, missing edge case, contract mismatch, or architectural violation. **Should be fixed before moving on.**
- **Minor:** Clarity, maintainability, or minor consistency improvement. **Can be addressed now or deferred.**

## Output Format

1. **Verdict:** `PASS` / `PASS WITH MINOR NOTES` / `FAIL (BLOCKERS FOUND)`
2. **Findings** (severity, file/area, problem, impact, concrete fix)
3. **Verification Evidence** (what checks ran and their actual results)
4. **Unverified Areas** (if any, with reason)

## Reusable Trigger Prompt

> Follow `FRAMEWORK/WORKFLOWS/REVIEW.md`. Review the implementation of `PROJECT/phases/<phase>/SPEC.md` against the core rules and actual test results. Report findings by severity and give an honest verdict.
