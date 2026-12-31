# ENGINEERING.md — Engineering, Architecture, and Code Quality

Universal, technology-agnostic engineering principles focused on clarity, separation of concerns, and reliability.

## 1. Core Principles

- **Simplicity first:** Choose the simplest solution that correctly satisfies the current requirement. Avoid speculative abstractions and unnecessary layers.
- **Clarity over cleverness:** Code is read more often than written. Prefer direct, readable logic over dense or clever shortcuts.
- **Single responsibility:** Each module, unit, or function should have one clear purpose and one reason to change.
- **Pragmatic reuse (Single Source of Truth):** Centralize core business rules and shared logic. Do not force unrelated parts to share a rigid abstraction just because they look similar.
- **High cohesion, low coupling:** Keep things that change together close together; minimize how much independent modules know about each other's internals.

## 2. Architecture and Separation of Concerns

- **Separate logical boundaries:**
  - **Entry / Interface:** Receive input, perform boundary validation, and format output.
  - **Domain / Business logic:** Rules, decisions, and core workflows.
  - **Data / External integrations:** Persistence, queries, and external service communication.
- **Dependency direction:** Keep core business logic independent from presentation and storage details whenever practical.
- **Explicit contracts:** Communicate across boundaries through well-defined inputs and outputs; avoid vague, loosely structured payloads.
- **Configuration over hardcoding:** Keep environment- or policy-dependent values (timeouts, URLs, limits, keys, feature toggles) out of core logic.
- **Isolate external dependencies:** Wrap third-party services behind internal interfaces so they can be replaced or mocked in tests and cannot cascade failures across the system.

## 3. Code Quality Standards

- **Intent-revealing names:** Names should explain purpose without requiring readers to inspect the implementation. Stay consistent with existing naming conventions.
- **Small, focused units:** Break long or deeply branched logic into clear, named steps.
- **Early returns:** Handle invalid or edge cases up front to avoid deep nesting.
- **Never swallow errors silently:** Either handle an error meaningfully or propagate it with context to the layer responsible for handling it.
- **Actionable, safe errors:** Separate internal diagnostic details from clear, safe messages shown to end users.
- **Edge-case discipline:** Deliberately handle empty values, bounds, duplicates, and concurrent operations that could cause race conditions.

## 4. Reliability and Maintainability

- **Idempotency:** Design sensitive or repeatable operations (payments, orders, notifications, state transitions) so retries do not duplicate side effects.
- **Fail safe:** If a critical step fails, leave the system in a consistent state with no partial or corrupted data.
- **Observability:** Log significant events and failures with enough context to diagnose what happened, when, and where—without leaking secrets or sensitive data.
- **Measure before optimizing:** Avoid premature optimization. Address clear cost issues early (e.g., repeated lookups inside loops, unbounded data reads) and profile before adding complexity.
- **Consistency:** Follow established project conventions; internal consistency beats personal preference.
