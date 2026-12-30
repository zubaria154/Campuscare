# Week 4 issue search and SLA analytics

This branch builds on [Week 3, PR #12](https://github.com/zubaria154/Campuscare/pull/12) at `c957448`. It uses the existing schema and the same active Sanctum portal tokens as Week 3. It adds no migrations. Send `Accept: application/json` and `Authorization: Bearer <token>`.

The implementation adapts [Tang’s list query](https://github.com/westhappy/CampusCare/blob/79c51620d8a020e064df4d17f0d9615028f2b8c1/app/Http/Controllers/ListIssuesController.php) and [dashboard calculations](https://github.com/westhappy/CampusCare/blob/79c51620d8a020e064df4d17f0d9615028f2b8c1/app/Http/Controllers/DashboardController.php) to the [group API contract](api-contract.md). The two group analytics routes remain admin-only, as specified in [Agee’s draft](https://github.com/zubaria154/Campuscare/blob/76e3d90ce1c30416d44e80324365597b34f4e4aa/campuscare-week1/docs/openapi.yaml#L439-L488). A separate read-only dashboard supports the Vue client.

## Team integration

| Team reference | How to use the Week 4 API |
| --- | --- |
| [Zubaria’s issue queue](18%20%C2%B7%20Admin%20issue%20queue.png) | Search by issue ID, filter by building, use `status=submitted` for awaiting acknowledgement or `unassigned=1` for open work without an assignee. |
| [Zubaria’s overview](10%20%C2%B7%20Admin%20overview.png) | Filter dashboard metrics, category totals and building counts by department, building and period. |
| [Phyu’s followed reports](https://github.com/westhappy/CampusCare/pull/4) and [Vue report list](https://github.com/westhappy/CampusCare/blob/79c51620d8a020e064df4d17f0d9615028f2b8c1/frontend/src/views/Reports.vue) | Use `q`, `category_id`, `following=1` and the current page. The list includes a per-user `following` flag. |
| [Tang’s dashboard](https://github.com/westhappy/CampusCare/blob/79c51620d8a020e064df4d17f0d9615028f2b8c1/frontend/src/views/Dashboard.vue) | Use `GET /api/v1/dashboard` with the group's existing portal token. Staff see only their own assignments. |

This change covers read APIs. It does not change authentication, write routes, upload validation, or the initial status and deletion decisions tracked in [PR #12](https://github.com/zubaria154/Campuscare/pull/12).

## Find issues

```http
GET /api/v1/issues?search=socket&location=Library&priority=high&sort=priority&per_page=10&page=1
GET /api/v1/issues?q=socket&category_id=2&status=open&date=2026-12-01
GET /api/v1/issues?following=1
GET /api/v1/issues?search=CC-1045
GET /api/v1/issues?q=%231045
GET /api/v1/issues?building=Main%20Library&unassigned=1
GET /api/v1/issues?status_group=active&days=30&department_id=2&building=Main%20Library
```

Students see their own reports, staff see assigned reports and admins see all reports. Filters narrow that selection. Deleted reports stay hidden. The response keeps the existing `data`, `links` and `meta` format. Each list item also supplies `category` and `department` names, a comma-separated `location` alongside the three location fields, and a boolean `following` for the caller.

| Parameter | Behaviour |
| --- | --- |
| `search` or `q` | Match up to 100 characters in the title or description. A number also matches the issue ID. Use `CC-1045` or `#1045` for an exact ID (encode # as %23). |
| `location` | Match part of the building, floor or room, up to 100 characters. |
| `building` | Match the complete building name instead of part of a room, floor or building. |
| `unassigned` | Set to `1` to limit the list to reports without an assignee, excluding resolved and closed reports. |
| `category` or `category_id` | Use an existing category ID from `GET /api/v1/categories`. |
| `status` | `submitted`, `acknowledged`, `assigned`, `in_progress`, `resolved` or `closed`. The legacy filter `status=open` still means `submitted` only. |
| `status_group` | Use `active` for all four unfinished stages (submitted, acknowledged, assigned and in progress). Combining this with `status` or specifying another group returns HTTP 422. |
| `days` and `department_id` | Apply the same UTC period and department filters as the dashboard. |
| `priority` | `high`, `medium` or `low`. |
| `date` | UTC creation day in `YYYY-MM-DD` format. The next midnight is excluded. |
| `following` | Set to `1` for reports bookmarked by the signed-in user. |
| `sort` | Use `newest`, `oldest`, or `priority` for high to low with newest first. The default is newest first, except that `status_group=active` defaults to dashboard order. Issue ID breaks timestamp ties. |
| `page` and `per_page` | Page starts at 1 and is capped at 1,000,000. Page size defaults to 20 and accepts 1–100. |

Different filters combine with AND. The list uses literal substring matching, so `%`, `_` and `!` are ordinary characters. For example, encode a percent sign as `%25` in a URL. Invalid values or conflicting aliases return HTTP 422. Pagination links retain validated filters.

## Dashboard and service targets

All three routes below accept `days` (7, 30 or 90 UTC calendar days including today), `department_id` (an existing ID) and `building` (full name). Omit `days` or use 0 for all dates. Filters apply together, using creation dates and excluding deleted issues from every count, queue and rating. Unauthenticated calls return HTTP 401.

### Staff and admin dashboard

```http
GET /api/v1/dashboard?days=30&department_id=2&building=Main%20Library
```

Staff see only issues assigned to them, including the ratings on those issues. Admins see all matching reports. Students receive HTTP 403.

- `total`, `open`, `resolved` and `statuses` give counts, including zeroes for all unused stages.
- `mean_hours` is the same average as `avg_resolution_hours` below. The two responses share `measured`, `eligible`, `met` and `sla`.
- `rating_count` and `rating` give the count and average of the selected feedback. No ratings gives a null average.
- `queue` shows up to eight open reports, high priority first and oldest first within each priority. For the full list, request `GET /api/v1/issues?status_group=active` with the same `days`, `department_id` and `building` filters. Omit `sort` to preserve dashboard order. For the same user and unchanged data, `meta.total` matches the dashboard’s `open` count.
- Admins also receive `categories` with `id`, `label` and `qty`, and `buildings` with `label` and `qty`.

### Admin analytics

Both analytics routes require an active admin account. A student or staff token returns HTTP 403.

```http
GET /api/v1/analytics/summary?days=30
GET /api/v1/analytics/by-category?days=30
```

Example summary with two on-time repairs out of three eligible repairs

```json
{
  "total_issues": 6, "open": 2, "in_progress": 1, "resolved": 4,
  "measured": 4, "avg_resolution_hours": 3.31,
  "eligible": 3, "met": 2, "sla": 66.7
}
```

- `resolved` includes closed reports. The summary counts all other statuses as `open`, including `in_progress`. Do not add `in_progress` again.
- `measured` counts resolved or closed reports with a valid interval from creation to resolution. The average is in hours, rounded to two decimals. Missing or reversed timestamps are excluded.
- `eligible` counts measured reports with a saved `target_hours` from assignment. Changing the department target later has no effect. Finishing exactly at the deadline counts as `met`.
- `sla` is the percentage of eligible reports that met the deadline, rounded to one decimal. No eligible reports gives `null`. No measured reports gives a `null` average.

The category endpoint returns an array such as `[{"category":"Electrical","count":4},{"category":"Other","count":2}]`, sorted by descending count then name. Only categories with matching reports appear.

## Verify

After installing Composer dependencies, run the focused tests and then the full suite.

```sh
php vendor/bin/phpunit --filter='IssueSearchTest|IssueAnalyticsTest|IssueDashboardTest|IssueActiveQueueTest'
php vendor/bin/phpunit
```

The default suite uses in-memory SQLite. For MySQL 8.4, follow the [isolated database verification steps](database-week2.md) using a disposable instance. The Week 4 tests cover role restrictions, literal searches, stable pages, SLA boundaries and the category breakdown.
