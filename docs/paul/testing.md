# Test the CampusCare API

Use the disposable runner for repeatable evidence. To explore the endpoints yourself, follow the [local installation guide](installation.md), then choose Postman or Swagger UI below. The demo contains only synthetic accounts and reports.

## Feedback verification

[Run 53070622948](https://github.com/zubaria154/Campuscare/actions/runs/53070622948) tested
[8362094](https://github.com/zubaria154/Campuscare/commit/8362094434bfe2b7d8c9ac3e558d193b85ccd30a)
on disposable MySQL 8.4.13 databases with PHP 8.3.6, Laravel 12.78.0, Newman 6.2.3 and Chrome 158.
Use these counts for the [feedback API](api.md#feedback-and-ratings). They replace the pre-feedback
counts in the original handoff instructions below. Run the entire collection in order.

| Check | Feedback on develop `3225546` | Feedback with #27 `ffe2bc8` |
| --- | --- | --- |
| PHPUnit on MySQL | [89 tests, 830 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53070622948/job/164337010248) | [93 tests, 864 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53070622948/job/164337010344) |
| Postman | [66 requests, 113 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53070622948/job/164337010307) | [76 requests, 126 assertions](https://github.com/zubaria154/Campuscare/actions/runs/53070622948/job/164337009897) |
| Successful operations checked against OpenAPI | 23 of 23 | 26 of 26 |
| Swagger UI in Chrome | 23 rendered, 4 requests | 26 rendered, 5 requests |
| Database recovery | All 14 tables and private photo matched | All 14 tables and private photo matched |

Swagger UI submitted the example as a guest and received the expected JSON 401. Newman verified
the reporter's 201, unchanged data after a duplicate 409, detail visibility and dashboard totals.
The database check confirmed one review with the original author and comment. The separate Axios
check used the existing frontend client against a disposable SQLite demo.

### Reproduce the notification preview

Use the commands in section 1 for the feedback branch alone. The preview used a temporary source
tree with Tang’s [#27](https://github.com/zubaria154/Campuscare/pull/27) and the test tools from
[Paul’s #29](https://github.com/zubaria154/Campuscare/pull/29). Neither PR is a runtime dependency.
The preview specification from #29 predates feedback, so the test copy adds the feedback path
reference. The notification tests cover private inbox rows and signing, without external WebSocket delivery.

If #29 lands alongside this feature, keep the reporter-only rating rule in the ERD. The older
snapshot says no submission endpoint exists. Include the feedback path in the combined preview as shown below.

From a full clone with the three commits available, run the following in Bash. Only the temporary
export receives the preview changes. Remove that directory after testing.

```bash
(
  set -euo pipefail
  preview=$(mktemp -d)
  printf 'Testing in %s\n' "$preview"
  feature=8362094434bfe2b7d8c9ac3e558d193b85ccd30a
  app=$(git merge-tree --write-tree "$feature" ffe2bc8ea7a7b64070bf118b90e94b407708c2a8)
  docs=$(git merge-tree --write-tree "$feature" 6c6f4d00b21bc185c4a22724fa8d9997bf257c05)
  git archive "$app" | tar -x -C "$preview"
  git archive "$docs" docs/paul | tar -x -C "$preview"
  cd "$preview"
  python3 - <<'PYTHON'
from pathlib import Path
spec = Path('docs/paul/openapi-pr27.yaml')
anchor = '  /issues/{issue}/history:'
entry = '  /issues/{issue}/feedback:\n    $ref: "./openapi.yaml#/paths/~1issues~1{issue}~1feedback"\n'
spec.write_text(spec.read_text().replace(anchor, entry + anchor))
PYTHON
  composer install --no-interaction --prefer-dist
  composer check-platform-reqs
  bash scripts/test-week5.sh
  CHECK_SWAGGER_UI=1 bash docs/paul/verify.sh
)
```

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

The [runner](verify.sh) detects the notification controller and validates the complete Laravel route list against both specifications. A partially installed API fails the comparison. The test uses a restricted database account on a disposable server. Always start with the matching locked PHP dependencies.

### Check the two snapshots independently

Run the commands above on this branch for the 22-operation baseline. To verify [Tang’s proposed changes](https://github.com/zubaria154/Campuscare/pull/27) without switching branches, start from the root of this branch in a clean checkout. The following creates a separate temporary directory and checks the exact reviewed commit. It copies only the handoff files into that directory.

```bash
(
  set -eu
  preview=$(mktemp -d)
  git clone --no-checkout https://github.com/zubaria154/Campuscare.git "$preview/app"
  git -C "$preview/app" checkout --detach ffe2bc8ea7a7b64070bf118b90e94b407708c2a8
  cp -R docs/paul/. "$preview/app/docs/paul/"
  cd "$preview/app"
  test -f app/Http/Controllers/NotificationController.php
  composer install --no-interaction --prefer-dist
  CHECK_SWAGGER_UI=1 bash docs/paul/verify.sh
  bash scripts/test-week5.sh
)
```

The automated preview uses an ephemeral signing secret and Laravel's null queue. It verifies channel authorization locally and discards queued pushes. No Pusher subscription or live WebSocket connection is needed. A separate staging test is required for delivery between browsers.

Before running the collection, the script sends two guest requests directly to `GET /api/v1/issues`. One sends `Accept: */*` and the other omits `Accept`. Both must return a JSON 401 with the unauthenticated message. These checks run separately from Postman and Swagger UI.

## 2. Inspect the Postman collection

The [Postman v2.1 collection](campuscare.postman_collection.json) runs through Newman 6.2.3 in the automated check. To reproduce the requests interactively, use a **fresh local demo** with only the seven seeded reports. Start the server in the installation guide. The collection creates a test student and a report, advances and soft-deletes that report, and logs the test users out. Do not run it against a team or production database.

1. Import the collection in a private local Postman workspace. Keep the default origin `http://127.0.0.1:8184` and the API base `{{origin}}/api/v1`.
2. Create a local environment and set the private value of `demoPassword` to the temporary classroom password used while seeding. Use a hex password from `openssl rand -hex 20` when setting up the demo so JSON interpolation needs no escaping. Do not sync, export or commit this value.
3. Set Postman's working directory to a private temporary folder. Run the following command from the repository root to create the tiny test photo. Select that folder in Postman. If prompted, select `probe.png` for the photo field of “Student submits a private photo”.
4. Run the **entire collection once in order** in Collection Runner. Leave every request enabled. On the baseline, leave the environment variable `realtime` unset. For the #27 preview with local signing enabled, set it to `true`. Use the automated runner above to configure isolated signing and queue handling. Run-scoped variables carry tokens, IDs and the signed path. Individual sends do not preserve those variables across requests.
5. Expect 53 requests and 93 assertions on the baseline, or 63 requests and 106 assertions on the preview. These include deliberate 401, 403, 404, 409 and 422 responses. The additional requests check inbox visibility, UUID ownership, repeated reads, unread counts and channel access. Clear the local password after testing. Avoid sharing raw request histories or exports that contain tokens, signed links or credentials.

```bash
photo_dir=$(mktemp -d)
php -r 'file_put_contents($argv[1], base64_decode("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII="));' "$photo_dir/probe.png"
printf 'Postman working directory: %s\n' "$photo_dir"
```

For a manual run of the ten additional requests on a fresh local #27 demo, stop the ordinary PHP server first. Start a disposable signing session in the demo directory with the command below. Keep the demo's database settings unchanged. Stop the process with Ctrl+C when finished.

```bash
BROADCAST_CONNECTION=pusher QUEUE_CONNECTION=null \
  PUSHER_APP_ID=123 PUSHER_APP_KEY=local PUSHER_APP_CLUSTER=mt1 \
  PUSHER_APP_SECRET="$(openssl rand -hex 32)" PUSHER_HOST=127.0.0.1 PUSHER_PORT=1 \
  php -d variables_order=EGPCS -S 127.0.0.1:8184 -t public public/index.php
```

## 3. Explore Swagger UI locally

Use the same demo checkout. Stop the ordinary PHP development server with Ctrl+C first. The local server selects [the baseline](openapi.yaml) or [the #27 preview](openapi-pr27.yaml) for the installed backend. Keep both files together so Swagger UI can resolve the shared paths. It adds no production routes. No hosted validator is used.

```bash
ui=$(mktemp -d)
npm install --prefix "$ui" --no-save --no-audit --no-fund --ignore-scripts swagger-ui-dist@5.36.0
SWAGGER_UI_DIST="$ui/node_modules/swagger-ui-dist" \
  php -S 127.0.0.1:8184 -t public docs/paul/swagger.php
```

Open [local Swagger UI](http://127.0.0.1:8184/). Expand **GET /health**, select **Try it out**, then **Execute**. Repeat for **GET /departments**. An unauthenticated **GET /issues** should return 401. To explore protected calls, sign in with a demo account via **POST /auth/login**, paste just the returned token into **Authorize**, then run the [queue example](api.md#filters-dashboard-and-sla). Revoke the token through **POST /auth/logout**, clear the authorization and stop the server.

## 4. Interpret the results

- **Coverage of API operations.** [The contract runner](contract.cjs) compares the Laravel route list with the OpenAPI methods and paths, excluding implicit HEAD methods. It requires at least one 2xx result per operation. It also checks the status, MIME type and response schema, exact photo bytes and every empty 204 body, including repeated notification reads. This metric measures routes exercised. The assignment's code coverage requirement needs a separate coverage report.
- **Data integrity.** [Database checks](check-data.php) require exactly two edit audit records containing the correct actor, report, status and changed field names. An unchanged retry and the rejected post-assignment edit add none. All seven demo reports remain, the test report is soft deleted and no tokens remain.
- **Reproducibility.** For 401 after approval, log in again. For 429, wait for the rate limit to reset. For incorrect fixture counts, start another fresh disposable database. The demo seeder deliberately preserves existing accounts. Never reset a shared database to fix a test.

See the [recorded results](README.md#verification) for exact counts and run links.
