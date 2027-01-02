# CampusCare • Database and API handoff

**Paul (Do Sian Pau) · Database and backend · Project Week 4 · 30 December 2026**

[Install the backend](installation.md) · [Read the API reference](api.md) · [Run the tests](testing.md) · [OpenAPI 3.0.3](openapi.yaml) · [Postman collection](campuscare.postman_collection.json)

This is the release documentation and API evidence for the four-week assignment (brief pp. 5–6 and 8). This branch builds on [PR #20](https://github.com/zubaria154/Campuscare/pull/20). It updates how Laravel handles API exceptions and adds [regression tests](../../tests/Feature/ApiGuestResponseTest.php). Application routes, migrations and seed data are unchanged.

## Start here

1. For a clean demonstration, use the [installation guide](installation.md). Start with an empty database, use the optional classroom seeder and check the table counts before making requests.
2. To test without keeping a database, install the locked PHP dependencies in a fresh checkout. Run `CHECK_SWAGGER_UI=1 bash docs/paul/verify.sh` with the [test prerequisites](testing.md). The collection signs in as three roles. The automated test uses temporary credentials.
3. For integration, compare the [documented issue filters](api.md#filters-dashboard-and-sla) with [PR #17](https://github.com/zubaria154/Campuscare/pull/17). Keep one shared specification after review. Repeat the checks on the combined project before release.

## Feedback update

[Reporter ratings](api.md#feedback-and-ratings) add one operation to the original handoff.
For this branch use the [feedback verification results](testing.md#feedback-verification).
The figures below document the earlier runs.

## Verification

The [PR #20 baseline run](https://github.com/zubaria154/Campuscare/actions/runs/52672370703/job/163006473485) on [86b4ae9](https://github.com/zubaria154/Campuscare/commit/86b4ae9a0504abf6b0455370c474f829449e7699) used a new MySQL 8.4.13 database, PHP 8.3.6 and Laravel 12.78.0 on GitHub Actions. The API checks used a restricted database account. The regression and recovery checks used a second isolated instance.

| Check | Observed result |
| --- | --- |
| Fresh installation | Six migrations, 14 tables including two framework tables, five users, two departments, seven categories, seven reports and 27 history entries |
| Laravel routes and Swagger Parser | 17 paths, 22 method/path pairs. Every documented operation had a successful response |
| Swagger UI 5.36.0 | Chrome 158 rendered all 22 operations. Execute returned 200 for health, 200 for both departments and 401 for a guest requesting issues |
| Postman via Newman 6.2.3 | 53 requests, 93 assertions, zero failures. Checked 51 JSON responses, one byte-matched PNG and one empty 204 response |
| Queue and reporting | Four active reports in dashboard order, one submitted report for the legacy open alias, two of three eligible repairs within SLA |
| Edit audit | Two changed fields in two separate successful edits. No extra entry for a retry or rejected edit. No test tokens remained |
| MySQL PHPUnit | 69 tests passed, 646 assertions. The schema verifier checked 18 foreign keys, 17 expected indexes, search, queue plans and rollback |
| Backup and restore | Data matched across 14 tables and the private photo matched byte for byte. Source data stayed unchanged |
| Local SQLite, PHP 8.4.29 | 69 tests passed, 646 assertions. The isolated API run also passed all 53 requests and 93 assertions |
| Local SQLite with proposed QA cases | 78 tests passed, 707 assertions. A separate copy included only the three API test files from [PR #16](https://github.com/zubaria154/Campuscare/pull/16) at `9b78fda`. Those files are excluded from this branch |

**Client compatibility.** The [initial browser run](https://github.com/zubaria154/Campuscare/actions/runs/52672116686) returned 500 for a signed-out issue list. A local probe reproduced 500 with `Accept: */*` and 401 with `Accept: application/json`. The local Swagger client requests JSON explicitly. The final browser run verified 401. On this fix branch, Laravel skips the web login redirect for API requests and renders API exceptions as JSON. The [HTTP checks](verify.sh) also test wildcard and missing headers directly so Swagger’s settings cannot hide a regression.

The API run exercises an isolated backend. It does not measure code coverage, exercise the integrated Vue application or establish deployment readiness. The QA comparison uses Tang’s proposed corrections to the tests in [PR #10](https://github.com/zubaria154/Campuscare/pull/10).
