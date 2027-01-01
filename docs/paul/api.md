# CampusCare API reference

The [API](openapi.yaml) includes the [assignment directory](#assignment-directory) and [reporter ratings](#feedback-and-ratings) and covers 24 operations on 19 paths. The [PR #27 preview](openapi-pr27.yaml) reuses them and adds the inbox, read acknowledgement and private channel authorization, for 27 operations on 22 paths. [Install the backend](installation.md) or [run the verification suite](testing.md#feedback-verification).

## Start a session

Use `http://127.0.0.1:8184/api/v1` for the local demo. All paths below are relative to this base. Send `Accept: application/json` and use `Content-Type: application/json` for JSON writes. Supply `Authorization: Bearer <token>` on every protected request. Keep the token private. A signed-out request to a protected endpoint returns HTTP 401 with `{"message":"Unauthenticated."}` even when the client sends `Accept: */*` or omits the header. The API does not redirect to a login page. Use the returned account ID and lookup IDs instead of hard-coding IDs.

| Method and path | Who | Success |
| --- | --- | --- |
| GET /health | Public | 200 with `{"status":"ok"}` |
| GET /departments | Public | 200 with an array of IDs and names |
| POST /auth/register | Public | 201 with a pending student, token and expiry |
| POST /auth/login | Active accounts | 200 with `user`, `token` and `expires_at` |
| GET /auth/me | Pending profile or active session | 200 with the account at the response root |
| POST /auth/logout | Authenticated | 200 and revocation of the current token |
| PATCH /users/{user}/approve | Active admin | 200 with the approved student. All prior student tokens are revoked |
| GET /categories | Active accounts | 200 with active IDs, names and default priorities |
| GET /directory | Active admin | 200 with [assignment options](#assignment-directory) |

Registration requires `name`, `email`, `password` and matching `password_confirmation`. The optional `department_id` must exist if supplied. Use at least eight characters and at most 72 bytes. The pending token lasts 30 minutes and allows profile checks and sign-out. An administrator approves the student with an empty PATCH request. Then log in with email and password to obtain a new portal token. Login lasts two hours or 30 days with `remember: true`.

For the classroom fixture, use a seeded account and the temporary password from installation. This Bash example requires jq. It keeps credentials out of the command text and prints only the queue summary.

```bash
(
  set -euo pipefail
  base=http://127.0.0.1:8184/api/v1
  read -rs -p 'Temporary demo password: ' password
  printf '\n'
  token=$(printf '%s' "$password" |
    jq -Rs '{email:"admin@demo.campuscare.test",password:.}' |
    curl -fsS -H 'Accept: application/json' -H 'Content-Type: application/json' \
      --data-binary @- "$base/auth/login" | jq -er .token)
  call_api() {
    printf 'Authorization: Bearer %s\n' "$token" |
      curl -fsS -H @- -H 'Accept: application/json' "$@"
  }
  call_api "$base/dashboard?days=30" | jq '{open, sla}'
  call_api "$base/issues?status_group=active&days=30" | jq '.meta.total'
  call_api -X POST "$base/auth/logout"
)
```

## Assignment directory

An active admin can call `GET /directory` to populate both selectors on the assignment screen. The response follows [Tang’s directory](https://github.com/westhappy/CampusCare/blob/61af2be9d2114632a347a230c00ebc9526ef6390/app/Http/Controllers/DirectoryController.php#L12-L18) and [technician selector](https://github.com/westhappy/CampusCare/blob/61af2be9d2114632a347a230c00ebc9526ef6390/frontend/src/RepairPanel.vue#L23-L30). Read `departments`, `staff` and `categories` at the response root. Departments include `slas_hours`. Each staff record contains only `id`, `name` and `department_id`. Only active staff with a department can be assigned.

The [group Axios client](../../frontend/src/api/client.js) already supplies the `/api/v1` prefix and the session token. On opening the screen, load the options once. Clear the selected technician whenever the department changes. Use numeric IDs for both selections.

```js
const { data: directory } = await api.get('/directory')
const staffFor = (departmentId) =>
  directory.staff.filter((person) => person.department_id === Number(departmentId))

// Call after the admin selects a technician for an acknowledged issue.
async function assign(issueId, departmentId, staffId) {
  const { data: issue } = await api.patch('/issues/' + issueId + '/status', {
    status: 'assigned',
    department_id: Number(departmentId),
    assigned_to: Number(staffId),
  })
  return issue
}
```

For server-side filtering, `GET /directory?department_id=2` limits only `staff`. Use an existing ID from `departments`. An empty team returns `200` with `staff: []`. Disable assignment until a technician is available. An invalid or unknown department returns `422`.

Signed-out requests return `401`. Students and staff receive `403`. Keep results in memory only while the admin needs them. The assignment endpoint checks eligibility again. If it returns `422` for `assigned_to`, reload the options and ask the admin to select again. A technician may have moved or lost access.

## Issues and photos

Students see their own issues. Staff see issues assigned to them. Admins see all non-deleted issues. A single report is returned at the JSON root. Collections use the envelopes in the table.

| Method and path | Rules and response |
| --- | --- |
| GET /issues | 200 with `data`, `links` and `meta`. The caller's role limits the results before filtering |
| POST /issues | Student only. 201 with the new submitted issue and attachments |
| GET /issues/{issue} | 200 with attachments, chronological history and the reporter’s review or null |
| PATCH /issues/{issue} | 200 with the edited record. Supply at least one editable field |
| PUT /issues/{issue} | Same partial-edit semantics as PATCH |
| DELETE /issues/{issue} | Admin only. 204 with no body. Soft-deleted records return 404 |
| GET /attachments/{attachment} | 200 with JPEG or PNG bytes. Use the signed relative URL and a valid bearer token |

Example JSON for a student report, replacing the category ID with an active one from the lookup.

```json
{
  "title": "Lecture hall lamp",
  "description": "Light flickers above the back row.",
  "category_id": 1,
  "location_building": "Media Centre",
  "location_floor": "2",
  "location_room": "L2"
}
```

Priority defaults to the category setting. To override it, use `low`, `medium` or `high`. A comma-separated `location` can supply missing building, floor and room fields. For one optional photo, send multipart form data with the same fields and `photo` (JPEG or PNG up to 750 KiB, maximum 8192 pixels per side). The returned link expires after ten minutes. Prepend only the origin, for example `http://127.0.0.1:8184`, because the path includes `/api/v1`. Preserve the query string and request a fresh detail response after expiry.

Admins can edit any visible report. A reporter can edit their own unassigned report while submitted or acknowledged. Staff use the status route. Each real edit writes one `issue.updated` record with the actor, issue ID, status and changed field names. An unchanged retry or rejected request leaves the audit count unchanged. The API provides no direct audit-log read route on this branch.

## Status changes and conversation

| Method and path | Rules and response |
| --- | --- |
| PATCH /issues/{issue}/status | 200 with the updated report and history. Advance one stage per request |
| GET /issues/{issue}/history | 200 with a chronological `data` array. Students cannot see actor IDs or staff notes |
| GET /issues/{issue}/comments | 200 with `data`, `links` and `meta`. Up to 20 visible comments per page, oldest first |
| POST /issues/{issue}/comments | 201 with one comment at the response root. Requires a visible issue and `body` of 1–3,000 characters |

An admin moves a submitted issue to `acknowledged`, then to `assigned`. The assigned staff member in the same department or an admin advances it to `in_progress`, then `resolved`. An admin closes it with `closed`. Each PATCH accepts a `status` and optional staff-only `note` up to 1,000 characters. Only assignment requires and accepts both IDs.

```json
{"status":"assigned","department_id":1,"assigned_to":3,"note":"Inspect during the break."}
```

Use the matching staff profile's `department_id` and `id`. Any reader may post a public comment. Only staff with access and admins can set `is_internal: true`. A reply's `parent_id` must refer to a comment on the same issue with the same visibility. Hidden notes do not count toward student pagination totals.

## Feedback and ratings

Use `POST /issues/{issue}/feedback` with the API base above.
The database already enforces a unique issue and reviewer pair. No migration is needed.
Only the active student reporter can rate their own `resolved` or `closed` issue, once.
A review does not change the issue status or create a history entry.

Use the existing Vue client with its session interceptor. The detail response is a flat object.
Show the form only to the reporter on a finished issue with `review === null`.
Send a JSON integer from 1 to 5. Omit the comment or send null when there is no text.
The maximum length is 1,000 characters. Do not send user or issue IDs in the body.

```js
const path = `/issues/${issue.value.id}`
const response = await api.post(`${path}/feedback`, { rating: 5, comment: 'The light works again.' })
issue.value.review = response.data.data
```

A successful POST returns 201. A subsequent GET on the issue returns the same rating and comment
in `review` for the reporter, assigned staff and admins. Lists omit the review. The dashboard
recalculates `rating_count` and `rating` within its existing scope and excludes deleted issues.

| Response | Client action |
| --- | --- |
| 401 | Sign in again. |
| 403 | Hide the form for other accounts. |
| 404 | Return to the issue list because the issue is unavailable. |
| 409 | Reload the issue. Show the saved review if present, otherwise wait for resolution. |
| 422 | Show the field errors from `readError(error).fields`. |
| 429 | Wait before trying again. |

When [Tang’s notification module](https://github.com/zubaria154/Campuscare/pull/27) is present,
a successful save emits `issue.feedback`. The inbox receives the issue ID and status only.
Refetch the authorized detail on refresh. Duplicates generate no additional notifications.

## Filters, dashboard and SLA

| Method and path | Scope and response |
| --- | --- |
| GET /dashboard | Staff see their own assignments. Admins see all reports plus category and building totals. 200 with metrics and up to eight active items |
| GET /analytics/summary | Admin only. 200 with totals, resolution time and SLA results |
| GET /analytics/by-category | Admin only. 200 with an array of category names and counts |

Compare `GET /issues?status_group=active&days=30` with `GET /dashboard?days=30` using the same account. With unchanged data, `meta.total` equals `open`. The first eight results follow dashboard order if no explicit sort is supplied. The initial classroom data gives four active reports, one submitted report and a 66.7% SLA rate (two of three eligible repairs).

| Filter group | Accepted parameters |
| --- | --- |
| Period and scope | All four read routes accept `days` (0 for all, 7, 30 or 90 UTC calendar days including today), existing `department_id` and exact `building` |
| Workflow | On /issues, `status_group=active` includes submitted, acknowledged, assigned and in-progress reports. `status=open` means submitted only. Combining the two returns 422. Use `unassigned=1` for unfinished reports awaiting assignment |
| Search | `q` or `search`, `category_id` or `category`, `priority`, partial `location`, UTC `date` (YYYY-MM-DD) and `following=1`. Aliases must agree |
| List ordering | `sort` accepts newest, oldest or priority. `page` starts at 1 and `per_page` accepts 1–100, default 20 |

For calculation rules and examples see [issue analytics](../issue-api-week4.md) and [workflow notes](../issue-api-week3.md).

## Errors and team integration

Read `message` and any field-specific `errors`. A 401 means the user needs valid credentials. A 403 indicates insufficient access, inactive status or an invalid signed URL. A 404 indicates a missing resource. On 409 refresh the current state before retrying. Correct invalid fields on 422. Respect the retry interval on 429. The portal limit is 60 requests per minute by user ID or IP, with an additional 10 credential requests per minute per IP for registration and login. Health is outside these limits.

The [group contract](../api-contract.md) and its [regression tests](../../tests/Feature/IssueTest.php) agree on the initial status of `submitted` and admin-only deletion following [PR #28](https://github.com/zubaria154/Campuscare/pull/28). The verification script checks both the team and handoff operation lists against the Laravel routes.

## Proposed inbox and channel access

[Tang’s PR #27](https://github.com/zubaria154/Campuscare/pull/27) at `ffe2bc8` adds these operations for active portal accounts. They use the existing notifications table. They are absent from `develop` at `3225546`.

| Method and path | Expected response |
| --- | --- |
| GET /notifications | 200 with `data`, `unread_count` and `has_more`. Use `page` from 1. Each page holds at most 20 entries |
| PATCH /notifications/{id}/read | Pass the caller’s notification UUID. Repeating the request still returns 204. A missing or another user's notification returns 404 |
| POST /broadcasting/auth | Send a valid `socket_id` and `channel_name` in the form `private-users.<own user ID>`. Returns 200 with `auth` when configured, 403 for another user, 422 for invalid input or 503 when broadcasting is disabled |

Treat the channel response as sensitive. A refresh signal tells the client to fetch current data through the authenticated API. Internal notes must never appear in a student’s inbox. See the [Week 3 examples](../issue-api-week3.md#proposed-notifications-in-pr-27) and [storage rules](../database-erd.md#notification-storage-proposed-in-pr-27).
