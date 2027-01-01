# Test the CampusCare API

Use the disposable runner for repeatable evidence. To explore the endpoints yourself, follow the [local installation guide](installation.md), then choose Postman or Swagger UI below. The demo contains only synthetic accounts and reports.

## Feedback verification

The [assignment directory](api.md#assignment-directory) builds on [#31](https://github.com/zubaria154/Campuscare/pull/31), which combines the documentation from [#29](https://github.com/zubaria154/Campuscare/pull/29) and the reporter API from [#30](https://github.com/zubaria154/Campuscare/pull/30). The preview adds [Tang’s #27](https://github.com/zubaria154/Campuscare/pull/27) at `ffe2bc8`. Both builds use the same six migrations.

The [contract check](contract.cjs) resolves both specifications on every run and verifies that each shared path has the same definition. It then checks the active specification and the team OpenAPI document against Laravel. The [Chrome check](swagger-smoke.cjs) counts all rendered operations, including the feedback form, and compares them with the route registry.

| Expected result | Directory build | With #27 |
| --- | --- | --- |
| Operations and paths | 24 operations on 19 paths | 27 operations on 22 paths |
| Newman | 73 requests, 122 assertions | 83 requests, 135 assertions |
| Live Swagger UI requests | 5 | 6 |

Chrome calls `GET /directory` as a guest and verifies a 401 without staff details. Newman checks guest, pending, student, staff and admin access. It selects a staff member by department and sends both returned IDs to the assignment endpoint. It checks the saved assignee and SLA hours.

Chrome submits a guest rating and expects JSON 401. Newman checks a successful reporter submission (201), duplicate rejection (409), the saved review and dashboard totals. The database check confirms one unchanged review after retry and soft deletion. See [the recorded results](README.md#verification).

## 1. Run the checks on MySQL 8.4

Use a **fresh checkout** without a local `.env` or cached configuration. Use Bash, PHP with PDO MySQL and SQLite, Composer 2, Node.js 22 with npm, curl, OpenSSL and Docker. For the browser check, install Google Chrome. Leave local port 8184 free. The tests download pinned direct test tools into temporary storage.

```bash
composer install --no-interaction --prefer-dist
composer check-platform-reqs
CHECK_SWAGGER_UI=1 bash docs/paul/verify.sh
```

The script starts a temporary MySQL 8.4 container on a loopback-only port. It checks the server version, confirms an empty schema and uses a separate non-root account with the grants in the guide. Then it applies six migrations and loads only CampusDemoSeeder. The script starts the PHP server, exercises Swagger UI when requested, runs the collection and checks the database. It stops the server and removes its own container, volumes, files and generated credentials on exit.

| Command from the repository root | Scope |
| --- | --- |
| `bash docs/paul/verify.sh` | MySQL 8.4, Postman and OpenAPI response validation without a browser |
| `bash docs/paul/verify.sh --sqlite` | Quick local run on temporary SQLite without Docker |
| `vendor/bin/phpunit --do-not-cache-result` | Default backend tests using in-memory SQLite |
| `bash scripts/test-week5.sh` | Separate MySQL 8.4 schema, PHPUnit and restore drill. Requires Docker, mysql, mysqldump, tar and gzip. See [recovery prerequisites](../database-week5.md#run-the-checks) |

### Reproduce the notification preview

Run the commands above in a clean checkout of this branch to verify the directory build. For the combined build, use Bash and Git 2.38 or newer in a full clone with the commit from #27 available. The following exports an isolated tree without checking out or updating either source branch. The preview uses the committed specifications unchanged. To include [Phyu’s #32](https://github.com/zubaria154/Campuscare/pull/32) as well, use `5d9c16e8909b71bf3c17c2eaca989061030860ea` for `notifications` below. That commit includes the same #27 backend.

```bash
(
  set -euo pipefail
  notifications=ffe2bc8ea7a7b64070bf118b90e94b407708c2a8
  tree=$(git merge-tree --write-tree HEAD "$notifications")
  preview=$(mktemp -d)
  trap 'rm -rf -- "$preview"' EXIT
  git archive "$tree" | tar -x -C "$preview"
  test -f "$preview/app/Http/Controllers/NotificationController.php"
  cmp docs/paul/openapi.yaml "$preview/docs/paul/openapi.yaml"
  cmp docs/paul/openapi-pr27.yaml "$preview/docs/paul/openapi-pr27.yaml"
  cd "$preview"
  composer install --no-interaction --prefer-dist
  composer check-platform-reqs
  bash scripts/test-week5.sh
  CHECK_SWAGGER_UI=1 bash docs/paul/verify.sh
)
```

The [runner](verify.sh) selects the notification preview when the notification controller is present. It uses a temporary signing secret and Laravel’s null queue to verify private channel access without sending pushes. Live delivery requires a separate staging test with two signed-in sessions.

Before running the collection, the script sends two guest requests directly to `GET /api/v1/issues`. One sends `Accept: */*` and the other omits `Accept`. Both must return a JSON 401 with the unauthenticated message. These checks run separately from Postman and Swagger UI.

## 2. Inspect the Postman collection

The [Postman v2.1 collection](campuscare.postman_collection.json) runs through Newman 6.2.3 in the automated check. To reproduce the requests interactively, use a **fresh local demo** with only the seven seeded reports. Start the server in the installation guide. The collection creates a test student and a report, advances and soft-deletes that report, and logs the test users out. Do not run it against a team or production database.

1. Import the collection in a private local Postman workspace. Keep the default origin `http://127.0.0.1:8184` and the API base `{{origin}}/api/v1`.
2. Create a local environment and set the private value of `demoPassword` to the temporary classroom password used while seeding. Use a hex password from `openssl rand -hex 20` when setting up the demo so JSON interpolation needs no escaping. Do not sync, export or commit this value.
3. Set Postman's working directory to a private temporary folder. Run the following command from the repository root to create the tiny test photo. Select that folder in Postman. If prompted, select `probe.png` for the photo field of “Student submits a private photo”.
4. Run the **entire collection once in order** in Collection Runner. Leave every request enabled. On the directory build, leave the environment variable `realtime` unset. For the #27 preview with local signing enabled, set it to `true`. Use the automated runner above to configure isolated signing and queue handling. Run-scoped variables carry tokens, IDs and the signed path. Individual sends do not preserve those variables across requests.
5. Expect 73 requests and 122 assertions on the directory build, or 83 requests and 135 assertions on the preview. These include deliberate 401, 403, 404, 409 and 422 responses. The additional requests check inbox visibility, UUID ownership, repeated reads, unread counts and channel access. Clear the local password after testing. Avoid sharing raw request histories or exports that contain tokens, signed links or credentials.

```bash
photo_dir=$(mktemp -d)
php -r 'file_put_contents($argv[1], base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII="));' "$photo_dir/probe.png"
printf 'Postman working directory: %s\n' "$photo_dir"
```

For a manual run of the ten additional requests on a fresh local feedback demo with #27 installed, stop the ordinary PHP server first. Start a disposable signing session in the demo directory with the command below. Keep the demo's database settings unchanged. Stop the process with Ctrl+C when finished.

```bash
BROADCAST_CONNECTION=pusher QUEUE_CONNECTION=null \
  PUSHER_APP_ID=123 PUSHER_APP_KEY=local PUSHER_APP_CLUSTER=mt1 \
  PUSHER_APP_SECRET="$(openssl rand -hex 32)" PUSHER_HOST=127.0.0.1 PUSHER_PORT=1 \
  php -d variables_order=EGPCS -S 127.0.0.1:8184 -t public public/index.php
```

## 3. Explore Swagger UI locally

Use the same demo checkout. Stop the ordinary PHP development server with Ctrl+C first. The local server selects [the directory specification](openapi.yaml) or [the #27 preview](openapi-pr27.yaml) for the installed backend. Keep both files together so Swagger UI can resolve the shared paths. It adds no production routes. No hosted validator is used.

```bash
ui=$(mktemp -d)
npm install --prefix "$ui" --no-save --no-audit --no-fund --ignore-scripts swagger-ui-dist@5.36.0
SWAGGER_UI_DIST="$ui/node_modules/swagger-ui-dist" \
  php -S 127.0.0.1:8184 -t public docs/paul/swagger.php
```

Open [local Swagger UI](http://127.0.0.1:8184/). Expand **GET /health**, select **Try it out**, then **Execute**. Repeat for **GET /departments**. Both **GET /issues** and **GET /directory** should return 401 for a guest. To check feedback without changing data, leave the session signed out and execute **POST /issues/{issue}/feedback** with issue ID `1` and the example JSON. Expect 401. With #27 installed, **GET /notifications** also returns 401 for a guest. To explore protected calls, sign in with a demo account via **POST /auth/login**, paste just the returned token into **Authorize**, then run the [queue example](api.md#filters-dashboard-and-sla). As an admin, execute **GET /directory**, select an ID from `departments` and repeat with `department_id`. Every returned staff entry must belong to that department. A student or staff token must receive 403. Revoke the token through **POST /auth/logout**, clear the authorization and stop the server.

## 4. Interpret the results

- **Coverage of API operations.** [The contract runner](contract.cjs) compares the Laravel route list with the OpenAPI methods and paths, excluding implicit HEAD methods. It requires at least one 2xx result per operation. It also checks the status, MIME type and response schema, exact photo bytes and every empty 204 body, including repeated notification reads. This metric measures routes exercised. The assignment's code coverage requirement needs a separate coverage report.
- **Data integrity.** [Database checks](check-data.php) require exactly two edit audit records containing the correct actor, report, status and changed field names. An unchanged retry and the rejected post-assignment edit add none. All seven demo reports remain, the test report is soft deleted and no tokens remain.
- **Reproducibility.** For 401 after approval, log in again. For 429, wait for the rate limit to reset. For incorrect fixture counts, start another fresh disposable database. The demo seeder deliberately preserves existing accounts. Never reset a shared database to fix a test.

See the [recorded results](README.md#verification) for exact counts and run links.
