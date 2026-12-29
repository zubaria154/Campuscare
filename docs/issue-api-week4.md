# Week 4 issue search and SLA analytics

This branch builds on [Week 3, PR #12](https://github.com/zubaria154/Campuscare/pull/12) at `c957448`. It uses the existing schema and the same active Sanctum portal tokens as Week 3. It adds no migrations. Send `Accept: application/json` and `Authorization: Bearer <token>`.

The implementation adapts [Tang’s list query](https://github.com/westhappy/CampusCare/blob/79c51620d8a020e064df4d17f0d9615028f2b8c1/app/Http/Controllers/ListIssuesController.php) and [dashboard calculations](https://github.com/westhappy/CampusCare/blob/79c51620d8a020e064df4d17f0d9615028f2b8c1/app/Http/Controllers/DashboardController.php) to the [group API contract](api-contract.md). The group exposes two admin analytics routes. Clients using Tang’s combined `/dashboard` response will need to map those fields.

## Find issues

```http
GET /api/v1/issues?search=socket&location=Library&priority=high&sort=priority&per_page=10&page=1
GET /api/v1/issues?q=socket&category_id=2&status=open&date=2026-12-01
GET /api/v1/issues?following=1
```

Students see their own reports, staff see assigned reports and admins see all reports. Filters narrow that selection. Deleted reports stay hidden. The response keeps the existing `data`, `links` and `meta` format.

| Parameter | Behaviour |
| --- | --- |
| `search` or `q` | Match part of the title or description, up to 100 characters. |
| `location` | Match part of the building, floor or room, up to 100 characters. |
| `category` or `category_id` | Use an existing category ID from `GET /api/v1/categories`. |
| `status` | `submitted`, `acknowledged`, `assigned`, `in_progress`, `resolved` or `closed`. The filter `open` means `submitted`. |
| `priority` | `high`, `medium` or `low`. |
| `date` | UTC creation day in `YYYY-MM-DD` format. The next midnight is excluded. |
| `following` | Set to `1` for reports bookmarked by the signed-in user. |
| `sort` | `newest` by default, `oldest`, or `priority` for high to low with newest first. Issue ID breaks timestamp ties. |
| `page` and `per_page` | Page starts at 1 and is capped at 1,000,000. Page size defaults to 20 and accepts 1–100. |

Different filters combine with AND. The list uses literal substring matching, so `%`, `_` and `!` are ordinary characters. For example, encode a percent sign as `%25` in a URL. Invalid values or conflicting aliases return HTTP 422. Pagination links retain validated filters.

## Check service targets

Both routes require an active admin account. An unauthenticated request returns HTTP 401. A student or staff token returns HTTP 403. Optional `days` accepts 7, 30 or 90 UTC calendar days including today. Omit it or set it to 0 for all dates. Both routes filter by the issue creation date and exclude deleted reports.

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
php vendor/bin/phpunit --filter='IssueSearchTest|IssueAnalyticsTest'
php vendor/bin/phpunit
```

The default suite uses in-memory SQLite. For MySQL 8.4, follow the [isolated database verification steps](database-week2.md) using a disposable instance. The Week 4 tests cover role restrictions, literal searches, stable pages, SLA boundaries and the category breakdown.
