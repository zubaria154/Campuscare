# CampusCare API contract

Use `/api/v1` (Docker: `http://localhost:8080/api/v1`). Send `Accept: application/json` and, for protected routes, `Authorization: Bearer <token>`. Use JSON unless uploading a photo. Paths below are relative to the API root.

This describes the integration target. Check which PRs are included in your checkout before testing. PRs #8 and #11 provide accounts and basic reports, #12 adds transitions, comments and history, and #13 extends search and analytics. The [OpenAPI 3.0 specification](../campuscare-week1/docs/openapi.yaml) defines request and response fields.

## Accounts and access

| Method and path | Request and access | Success |
| --- | --- | --- |
| GET /health | Public | 200, `{"status":"ok"}` |
| GET /departments | Public | 200, array of IDs and names |
| POST /auth/register | Public. Send name, email, password (8 characters minimum, 72 bytes maximum), password_confirmation and optional department_id. The server assigns the student role. | 201, pending user and 30-minute profile token |
| PATCH /users/{user}/approve | Active admin, pending student only | 200, active user. Registration tokens are revoked. |
| POST /auth/login | Email, password and optional boolean remember. Requires an active account. | 200, user, token and expires_at. Lifetime is two hours or 30 days with remember enabled. |
| GET /auth/me | Current token | 200, user object |
| POST /auth/logout | Current token | 200, current token revoked |
| GET /categories | Active portal account | 200, active categories with default_priority |

A pending token only permits profile lookup and logout. Sign in again after approval. All issue, attachment, comment and dashboard operations require an active portal token.

## Reports

Students see their own reports, staff see issues assigned to them and admins see all issues. These limits also apply to history, comments and downloads.

- **GET /issues** accepts `status_group=active` for all unfinished reports, mutually exclusive with `status`. The legacy `status=open` filter matches only `submitted`. The list also supports `days` (0, 7, 30 or 90) and `department_id`.
- **GET /issues** returns a page with `data`, `links` and `meta`. Filter by `status`, `priority` and `category_id`. Week 4 adds `q`, `date` (YYYY-MM-DD), `building`, `location`, `following=1`, `unassigned=1`, `sort` (newest, oldest or priority) and `per_page` (1–100, default 20). Use `page` from 1. Legacy `search` and `category` must agree with `q` and `category_id` when both are sent.
- **POST /issues** is student-only. Returns 201 and the new issue with status `submitted`. The server sets the reporter and records the first history entry. Priority defaults to the category setting.
- **GET /issues/{issue}** returns the issue with attachments and, from Week 3, history.
- **PATCH or PUT /issues/{issue}** edits at least one report field below. Admins may edit. Reporters may edit their own unassigned reports in `submitted` or `acknowledged`. Use the separate status endpoint for assignment and transitions.
- **DELETE /issues/{issue}** is admin-only, even before assignment. Success returns 204 without a body, sets deleted_at and records `issue.deleted` with the actor and issue ID. Later reads return 404. Student and staff deletion requests return 403.

Example creation body:

```json
{
  "title": "Projector failure",
  "description": "The projector does not power on.",
  "category_id": 1,
  "priority": "medium",
  "location_building": "Library",
  "location_floor": "Ground",
  "location_room": "Study area"
}
```

Use an active category. Priorities are `low`, `medium` and `high`. Send all three location fields on creation. The compatibility parser also accepts a comma-separated building, floor and room. On creation only, send one optional `photo` via multipart/form-data (JPEG or PNG, up to 750 KiB and 8192 pixels on either axis). The response contains `attachments` with IDs and signed URLs. Use **GET /attachments/{attachment}** via the returned relative URL unchanged, including its query string and your bearer header. Links expire after ten minutes.

## Workflow and history (Week 3)

**PATCH /issues/{issue}/status** advances one step. Send the target `status` and an optional `note` (up to 1,000 characters). Only the assignment step accepts and requires both `department_id` and `assigned_to`. Example: `{"status":"assigned","department_id":2,"assigned_to":7}`.

| From | To | Permitted actor |
| --- | --- | --- |
| submitted | acknowledged | Admin |
| acknowledged | assigned | Admin selecting active staff in the chosen department |
| assigned | in_progress | Admin or assigned staff in that department |
| in_progress | resolved | Admin or assigned staff in that department |
| resolved | closed | Admin |

A successful change returns 200 with history. An authorised but out-of-order step returns 409. **GET /issues/{issue}/history** returns chronological entries in `data`. Students cannot see notes or actor IDs in history. The old list filter `status=open` maps only to `submitted`. Never send `open` as a transition or expect it as a stored status.

## Comments (Week 3)

**GET /issues/{issue}/comments** returns visible comments oldest first, 20 per page. **POST /issues/{issue}/comments** takes `body` (1–3,000 characters), optional `parent_id` and optional `is_internal` (default false). Returns 201 with the new comment. Replies must match the parent issue and visibility. Only assigned staff and admins can read or add internal notes.

## Feedback and ratings

The original student reporter can **POST /issues/{issue}/feedback** once after resolution or closure.
Send a JSON integer `rating` from 1 to 5 and an optional `comment` of up to 1,000 characters.
The API returns 201 with `{"data":{"rating":5,"comment":null}}` when a five-star rating has no comment.
Authorized issue detail reads include `review` as the saved object or null. Lists omit reviews.
See [submission, errors and UI integration](paul/api.md#feedback-and-ratings).

## Analytics (Week 4)

- **GET /dashboard** serves admins and staff. Staff results are limited to assigned work. Use `statuses` for the six individual counts.
- **GET /analytics/summary** and **GET /analytics/by-category** are admin-only. The summary counts unresolved work as `open`, including `in_progress`. Its `resolved` total includes closed issues. Do not add these overlapping fields together. Category rows contain `category` and `count`.
- All three accept `days` (0, 7, 30 or 90), `department_id` and `building`. Averages and SLA percentages can be null if no work qualifies.

## Errors

Use 401 for missing or invalid credentials, 403 for denied access or invalid signatures, 404 for missing resources, 409 for conflicting state, 422 for validation errors and 429 for throttling. Validation responses may include an `errors` object keyed by field. Registration and login share a limit of 10 attempts per minute per IP. The portal limit is 60 requests per minute per user or IP.

## Personal inbox and optional real-time delivery

Active portal sessions use the same bearer token and rate limits as the issue API.

- **GET /notifications?page=1** returns up to 20 newest personal records in `data`, a full `unread_count` and `has_more`. Each item contains a UUID, type, creation/read times and a historical issue ID and status. Always fetch the current issue under its own policy. A deleted issue can return 404.
- **PATCH /notifications/{id}/read** returns 204 even if already read. A missing or foreign UUID returns 404.
- **POST /broadcasting/auth** accepts `socket_id` and `channel_name` for the current user's `private-users.{id}` only. The service returns 503 when broadcasting is off. The persistent inbox still works.
- **GET /issues** also accepts `status_group=active` (exclusive with status), days (0, 7, 30 or 90) and department_id.

See [real-time setup and release checks](realtime.md).
