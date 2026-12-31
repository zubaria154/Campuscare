# CampusCare database and backend installation

Paul's integration branch keeps PR #22's Laravel API, Sanctum sessions, Vue client and MySQL 8.4 schema. Use a dedicated clone and a fresh Bash shell without exported database or Compose settings. Leave any existing team checkout and volumes in place.

## 1. Verify the integration in isolation

Install Git, Docker with Compose v2, PHP 8.3 or 8.4 with PDO MySQL, PDO SQLite, mbstring, XML and fileinfo, Composer 2, MySQL 8.4 clients (`mysql` and `mysqldump`), OpenSSL, tar, gzip and curl. Use GNU `sha256sum` and `stat` for the Compose restore check.

```bash
git clone --single-branch --branch integration/paul-database-backend \
  https://github.com/zubaria154/Campuscare.git CampusCare-integration
cd CampusCare-integration
mkdir -p bootstrap/cache storage/app/private/reports storage/logs \
  storage/framework/{views,sessions,cache/data}
composer install --no-interaction --prefer-dist
composer check-platform-reqs
bash scripts/test-mysql84.sh
```

Run this before creating `.env`. The runner refuses `.env`, `.env.testing` or cached configuration. It starts its own MySQL 8.4 container on a random loopback port, tests schema upgrades and rollback, checks indexes and query plans, runs PHPUnit on MySQL and verifies recovery. The default PHPUnit configuration uses SQLite. See [API and QA testing](testing.md) for Postman, Swagger and the other checks.

The final recovery success line should read `All 14 tables and private photo match after recovery. Source unchanged.` The runner deletes its temporary database, files and dump on exit. Use step 4 for a retained demo dump.

## 2. Start a private local demo

Leave port 8080 free. The following creates a new, protected `.env` with a unique Compose project name and randomly generated keys. Stop if any command fails. Keep the file private and retain it for this project's volumes.

```bash
(
  set -eC
  umask 077
  test ! -e .env
  {
    grep -Ev '^(APP_KEY|DB_PASSWORD|MYSQL_ROOT_PASSWORD)=' .env.example
    printf '\nCOMPOSE_PROJECT_NAME=ccdemo-%s\n' "$(openssl rand -hex 6)"
    printf 'APP_KEY=base64:%s\n' "$(openssl rand -base64 32)"
    printf 'DB_PASSWORD=%s\nMYSQL_ROOT_PASSWORD=%s\n' \
      "$(openssl rand -hex 24)" "$(openssl rand -hex 24)"
  } > .env
  docker compose up --build -d --wait
  docker compose exec -T api php artisan migrate --no-interaction
  docker compose exec -T api php artisan migrate:status
  curl -fsS --retry 5 --retry-connrefused http://127.0.0.1:8080/api/v1/health
)
```

Expect six applied migrations and a JSON health response with `status` equal to `ok`. The API connects internally to `db:3306` as `campuscare`. The web service exposes only the loopback address.

## 3. Load synthetic data

On this new database choose either the team's default `DatabaseSeeder` or Paul's opt-in `CampusDemoSeeder`. For the example below use only the latter. Enter a unique temporary password of 12–72 ASCII characters at the hidden prompt. It applies to the five local demo accounts and stays out of shell history.

```bash
(
  set -eo pipefail
  read -rs -p 'Temporary demo password ' demo_password
  printf '\n'
  printf '%s\n' "$demo_password" | docker compose exec -T api sh -ec '
    IFS= read -r CAMPUSCARE_DEMO_PASSWORD
    export CAMPUSCARE_DEMO_PASSWORD
    exec php artisan db:seed --class=CampusDemoSeeder --no-interaction
  '
)
```

The seeder skips existing demo accounts or departments and never resets their passwords. To keep the dump free of login activity, complete step 4 before signing in at [CampusCare](http://127.0.0.1:8080/). Try `aina@demo.campuscare.test` as a student, `network@demo.campuscare.test` as staff or `admin@demo.campuscare.test` as an administrator.

## 4. Save and verify a clean demo dump

Keep writes paused while capturing the database and private uploads. Use only trusted snapshots.

```bash
snapshot=$(bash scripts/backup.sh) &&
  printf 'SQL dump at %s/database.sql.gz\n' "$snapshot" &&
  bash scripts/verify-backup.sh "$snapshot"
```

The host directory `backups/snapshot-…/` holds `database.sql.gz`, `uploads.tar.gz` and `SHA256SUMS`. The verifier checks both checksums, imports into a temporary network-isolated MySQL container and checks attachment paths and sizes. For this fresh synthetic seed, look for a `PASS` line with counts beginning `5 7 27` for users, issues and history. Record the snapshot ID, counts and verification output. Keep all archives private. Even demo dumps contain password hashes.

Stop the demo with `docker compose down`. Its volumes persist. Avoid `down -v`.

### Alternative for a host PHP installation

The Artisan snapshot format includes an additional `inventory.json`. Keep it separate from Compose snapshots. Use host PHP with MySQL clients, a local or testing environment, TCP on `127.0.0.1`, a non-root source account and no database URL or socket override. Provision an empty `campuscare_restore_demo` schema and a separate non-root user with CREATE, SELECT, INSERT, ALTER, INDEX, REFERENCES and LOCK TABLES on that schema only. Supply `CAMPUSCARE_RESTORE_USERNAME` and `CAMPUSCARE_RESTORE_PASSWORD` through the private process environment.

```bash
id=$(php artisan campus:backup) &&
  php artisan campus:restore "$id" campuscare_restore_demo "--confirm=$id"
```

Find the dump at `storage/backups/<id>/database.sql.gz` and the recovered files in `storage/backups/restored-campuscare_restore_demo/reports/`. The restore requires the matching snapshot ID and refuses a populated target.

## Upgrading an existing PR #22 copy

Pause writes, verify a backup and rehearse on a restored copy. Check `php artisan migrate:status` first. After PR #22's four migrations, only `000005` and `000006` should be pending. Run `php artisan migrate` on that copy without seeding. The first adds full-text search on issue titles and descriptions. The second adds `issues_student_queue` and `issues_staff_queue`. Allow time and disk space for MySQL to build the indexes.

Use the isolated runner for rollback testing. Use `php artisan migrate:rollback --step=2` only on a disposable copy after confirming these two migrations were the last two applied. A plain rollback may undo an entire batch. Avoid `migrate:fresh` and `migrate:reset` on databases with data to keep.
