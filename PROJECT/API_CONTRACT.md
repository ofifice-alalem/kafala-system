# API_CONTRACT.md — Not Applicable (Laravel + Inertia.js)

- **Status:** `NOT APPLICABLE`

This project uses **Laravel + Inertia.js + React** as a unified monolith. Data flows directly from Laravel controllers to React pages via **Inertia props**, and mutations use standard Laravel web routes (`routes/web.php`), `FormRequest` validation, and session authentication with CSRF protection.

A separate REST API contract is **not required** for v1. If external clients or a mobile app consume JSON endpoints in a future release, reactivate this file before building those endpoints.
