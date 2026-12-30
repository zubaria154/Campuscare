# Week 3 issue API

Paul, Database and Backend Developer

This branch extends [Tang’s PR #11](https://github.com/zubaria154/Campuscare/pull/11) at `300f0f2`, which includes [the Week 2 database](https://github.com/zubaria154/Campuscare/pull/8) at `cb9966e`. [Compare just the Week 3 changes](https://github.com/zubaria154/Campuscare/compare/300f0f21d3637a5506e736fd7fff3940dcecfa17...feature/issue-crud-api). No new migration is required.

Use the group API at `/api/v1` with an active account, a Sanctum bearer token and `Accept: application/json`. Pending students must first get approval and sign in again. Existing report creation, list, detail, edit and admin deletion routes come from PR #11. Week 3 adds transitions, history and comments, and subscribes the reporter and assigned staff member to the issue.

## Endpoints

| Method and path relative to /api/v1 | Access | Successful response |
| --- | --- | --- |
| `PATCH /issues/{issue}/status` | Admin or authorised assignee, according to the table below | 200, updated issue with history |
| `GET /issues/{issue}/history` | Reporter, assigned staff or admin | 200, chronological `data` array |
| `GET /issues/{issue}/comments?page=1` | Reporter, assigned staff or admin | 200, oldest first, 20 visible comments per page in `data` with `links` and `meta` |
| `POST /issues/{issue}/comments` | Same readers, subject to the visibility rules below | 201, new comment at the response root |

The existing `GET /issues/{issue}` response now includes `history`. Each entry has `id`, `old_status`, `new_status` and `created_at`. Only staff with access and admins receive `changed_by` and `note`. The separate history endpoint applies the same rules.

## Editing report details

Admins can edit any visible issue. Reporters can edit their own unassigned issues in the submitted or acknowledged stage. Use `PATCH /issues/{issue}` or `PUT /issues/{issue}`. Both accept partial edits and return the updated report. Use the status endpoint for workflow changes.

Each change writes one `issue.updated` entry to `audit_logs` in the same transaction. The actor comes from the authenticated account. The details contain `issue_id`, the current `status` and the names of changed `fields`. Field values and automatic timestamps are excluded. Unchanged retries and rejected edits produce no entry. An audit write failure rolls back the edit. Editing details leaves the status timeline unchanged.

## Status updates

Send one step per request. The general issue edit route excludes workflow fields. A new report begins at `submitted`. The list filter `?status=open` is an alias for `submitted`.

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

## Verification

Install the locked dependencies in a local checkout and run the tests with a fresh application key. The default test bootstrap uses in-memory SQLite.

```sh
composer install
export APP_KEY="base64:$(openssl rand -base64 32)"
php artisan test --filter='IssueWorkflowTest|IssueCommentTest|IssueEditAuditTest'
php artisan test
```

The tests exercise normal use, access restrictions, invalid transitions, private notes, replies, pagination, soft deletion and transaction rollback after a simulated audit failure. SQLite does not exercise MySQL row locking. For a dedicated MySQL 8.4 run, follow the [isolated database instructions](database-week2.md#run-the-live-mysql-84-checks).

Expect 401 without authentication, 403 without permission, 404 for missing or deleted issues or a hidden or unrelated parent, 409 for an out-of-order or repeated step, and 422 for invalid input.

## Integration decisions

The [shared API draft](api-contract.md) and [QA PR #10](https://github.com/zubaria154/Campuscare/pull/10) still expect `open` on creation and permit deletion by the reporting student. This branch preserves PR #11’s `submitted` response and admin-only deletion. Confirm those two decisions with the team before merging. Keep the four new endpoints behind the portal middleware when integrating the authentication branch.
