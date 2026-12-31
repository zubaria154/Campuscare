# Test the integrated database and API

Follow [installation](installation.md) through Composer installation in a clean clone. Run these checks **before** creating a local environment file. The scripts require a disposable checkout, a free loopback port 8184, Docker, PHP, Composer dependencies and the MySQL clients. For the HTTP suite install Node 22, npm and Chrome. The runners generate their own credentials and clean up their own containers and temporary storage.

## 1. Prove the database upgrade and recovery

```bash
bash scripts/test-mysql84.sh
```

The runner checks the populated schema upgrade and rollback, a clean six-migration install, repeatable seeds, foreign keys, indexes and query plans. It runs PHPUnit against MySQL 8.4 without the team's SQLite bootstrap, rejects skipped tests, then compares all table rows and private photo bytes after restoring into a separate database. Refusing an unconfirmed, corrupt, in-place or repeated restore is part of the test.

## 2. Exercise Postman and Swagger together

```bash
CHECK_SWAGGER_UI=1 bash docs/paul/verify.sh
```

This starts a local HTTP server, MySQL 8.4 and Redis. The runner checks guest requests with wildcard and missing Accept headers, renders [the shared OpenAPI document](../openapi.yaml) in Chrome and exercises three real GET requests in Swagger UI. It then runs the [Postman collection](campuscare.postman_collection.json) through Newman. The tests compare Laravel's routes with the specification, require a successful call to every operation, validate response bodies and check stored edits, deletes and tokens. No passwords or session cookies are stored in the collection.

Run the collection in order. The automated runner supplies the disposable demo password as a private environment variable named `demoPassword`, prepares `probe.png` in the working directory, and uses a fresh cookie jar. It sets the origin to `http://127.0.0.1:8184`. The collection creates, edits and deletes synthetic records. Keep it separate from team data. The optional PHP router reads `SWAGGER_UI_DIST` from the script and permits interactive GET requests only. The Compose reference at `/api-docs/` remains read-only.

For a quick check without Docker, run `bash docs/paul/verify.sh --sqlite`. This skips the Redis live-ticket request and cannot validate MySQL-specific behavior. Omitting `CHECK_SWAGGER_UI=1` skips Chrome.

## 3. Check the session workflow

```bash
vendor/bin/phpunit --do-not-cache-result --fail-on-skipped tests/Integration
vendor/bin/phpunit --do-not-cache-result --fail-on-skipped
```

The test bootstrap forces in-memory SQLite and generates an ephemeral application key for these session checks. The focused checks are part of the full suite. These cases adapt the earlier QA scenarios from PRs #10 and #16 to PR #22's session login, student approval, owner edits, status transitions and administrator deletion rules. They also check that rejected and repeated changes do not add duplicate audit records. The previous bearer-token suite uses a different contract and is not directly comparable.

The [integration workflow](../../.github/workflows/paul-integration.yml) runs only on pushes to this integration branch. Its disposable Compose job also exercises the existing account, report and repair Cypress specs and the team's two-client live-update check. The release and submission-document checks remain separate.
