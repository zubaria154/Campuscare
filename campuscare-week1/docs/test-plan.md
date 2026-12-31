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
- **Exit:** Run the backend workflow and applicable frontend checks. Require the Auth and Issue suites to pass against an integrated API. A skipped test on a documentation-only or scaffold branch does not establish compatibility.

## 4. Contract regression checks

Use [the API contract](../../docs/api-contract.md) and [OpenAPI](openapi.yaml). For Week 2, combine the QA work from #10 with #8 and #11. Use a disposable test database. Run `php artisan test --filter='AuthTest|IssueTest'` and then `php artisan test`. Check for failures and skips.

| Scenario | Expected result |
| --- | --- |
| Register with a forged admin role | A pending student account. Approval requires a fresh login. |
| Submit a report as a student | HTTP 201, submitted, with location_building, location_floor and location_room preserved. |
| Edit as the reporter before assignment | Report fields can change. A status change through ordinary PATCH returns 422. |
| Read or edit another student's report | HTTP 403. Staff see assigned issues only. |
| Delete as the owner or staff | HTTP 403. The issue remains available to its reporter. |
| Delete as an admin | HTTP 204, soft deletion and an issue.deleted entry matching the actor and issue ID. Subsequent GET returns 404. |

## 5. Integration checks as branches land

- Week 3 (#12 and #15). Run IssueWorkflowTest and IssueCommentTest. Verify submitted → acknowledged → assigned → in_progress → resolved → closed in order. Check assignment to active department staff, rejection of skipped steps and student exclusion from private notes.
- Week 4 (#13). Run IssueSearchTest, IssueDashboardTest and IssueAnalyticsTest. Check that the open filter selects submitted only, while the open metric counts all unresolved work.
- Vue (#14 or #15). In frontend, run `npm ci`, `npm test` and `npm run build`. Submit a report against the integrated API and compare the displayed timeline with the history response. Record browser coverage separately.
