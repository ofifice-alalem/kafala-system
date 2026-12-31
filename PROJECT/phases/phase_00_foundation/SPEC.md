# SPEC.md — Phase 00: Foundation, Auth, RBAC & UI Shell

- **Phase:** `phase_00_foundation`
- **Status:** `IN_REVIEW`
- **Owner / Reviewer:** `<assign>`

## 1. Goal & Scope

- **Goal:** Establish the unified Laravel + Inertia.js + React skeleton integrated with the MIRAGE `DESIGN_SYSTEM`, including session authentication, role/permission enforcement, audit logging, payment methods, and configurable settings.
- **In Scope:**
  - Laravel + Inertia.js + React setup with `HandleInertiaRequests` sharing user, permissions, and flash notifications.
  - Session authentication (`login`, `logout`) with CSRF protection and rate limiting.
  - React shell integrated with `DESIGN_SYSTEM/PACKAGES/REACT/` (`AppLayout`, `Sidebar`, `Header`, `Avatar`, `DropdownMenu`, light/dark theme).
  - **All 25 database migrations (`DATABASE.md` 1–25) created and migrated upfront in strict topological order**, plus core seeders (`roles`, `users`, `payment_methods`, `system_settings`).
  - Centralized `AuditLogger` helper.
  - Admin Inertia pages for users, roles, payment methods, settings, and audit logs.
- **Out of Scope:** Families, orphans, sponsors, financial receipts, disbursements, expenses, and reports.

## 2. Requirements

- **R1:** Authenticated users log in via rate-limited session login and receive role/permission metadata via shared Inertia props.
- **R2:** Every protected route enforces server-side RBAC (`BR-26`).
- **R3:** Sensitive admin actions (user/role/setting changes) write immutable `audit_logs` records (`BR-25`).
- **R4:** Form validation errors and flash feedback map cleanly to Inertia `useForm` and MIRAGE `ToastContainer`.
- **R5:** Frontend shell uses MIRAGE components and tokens exclusively (zero raw hex colors or custom duplicated primitives).

## 3. Dependencies & Prerequisites

- **Prior phases required:** None.
- **Docs required:** `PROJECT.md`, `BUSINESS_RULES.md`, `ARCHITECTURE.md`, `DATABASE.md` (all 25 tables: 1–25), `DESIGN_SYSTEM/DOCUMENTATION/`.

## 4. Expected Files & Change Boundaries

- **Allowed to modify:**
  - `app/`, `database/`, `routes/web.php` — session auth, RBAC, seeders, migrations (1–25), `User` model & `UserFactory`, `HandleInertiaRequests`, `AuditLogger`.
  - `resources/js/`, `resources/css/` — app shell, auth pages, admin Inertia pages, MIRAGE CSS import.
- **Do Not Modify:**
  - Shared `FRAMEWORK/` or `DESIGN_SYSTEM/` assets.

## 5. Data, Security, and Contract Impact

- **Data / Schema:** Migrate **all 25 tables (`DATABASE.md` 1–25)** upfront cleanly from scratch (including generated unique guards on `guardians` and `receipt_items`).
- **Security:** Hash passwords securely; rate-limit login; deny-by-default middleware; never leak stack traces or secrets; exclude passwords/tokens from `audit_logs`.
- **Routes:** Auth (`/login`, `/logout`), `/users`, `/roles`, `/settings`, `/audit-logs`.
- **UI Reuse:** `AppLayout`, `Sidebar`, `Header`, `Avatar`, `DropdownMenu`, `DataTable`, `Pagination`, `FormField`, `Input`, `Select`, `Button`, `Dialog`, `Alert`, `ToastContainer`.

## 6. Execution Slices *(check off sequentially as each passes verification)*

- [ ] **S1 — Bootstrap:** Initialize Laravel + Inertia.js + React + TypeScript and verify dev server + build.
- [x] **S2 — Full Schema & Seeders:** Create and migrate **all 25 tables (`DATABASE.md` 1–25)** in topological order (verify `migrate:fresh`), plus seeders for `roles`, `users`, `payment_methods`, and `system_settings`.
- [x] **S3 — Auth & Session:** Implement rate-limited login/logout, CSRF protection, and `HandleInertiaRequests` shared props.
- [x] **S4 — RBAC & Audit:** Add permission Policies/middleware and centralized `AuditLogger` helper (no secrets logged).
- [x] **S5 — MIRAGE Shell:** Wire `AppLayout`, `Sidebar`, `Header`, `Avatar`, `DropdownMenu`, Light/Dark theme, and `ToastContainer`.
- [x] **S6 — Admin Pages:** Build users, roles, payment methods, settings, and audit-logs Inertia pages.
- [ ] **S7 — Integration Verification:** Run full feature tests, frontend type-check/build, and confirm clean diff.

## 7. Acceptance Criteria

- [ ] **AC1 (R1):** Valid login creates session and shares user + permissions via Inertia props; invalid login returns validation error; repeated failures trigger `429`.
- [ ] **AC2 (R2):** Non-admin user receives `403` on `/users`, `/roles`, `/settings`, and `/audit-logs`.
- [ ] **AC3 (R3):** Updating a user role or system setting creates an immutable `audit_logs` row with user, action, old/new values (no secrets).
- [ ] **AC4 (R4):** Validation errors and flash messages render cleanly via Inertia `useForm` and MIRAGE `ToastContainer`.
- [ ] **AC5 (R5):** Frontend builds cleanly and renders in both Light and Dark modes using MIRAGE tokens.

## 8. Required Tests & Verification

- **Feature tests:** Login/logout/me, rate limiting, `403` unauthorized role checks, `audit_logs` written on admin updates.
- **Frontend build check:** Type check + production build passes with zero errors.

## 9. Review Checklist

- [ ] All requirements (`R1`–`R5`) and acceptance criteria (`AC1`–`AC5`) verified.
- [ ] Zero secrets committed; `.env.example` clean.
- [ ] No out-of-scope edits or changes to shared `FRAMEWORK/` / `DESIGN_SYSTEM/`.
- [ ] Actual diff inspected and verification evidence logged below.

## 10. Completion Conditions

Phase may be marked `DONE` only when all criteria and checklist items are verified with zero open `Critical`/`Major` findings.

## 11. Verification Log

- **Checks run:**
  - `php artisan test`: passed (36/36 tests, 287 assertions, 3785ms)
  - `php artisan migrate:status`: all 28 migrations (`1–25` domain + 3 Laravel infra) `[1] Ran`
  - MariaDB read-only counts: `roles=6`, `users=1`, `payment_methods=3`, `system_settings=5`
  - `npm run typecheck`: 0 errors
  - `npm test -- --run`: passed (4 files, 10/10 tests including `Settings/Index.test.tsx`)
  - `npm run build`: succeeded in 6.89s (`app-DOYCmGFu.js` 512.78 kB, `app-Dme7n2RY.css` 56.49 kB)
  - Hygiene: `git ls-files KAFALA_APP/.env` empty, raw hex grep in `resources/js/` returned `NONE`, `FRAMEWORK/` and `DESIGN_SYSTEM/` unchanged
- **Verdict:** `IN_REVIEW` (awaiting final post-execution S7 REVIEW before marking `S7`/`AC1–AC5`/`DONE`)
- **Notes / Open items:** Non-blocking Vite chunk size warning (`>500 kB`). Optional cleanup deferred: unused `public/images/login-hero.jpg`, `resources/views/welcome.blade.php`, moving `UserSeeder` `env()` reads to `config/` before `config:cache`, and CSP nonce for inline theme boot script.
