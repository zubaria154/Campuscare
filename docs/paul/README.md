# CampusCare database and API handoff

**Paul (Do Sian Pau) · Database and backend · Week 4 · 1 January 2027**

[ERD](../database-erd.md) · [Week 3 workflow](../issue-api-week3.md) · [Installation](installation.md) · [API guide](api.md) · [Test instructions](testing.md) · [Postman collection](campuscare.postman_collection.json)

## Which API to use

This branch combines [Paul’s ERD and API guide](https://github.com/zubaria154/Campuscare/pull/29) with the [feedback API](https://github.com/zubaria154/Campuscare/pull/30). The [base specification](openapi.yaml) describes 23 operations on 18 paths, including one rating per resolved or closed report from the original student reporter.

With [Tang’s #27](https://github.com/zubaria154/Campuscare/pull/27), the [notification preview](openapi-pr27.yaml) references every shared path and adds three operations for 26 operations on 21 paths. Use [the isolated preview instructions](testing.md#reproduce-the-notification-preview) to test that combination without switching branches. Both versions use the same schema.

## Feedback update

[Feedback submissions](api.md#feedback-and-ratings) leave the report status and history unchanged. When notifications are installed, a successful rating generates an `issue.feedback` inbox entry. Its data contains only the issue ID and status. A rejected or repeated submission creates no notification.

## Verification

Follow [the test guide](testing.md#feedback-verification) for both builds. It includes the expected operation counts, the MySQL 8.4 recovery drill and the Postman and Swagger checks.

## Earlier evidence

- [PR #29 verification](https://github.com/zubaria154/Campuscare/actions/runs/53065382571) covered the API before reporter feedback.
- [PR #30 verification](https://github.com/zubaria154/Campuscare/actions/runs/53070622948) used a temporary path reference in its preview. This branch stores that reference directly in the notification specification.
- [PR #21 verification](https://github.com/zubaria154/Campuscare/actions/runs/52676575142) covered guest errors with wildcard and missing Accept headers.
