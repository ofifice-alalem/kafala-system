# PROJECT_BRIEF.md — New Project Brief Template

Copy and fill this template when initializing a new project inside `PROJECT/`. Keep answers factual, concise, and free of speculation.

## 1. Project Identity

- **Project Name:** `<name>`
- **Summary (1–3 sentences):** `<what the system does and for whom>`
- **Primary Users / Roles:** `<list roles and high-level responsibilities>`

## 2. Goals and Non-Goals

### Goals
- `<core outcome 1>`
- `<core outcome 2>`

### Explicit Non-Goals (Out of Scope)
- `<what will NOT be built in this release>`

## 3. Core Capabilities

List the main functional areas (modules or workflows):
- `<capability 1>`
- `<capability 2>`

## 4. Technical Stack & Architecture Choice

*(High-level summary of the technology decision only. Detailed architecture lives exclusively in `PROJECT/ARCHITECTURE.md`—do not duplicate it here.)*

- **Backend / Server:** `<chosen technology or architecture>`
- **Frontend / UI:** `<chosen technology and DESIGN_SYSTEM integration>`
- **Data Storage:** `<primary store, caching, file storage>`
- **Integration Style:** `<monolith / server-rendered / decoupled API — note whether PROJECT/API_CONTRACT.md is required>`
- **External Integrations:** `<payment, email, storage, auth providers, etc.>`

## 5. Key Business Rules & Constraints

- `<critical domain rule, legal/compliance constraint, or invariant>`
- `<performance, availability, or scale expectation>`

## 6. Success Criteria

How do we know the first release is successful?
- `<measurable criterion 1>`
- `<measurable criterion 2>`

## 7. Open Questions & Risks

- `<unresolved decision or risk>`
