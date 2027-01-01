# CampusCare database and API handoff

**Paul (Do Sian Pau) · Database and backend · Week 4 · 1 January 2027**

[ERD](../database-erd.md) · [Week 3 workflow](../issue-api-week3.md) · [Installation](installation.md) · [API guide](api.md) · [Test instructions](testing.md) · [Postman collection](campuscare.postman_collection.json)

## Which API to use

The [group baseline](https://github.com/zubaria154/Campuscare/tree/322554685b273e4a6e6f36f1afca88c5a5593720) includes the issue workflow, search, dashboards, audit logging, guest response fix and [QA corrections in #28](https://github.com/zubaria154/Campuscare/pull/28). Its [OpenAPI document](openapi.yaml) describes 22 operations on 17 paths.

[Tang’s proposed #27](https://github.com/zubaria154/Campuscare/pull/27) adds a personal inbox, UUID-based read acknowledgement and private channel authorization. The [preview specification](openapi-pr27.yaml) references the shared operations and adds three more. It requires the same six migrations. This branch contains only the documentation and verification changes. To check the proposed backend, follow [the separate checkout instructions](testing.md#check-the-two-snapshots-independently).

## Feedback update

[Reporter ratings](api.md#feedback-and-ratings) add one operation to the original handoff.
For this branch use the [feedback verification results](testing.md#feedback-verification).
The figures below document the earlier runs.

## Verification

All four jobs passed in [GitHub Actions run 53065382571](https://github.com/zubaria154/Campuscare/actions/runs/53065382571) using the handoff files from [4478be1](https://github.com/zubaria154/Campuscare/commit/4478be1ef80e750855a26b5aa74747b47d97f9cd). The jobs tested two pinned application snapshots on disposable MySQL 8.4.13 instances with Laravel 12.78.0 and PHP 8.3.6. The temporary workflow only ran on this branch. The commands in [testing.md](testing.md) reproduce the checks without that workflow.

| Check | develop at `3225546` | PR #27 at `ffe2bc8` |
| --- | --- | --- |
| MySQL PHPUnit | [83 tests, 730 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53065382571/job/164320057548) | [87 tests, 757 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53065382571/job/164320057980) |
| Postman via Newman 6.2.3 | [53 requests, 93 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53065382571/job/164320058014) | [63 requests, 106 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53065382571/job/164320057940) |
| Successful operations compared with Laravel and both OpenAPI files | 22 of 22 | 25 of 25 |
| Response validation | 51 JSON responses, 1 PNG, 1 empty response | 59 JSON responses, 1 PNG, 3 empty responses |
| Swagger UI in Chrome 158 | 22 operations rendered, 3 live reads | 25 operations rendered, 4 live reads |

Both builds passed the populated database upgrade, seeding, rollback, search and queue checks. The verifier checked 12 application tables, 100 application columns, 18 foreign keys and 17 expected indexes. Recovery matched all 14 tables including the framework tables and restored the private report photo byte for byte. The source stayed unchanged.

Swagger UI executed health and department requests (200), a signed-out issue request (401) and, on the preview, a signed-out inbox request (401). Separate HTTP checks confirmed a JSON 401 with a wildcard or absent Accept header. The collection verified that only changed edits produced an audit entry and that logout left no active test tokens.

The preview also checked that students receive no private staff note, another account cannot acknowledge their notification, repeated reads change the count only once and only the caller’s private channel can be authorized. The test used local channel signing and discarded queued pushes. Live WebSocket delivery between browsers, deployment and code coverage require separate checks.

## Earlier evidence

The [original #21 run](https://github.com/zubaria154/Campuscare/actions/runs/52676575142) verified the wildcard fix on the earlier backend. The two snapshots tested above include the integrated QA cases and the optional notification implementation respectively.
