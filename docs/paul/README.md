# CampusCare database and API handoff

**Paul (Do Sian Pau) · Database and backend · Week 4 · 1 January 2027**

[ERD](../database-erd.md) · [Week 3 workflow](../issue-api-week3.md) · [Installation](installation.md) · [API guide](api.md) · [Test instructions](testing.md) · [Postman collection](campuscare.postman_collection.json)

## Which API to use

The [admin assignment directory](api.md#assignment-directory) builds on [#31](https://github.com/zubaria154/Campuscare/pull/31), which combines [Paul’s ERD and API guide](https://github.com/zubaria154/Campuscare/pull/29) with the [feedback API](https://github.com/zubaria154/Campuscare/pull/30). The [base specification](openapi.yaml) describes 24 operations on 19 paths, including one rating per resolved or closed report from the original student reporter.

With [Tang’s #27](https://github.com/zubaria154/Campuscare/pull/27), the [notification preview](openapi-pr27.yaml) references every shared path and adds three operations for 27 operations on 22 paths. Use [the isolated preview instructions](testing.md#reproduce-the-notification-preview) to test that combination without switching branches. Both versions use the same schema.

## Assignment screen

Use `GET /api/v1/directory` to fill the department and staff selectors. Only an active admin can load the list. Use `staff[].id` as `assigned_to` and the matching `department_id` to assign an acknowledged issue. The [Axios example](api.md#assignment-directory) covers empty departments and stale selections. The frontend remains a separate task.

## Feedback update

[Feedback submissions](api.md#feedback-and-ratings) leave the report status and history unchanged. When notifications are installed, a successful rating generates an `issue.feedback` inbox entry. Its data contains only the issue ID and status. A rejected or repeated submission creates no notification.

## Verification

[GitHub Actions run 53148559693](https://github.com/zubaria154/Campuscare/actions/runs/53148559693) passed all four jobs on [`6c7473c`](https://github.com/zubaria154/Campuscare/commit/6c7473caf4f014550b238058090069aef724e42d). The directory build includes `develop` at [`6ad3f2a`](https://github.com/zubaria154/Campuscare/commit/6ad3f2a519e571fcb3f3f7a3057f1caaeb690c05) and #31. The second build added [Phyu’s #32 at `5d9c16e`](https://github.com/zubaria154/Campuscare/commit/5d9c16e8909b71bf3c17c2eaca989061030860ea) in a temporary copy. That commit already includes [Tang’s #27 at `ffe2bc8`](https://github.com/zubaria154/Campuscare/commit/ffe2bc8ea7a7b64070bf118b90e94b407708c2a8). The tests used the same Postman collection and Swagger files in both builds.

| Check | Directory build | With #27 and #32 |
| --- | --- | --- |
| PHPUnit on MySQL 8.4.13 | [93 tests, 885 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53148559693/job/164582325907) | [97 tests, 919 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53148559693/job/164582326205) |
| Postman via Newman 6.2.3 | [73 requests, 122 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53148559693/job/164582881177) | [83 requests, 135 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53148559693/job/164582326169) |
| OpenAPI 3.0.3 and Laravel | 24 of 24 operations matched and succeeded | 27 of 27 operations matched and succeeded |
| Swagger UI in Chrome 158 | 24 operations rendered, 5 requests | 27 operations rendered, 6 requests |
| Recovery | All 14 tables and the private photo matched | All 14 tables and the private photo matched |

Newman assigned a report with the technician and department IDs returned to an admin. The [feature tests](../../tests/Feature/AssignmentDirectoryTest.php) also confirmed that a disabled or transferred technician could no longer be assigned using the old selection. Chrome received a JSON 401 when a guest opened the directory. These checks cover the API. The Vue assignment screen still needs to be connected.

The [first directory Postman job](https://github.com/zubaria154/Campuscare/actions/runs/53148559693/job/164582326180) stopped while downloading the MySQL image with HTTP 502. Its retry passed on the same commit. Only documentation and removal of the temporary branch workflow followed the tested commit. Follow the [test guide](testing.md#feedback-verification) to repeat the run.

### Earlier feedback run for PR #31

[GitHub Actions run 53072680916](https://github.com/zubaria154/Campuscare/actions/runs/53072680916) passed all four jobs on [9910c91](https://github.com/zubaria154/Campuscare/commit/9910c912624e29f3bcb0aaddd18b2641c91cf182). The first build combines [#29 at 6c6f4d0](https://github.com/zubaria154/Campuscare/commit/6c6f4d00b21bc185c4a22724fa8d9997bf257c05) and [#30 at f7ac9e4](https://github.com/zubaria154/Campuscare/commit/f7ac9e4d64e34b4769fa30f398191dfd85397f63) with the corrected documentation and verification scripts. The second adds [#27 at ffe2bc8](https://github.com/zubaria154/Campuscare/commit/ffe2bc8ea7a7b64070bf118b90e94b407708c2a8) in a temporary checkout. The jobs compared both Swagger files, the Postman collection and the test scripts byte for byte against the committed files before testing.

| Check | Feedback build | Combined with #27 |
| --- | --- | --- |
| PHPUnit on MySQL 8.4.13 | [89 tests, 830 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53072680916/job/164343624229) | [93 tests, 864 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53072680916/job/164343623942) |
| Postman via Newman 6.2.3 | [66 requests, 113 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53072680916/job/164343624122) | [76 requests, 126 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53072680916/job/164343624282) |
| OpenAPI 3.0.3 and Laravel | 23 of 23 operations matched and succeeded | 26 of 26 operations matched and succeeded |
| Swagger UI in Chrome 158 | 23 operations rendered, 4 requests | 26 operations rendered, 5 requests |
| Responses validated | 64 JSON, 1 PNG, 1 empty | 72 JSON, 1 PNG, 3 empty |
| Recovery | All 14 tables and the private photo matched | All 14 tables and the private photo matched |

Both runs used Laravel 12.78.0 and PHP 8.3.6. Chrome submitted a guest rating and received the expected JSON 401. Newman verified an authorized submission, the duplicate conflict and the unchanged review. Both databases retained one rating for the test report after a retry and soft deletion.

The combined run checked inbox records and private channel authorization with local signing and a null queue. Live WebSocket delivery needs a separate staging test. In a separate SQLite regression check, restoring the old preview in a disposable copy correctly failed on the missing feedback path.

Use [the test guide](testing.md#feedback-verification) to reproduce the checks after removal of the temporary branch workflow.

## Earlier evidence

- [PR #29 verification](https://github.com/zubaria154/Campuscare/actions/runs/53065382571) covered the API before reporter feedback.
- [PR #30 verification](https://github.com/zubaria154/Campuscare/actions/runs/53070622948) used a temporary path reference in its preview. This branch stores that reference directly in the notification specification.
- [PR #21 verification](https://github.com/zubaria154/Campuscare/actions/runs/52676575142) covered guest errors with wildcard and missing Accept headers.
