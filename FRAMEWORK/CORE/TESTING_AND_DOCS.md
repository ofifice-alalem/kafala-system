# TESTING_AND_DOCS.md — Testing and Documentation Standards

Universal standards for verifying real behavior and keeping documentation accurate, concise, and useful.

## 1. Testing Philosophy

- **Test behavior, not internals:** Verify *what* the system produces and changes, not *how* it is internally wired, so harmless refactors do not break tests.
- **Traceable verification:** Every critical requirement and acceptance criterion must have an explicit verification method. Tests must verify the required behavior, not merely exercise the implementation.
- **Prioritize risk and impact:** Focus first on core business rules, calculations, authorization, edge cases, and critical flows before trivial details.
- **Deterministic and independent:** Every test must produce the same result every time, independent of execution order, leftover state, or flaky external services.
- **Clear intent:** A reader should quickly see the scenario, inputs, and expected outcome of each test.

## 2. Test Levels

Choose the right mix based on phase scope and risk:

- **Unit tests:** Isolated business logic, rules, calculations, and data transformations.
- **Integration tests:** Interactions across boundaries (persistence, permissions, contracts between layers).
- **End-to-end tests:** Critical user journeys where full-flow verification matters.
- **Regression tests:** When fixing a meaningful bug, add a test covering the failing case to prevent recurrence.

## 3. Verification Before Approval

- Run tests and checks relevant to every change; do not rely on mental walkthroughs alone.
- Never ignore, skip, or mute a failing test to hide a problem. Fix the root cause or report the failure and withhold completion.
- If no test harness exists or a check cannot run, state it explicitly as **unverified**, explain why, and report what alternative check was performed.

## 4. Documentation Rules

- **Single source of truth:** Do not repeat the same fact across multiple files; keep it in its canonical file and reference it elsewhere.
- **Document "why", not the obvious:** Record decisions, constraints, business rules, and contracts—do not narrate self-evident code.
- **Concise and scannable:** Prefer clear headings, tight bullets, and tables. Bloated documentation gets skipped and goes stale.
- **Update docs with reality:** Any change to business rules, data schema, architecture, or integration contracts must update the corresponding reference doc at the same time.
- **No stale docs:** Remove or correct outdated information rather than leaving misleading guidance behind.
