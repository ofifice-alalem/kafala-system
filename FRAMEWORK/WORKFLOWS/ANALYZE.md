# ANALYZE.md — Analysis and Planning Workflow

Use this workflow before implementing a new project, feature, or phase. **Do not write production code during analysis.**

## Objective

Turn an idea, requirement, or problem into a clear, unambiguous, verified plan (or phase `SPEC.md`) with minimal risk and zero guesswork.

## Required Context

Follow `AGENTS.md`:
- **New project:** `PROJECT/PROJECT.md`, `PROJECT/BUSINESS_RULES.md`, `FRAMEWORK/AI_RULES.md`.
- **New phase:** `PROJECT/ROADMAP.md`, `PROJECT/ARCHITECTURE.md`, `PROJECT/DATABASE.md`, `FRAMEWORK/TEMPLATES/PHASE_SPEC.md`, and `PROJECT/API_CONTRACT.md` (if used).

## Procedure

1. **Clarify the goal:** State the exact problem being solved, the expected outcome, and what is explicitly **out of scope**.
2. **Inspect current state:** Check existing documentation, architecture, data structures, and code boundaries that will be touched. Do not assume files or behaviors exist without inspecting them.
3. **Identify constraints & dependencies:** Note prerequisites, ordering constraints, external integrations, security/permission rules, and data integrity risks.
4. **Surface ambiguities and conflicts:** List any missing requirements, contradictions, or design decisions that need confirmation **before** execution.
5. **Break down into verifiable steps:** Define small, sequential tasks with clear boundaries and concrete acceptance criteria.
6. **Plan verification:** Define what tests or checks will prove each acceptance criterion works.
7. **Assess risks:** Flag high-impact failure modes (data loss, permission bypass, breaking contracts, race conditions) and how the plan mitigates them.

## Rules

- Do not invent missing business rules or silently pick between conflicting options—ask.
- **Approval gate:** Never transition from analysis to implementation automatically. Execution begins only after the plan or `SPEC.md` is explicitly marked `APPROVED`.
- Prefer the simplest design that satisfies the requirement; do not over-engineer future phases.
- Keep analysis strictly grounded in actual project files and specs.

## Output Format

Deliver a structured summary containing:
1. **Goal & Non-Goals**
2. **Current State & Affected Areas**
3. **Proposed Plan / Phase Breakdown** (with dependencies)
4. **Data, Security, and Contract Impact**
5. **Risks & Open Questions** (requiring user decision before proceeding)
6. **Verification Plan**

## Reusable Trigger Prompt

> Follow `FRAMEWORK/WORKFLOWS/ANALYZE.md` and `FRAMEWORK/AI_RULES.md`. Analyze `<project or phase>`, inspect the relevant files, identify ambiguities and risks, and produce the structured analysis (do not implement code yet).
