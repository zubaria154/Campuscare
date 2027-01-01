# Week 3 issue API

Paul, Database and Backend Developer

The [group API](api-contract.md) on [`develop` at `3225546`](https://github.com/zubaria154/Campuscare/tree/322554685b273e4a6e6f36f1afca88c5a5593720) includes the Week 3 workflow, history and comment endpoints from [PR #12](https://github.com/zubaria154/Campuscare/pull/12). [PR #28](https://github.com/zubaria154/Campuscare/pull/28) aligned the QA tests and contract with the six stored statuses and admin-only deletion. [PR #30](https://github.com/zubaria154/Campuscare/pull/30) adds [reporter feedback](#reporter-feedback). [PR #27](#proposed-notifications-in-pr-27) adds three optional notification operations. Both use the existing schema.

Use `/api/v1` with `Accept: application/json`. Sign in via `POST /auth/login` and send `Authorization: Bearer <token>` on protected requests. Pending students must get admin approval and sign in again. Students see their own reports, staff see their assignments and admins see all reports.

## Endpoints

| Method and path relative to /api/v1 | Access | Successful response |
| --- | --- | --- |
| `GET /directory` | Active admin, optional `department_id` | 200, [assignment options](paul/api.md#assignment-directory) for `department_id` and `assigned_to` |
| `PATCH /issues/{issue}/status` | Admin or authorised assignee, according to the table below | 200, updated issue with history |
| `GET /issues/{issue}/history` | Reporter, assigned staff or admin | 200, chronological `data` array |
| `GET /issues/{issue}/comments?page=1` | Reporter, assigned staff or admin | 200, oldest first, 20 visible comments per page in `data` with `links` and `meta` |
| `POST /issues/{issue}/comments` | Same readers, subject to the visibility rules below | 201, new comment at the response root |
| `POST /issues/{issue}/feedback` | Original student reporter on a resolved or closed issue | 201, `data` with `rating` and `comment` |

The `GET /issues/{issue}` response includes `history`. Each entry has `id`, `old_status`, `new_status` and `created_at`. Only staff with access and admins receive `changed_by` and `note`. The separate history endpoint applies the same rules.

## Creating and deleting reports

Students create reports with `POST /issues`. Include a title, description, an active `category_id`, `location_building`, `location_floor` and `location_room`. Omitting `priority` uses the category default. The server sets the reporter, records `submitted` as the initial history entry and adds the reporter’s bookmark. A successful request returns HTTP 201.

Only an admin may use `DELETE /issues/{issue}`, even before assignment. The server soft-deletes the report, writes an `issue.deleted` audit entry and returns HTTP 204. Student and staff attempts return 403. Later detail requests for the deleted report return 404.

## Editing report details

Admins can edit any visible issue. Reporters can edit their own unassigned issues in the submitted or acknowledged stage. Use `PATCH /issues/{issue}` or `PUT /issues/{issue}`. Both accept partial edits and return the updated report. Use the status endpoint for workflow changes.

Each change writes one `issue.updated` entry to `audit_logs` in the same transaction. The actor comes from the authenticated account. The details contain `issue_id`, the current `status` and the names of changed `fields`. Field values and automatic timestamps are excluded. Unchanged retries and rejected edits produce no entry. An audit write failure rolls back the edit. Editing details leaves the status timeline unchanged.

## Status updates

Send one step per request. The general issue edit route excludes workflow fields. A new report begins at `submitted`. The list filter `?status=open` matches only `submitted`. Use `?status_group=active` for all four unfinished states. The two filters are mutually exclusive. Send only stored statuses to the transition endpoint.

| Current status | Requested status | Who can change it |
| --- | --- | --- |
| submitted | acknowledged | Admin |
| acknowledged | assigned | Admin selecting active staff in the chosen department |
| assigned | in_progress | Admin or assigned staff in that department |
| in_progress | resolved | Admin or assigned staff in that department |
| resolved | closed | Admin |

For example, an admin can assign an acknowledged issue with the following JSON. Replace the sample IDs with existing records.

```json
{"status":"assigned","department_id":2,"assigned_to":7,"note":"Bring a spare cable."}
```

Only assignment accepts and requires both IDs. Any step may include a staff-only note of up to 1,000 characters. Assignment saves the department’s current repair target in hours. Resolution sets `resolved_at`. Each transition locks the issue and saves its new state, history, audit entry and any new staff bookmark in a single transaction. A failed write rolls back the whole step.

## Comments and replies

A public comment is visible to people allowed to view that issue. The reporter can post public comments. Assigned staff and admins can also post internal notes. The API derives the author from the token. The body must contain 1–3,000 characters.

```json
{"body":"The projector still has no power."}
```

To reply, use a parent from the same issue and visibility group. This example assumes comment 42 is an internal note.

```json
{"body":"A replacement adapter is available.","parent_id":42,"is_internal":true}
```

Students cannot see internal comments, their contents or their contribution to pagination totals. Author details include only ID, name and role.

## Reporter feedback

Send `POST /issues/{issue}/feedback` once as the active student who reported the issue. Use a JSON integer from 1 to 5 and an optional comment of up to 1,000 characters. Omit identity fields. For example, submitting `{"rating":5}` returns HTTP 201 with `{"data":{"rating":5,"comment":null}}`.

The reporter, assigned staff and admins see the same object in `review` on `GET /issues/{issue}`. It is null before submission. Issue lists omit it. The operation leaves status and history unchanged. An unfinished issue or duplicate submission returns 409. Reload the issue to see any saved review. Invalid ratings or comments return 422. See [client integration and error handling](paul/api.md#feedback-and-ratings).

## Proposed notifications in PR #27

In [PR #27](https://github.com/zubaria154/Campuscare/pull/27) at [`ffe2bc8`](https://github.com/zubaria154/Campuscare/commit/ffe2bc8ea7a7b64070bf118b90e94b407708c2a8), Tang’s [proposed routes](https://github.com/zubaria154/Campuscare/blob/ffe2bc8ea7a7b64070bf118b90e94b407708c2a8/routes/api.php) increase the [assignment and feedback API](paul/openapi.yaml) from 24 to 27 operations in the [combined preview](paul/openapi-pr27.yaml). The following routes require an active portal token and are absent from the `3225546` baseline.

| Method and path relative to /api/v1 | Behaviour |
| --- | --- |
| `GET /notifications?page=1` | 200 with up to 20 personal items in `data`, the total `unread_count` and `has_more`. |
| `PATCH /notifications/{id}/read` | Use the notification UUID from `data`. Returns 204 even on a repeat. An unknown UUID or one belonging to another user returns 404. |
| `POST /broadcasting/auth` | Send `socket_id` and the caller’s own `channel_name`, e.g. `{"socket_id":"123.456","channel_name":"private-users.7"}` for user 7. Returns 200 with `auth` when Pusher is configured, 403 for another user’s channel or 503 when broadcasting is disabled. |

Submission, status transitions, comments and successful feedback create [personal inbox rows](database-erd.md#notification-storage-proposed-in-pr-27). The `issue.feedback` event contains only the issue ID and status in its data. A retry adds no second notification. Staff-only notes never notify students. The stored status is a snapshot. Re-fetch the issue with the current user’s token before displaying it.

With broadcasting enabled, the worker sends an `inbox.changed` refresh signal after commit. The [Echo integration](https://github.com/zubaria154/Campuscare/blob/ffe2bc8ea7a7b64070bf118b90e94b407708c2a8/docs/realtime.md) exposes `campuscare:inbox-changed` for pages to refresh their data. The inbox remains available with broadcasting disabled.

## Verification

Install the locked dependencies in a local checkout and run the tests with a fresh application key. The default test bootstrap uses in-memory SQLite.

```sh
composer install
export APP_KEY="base64:$(openssl rand -base64 32)"
php artisan test --filter='IssueWorkflowTest|IssueCommentTest|IssueFeedbackTest|IssueEditAuditTest|IssueTest|IssueActiveQueueTest'
php artisan test
```

The tests exercise normal use, access restrictions, invalid transitions, private notes, replies, pagination, soft deletion and transaction rollback after a simulated audit failure. SQLite does not exercise MySQL row locking. For a dedicated MySQL 8.4 run, follow the [isolated database instructions](database-week5.md#run-the-checks). See the [API test guide](paul/testing.md) for Postman and Swagger checks.

Expect 401 without authentication, 403 without permission, 404 for missing or deleted issues or a hidden or unrelated parent, 409 for an invalid transition, premature rating or duplicate rating, and 422 for invalid input.

On a checkout that includes the proposed PR #27 code, run `php artisan test --filter=RealtimeTest` to check recipient isolation, repeated reads, transaction rollback and private channel authorisation. Those tests use a fake queue. Live delivery needs a separate check with a running worker and two authenticated browser sessions.
