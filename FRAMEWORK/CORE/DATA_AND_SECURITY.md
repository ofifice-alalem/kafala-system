# DATA_AND_SECURITY.md — Data Integrity and Security Principles

Universal, technology-agnostic principles for protecting data integrity, access control, and system security.

## 1. Data Integrity

- **Single source of truth:** Avoid duplicating the same fact across multiple places without a clear need and guaranteed synchronization mechanism.
- **Enforce constraints at the storage layer:** Do not rely solely on application code to protect integrity; use uniqueness, required fields, relational constraints, and allowed-value checks at the data layer.
- **Atomicity:** Any operation that modifies multiple records and must succeed or fail as a whole must execute inside a single atomic transaction.
- **Storage-agnostic guarantees:** Apply data integrity and transaction guarantees using the capabilities and constraints of the selected storage technology. Do not assume relational database features when the project uses a different storage model.
- **Accurate types and units:** Use exact types for money, quantities, and timestamps/timezones. Never mix display formatting with internal storage representation.
- **Safe schema evolution:** Keep data structure changes explicit, incremental, traceable, and reversible where possible. Avoid destructive changes to existing data without an explicit plan.
- **Bounded reads:** Never load unbounded collections for lists, search, or reports. Enforce pagination or explicit limits by default.

## 2. Input Validation

- **Treat all external input as untrusted:** User input, browser state, uploaded files, webhooks, and third-party responses must be validated before use.
- **Server-side validation is mandatory:** Client-side checks improve UX only; never rely on them for security or correctness.
- **Allowlisting:** Explicitly define which fields may be accepted or updated. Never pass unrestricted external input directly into create/update operations.
- **File uploads:** Validate real file type, size, and filename, and store uploads outside directly executable paths.

## 3. Authentication and Authorization

- **Least privilege:** Grant users, roles, and services only the minimum access needed to perform their task.
- **Deny by default:** Every protected action or resource is denied unless explicitly permitted and verified.
- **Verify permission and ownership:** Authentication alone is not enough. On every protected operation, confirm both that the caller has the required role/permission and that they are allowed to act on the specific resource.
- **Never rely on UI hiding:** Hiding a button or route is not access control; enforce every check in the backend/domain boundary.

## 4. Secrets and Sensitive Data

- **No secrets in code:** Passwords, tokens, and keys must live in environment configuration or a secret store—never in source control.
- **Hash credentials securely:** Store passwords using dedicated, adaptive one-way hashing algorithms. Protect session tokens and API keys strictly.
- **No sensitive leakage:** Never log secrets, credentials, tokens, or sensitive personal data, and never expose internal stack traces or system details to end users.
- **Abuse protection:** Apply appropriate rate limits and verification controls on sensitive flows (sign-in, recovery, account creation, expensive actions).

## 5. Common Vulnerability Prevention

- **Separate data from commands:** Always use parameterized queries and safe APIs to prevent injection.
- **Encode/sanitize output:** Properly escape or sanitize untrusted content before rendering in UI or exports.
- **Protect data in transit and at rest:** Use encrypted channels for sensitive communication and encrypt sensitive stored data where appropriate.
- **Minimal, maintained dependencies:** Keep external packages up to date and avoid unnecessary or untrusted dependencies that expand attack surface.
