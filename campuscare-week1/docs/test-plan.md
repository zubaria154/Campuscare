# CampusCare — Test Plan (W1–W2 Baseline)

## 1. Objective
Verify core authentication, role-based access control (RBAC), and CRUD stability for CampusCare while establishing automated CI checks on every pull request.

## 2. Test Scope
- **In Scope (W1–W2):**
  - Environment & build verification (Laravel PHPUnit + Vue 3 SPA build)
  - User registration, login, logout (Sanctum Auth)
  - Base CRUD operations & authorization guards
- **Future Scope (W3–W6):**
  - Comments, real-time notifications & Echo listeners (W3)
  - End-to-end flows with Laravel Dusk / Cypress (W4)
  - Coverage audit (`>= 70%`) & bug triage (W5)
  - Final test report & role-based user manual (W6)

## 3. Entry & Exit Criteria (Milestone 1)
- **Entry:** Laravel backend skeleton and Vue 3 frontend pushed to repo.
- **Exit:** `.github/workflows/ci.yml` executes cleanly on `main`/`develop`, and core Auth & CRUD feature test cases are passing.
