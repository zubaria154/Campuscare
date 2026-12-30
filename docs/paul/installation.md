# Install the CampusCare database and API

Use this guide for a fresh local copy of Paul's Laravel backend. It includes the issue, comment and dashboard APIs through [PR #19](https://github.com/zubaria154/Campuscare/pull/19). The Vue client runs separately. Use [the API reference](api.md) for this branch. The original [architecture notes](../architecture.md) describe the earlier Docker scaffold on port 8080.

## 1. Prepare an isolated checkout

Use a clean Bash session on macOS or Linux, with Git, PHP 8.2+ (PHP 8.3 or 8.4 recommended), Composer 2, MySQL 8.4 server and client, OpenSSL and curl. Enable PHP's PDO MySQL, mbstring, fileinfo and XML extensions. The default PHPUnit suite also needs PDO SQLite. This setup uses file sessions, file cache and a synchronous queue, so no Redis or worker is needed.

```bash
git clone --branch docs/paul-database-api-handoff --single-branch \
  https://github.com/zubaria154/Campuscare.git CampusCare-handoff
cd CampusCare-handoff
umask 077
unset APP_ENV APP_KEY APP_URL DB_URL DB_SOCKET DB_HOST DB_PORT DB_CONNECTION
unset DB_DATABASE DB_USERNAME DB_PASSWORD LARAVEL_STORAGE_PATH
mkdir -p bootstrap/cache storage/app/private/reports storage/logs \
  storage/framework/{views,sessions,cache/data}
composer install --no-interaction --prefer-dist
composer check-platform-reqs
```

Run the rest of the setup from this directory. Stop if any command fails. Use the locked dependencies in `composer.lock`.

## 2. Create a private MySQL database

Start a separate local MySQL 8.4 instance. If you only need a disposable run, the [automated checks](testing.md) can create one with Docker. The example uses TCP port 3306. Adjust the port below if needed. Use an administrator of **that local instance** for provisioning only. Check the server before creating anything.

```bash
port=3306
mysql --protocol=TCP -h 127.0.0.1 -P "$port" -u root -p -e 'SELECT VERSION(), @@port'
```

Expect `8.4.x` and your selected port. The following block creates a new schema and a loopback-only application account. It writes the generated database password and application key to the ignored local `.env`. If the schema, account or configuration already exists, stop and use a fresh instance or checkout. Keep existing data intact.

```bash
(
  set -euo pipefail
  test ! -e .env && test ! -e bootstrap/cache/config.php || exit 1
  dbpass=$(openssl rand -hex 24)
  mysql --protocol=TCP -h 127.0.0.1 -P "$port" -u root -p <<SQL
CREATE DATABASE campuscarehandoff CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'cc_handoff'@'127.0.0.1' IDENTIFIED BY '$dbpass';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
  ON campuscarehandoff.* TO 'cc_handoff'@'127.0.0.1';
SQL
  set -C
  cat > .env <<ENV
APP_NAME=CampusCare
APP_ENV=local
APP_DEBUG=false
APP_KEY=
APP_URL=http://127.0.0.1:8184
LOG_CHANNEL=stderr
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=$port
DB_DATABASE=campuscarehandoff
DB_USERNAME=cc_handoff
DB_PASSWORD=$dbpass
SESSION_DRIVER=file
CACHE_STORE=file
QUEUE_CONNECTION=sync
ENV
  php artisan key:generate
  php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = $app['db']->connection();
echo json_encode($db->selectOne('SELECT DATABASE() AS db, VERSION() AS version,
    (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()) AS table_count')), PHP_EOL;
PHP
)
```

Confirm Laravel sees MySQL 8.4, database `campuscarehandoff` and **zero tables** before migrating. If a different target appears, check exported variables and cached settings. Never run the demo against a shared database.

## 3. Migrate and load the classroom data

```bash
php artisan migrate --no-interaction
php artisan migrate:status
```

Expect six migrations marked `Ran`. Use a temporary demo password of 12–72 ASCII characters, separate from the database password. A 40-character hex value from a password manager also works with Postman’s JSON requests. Enter it privately when prompted and retain it for the API checks. This value is available only to the seeding process.

```bash
(
  set -eu
  read -r -s -p 'Temporary classroom password: ' CAMPUSCARE_DEMO_PASSWORD
  printf '\n'
  export CAMPUSCARE_DEMO_PASSWORD
  php artisan db:seed --class=CampusDemoSeeder --no-interaction
)
php <<'PHP'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = $app['db']->connection();
echo 'Tables: ', count($db->select('SHOW TABLES')), PHP_EOL;
foreach (['users', 'departments', 'categories', 'issues', 'issue_history'] as $table) {
    echo $table, ': ', $db->table($table)->count(), PHP_EOL;
}
PHP
```

Expect **14 tables** including Sanctum tokens and the migration ledger, with 5 users, 2 departments, 7 categories, 7 issues and 27 history entries. Use only [CampusDemoSeeder](../../database/seeders/CampusDemoSeeder.php) for this exercise. The default seeder creates different fixtures. Rerunning the demo seeder leaves existing accounts and passwords unchanged.

| Access | Demo email addresses |
| --- | --- |
| Student | `aina@demo.campuscare.test`, `kumar@demo.campuscare.test` |
| Staff | `network@demo.campuscare.test`, `facilities@demo.campuscare.test` |
| Administrator | `admin@demo.campuscare.test` |

## 4. Start and verify the API

```bash
php artisan route:list --path=api/v1
php -S 127.0.0.1:8184 -t public public/index.php
```

Keep that terminal open. From a second terminal run these checks.

```bash
base=http://127.0.0.1:8184/api/v1
curl -fsS -H 'Accept: application/json' "$base/health"
curl -fsS -H 'Accept: application/json' "$base/departments"
```

The first response should be `{"status":"ok"}`. The second should list Campus IT (Demo) and Facilities (Demo), confirming a database read. Continue with [the API tests](testing.md). Use a fresh demo for repeatable initial counts because write requests change the fixtures. Stop the local server with Ctrl+C.

## 5. Verify recovery and keep data private

With requests stopped, use [the backup and restore procedure](../database-week5.md#back-up-and-restore-a-local-demo). Install the MySQL 8.4 clients `mysql` and `mysqldump`, plus `tar` and `gzip`. Run `php artisan campus:backup` once and keep its snapshot ID. Restore only to a separate, empty `campuscare_restore_*` schema with its own non-root account. Check the verified table counts and recovered private photos before handoff.

Keep `.env`, bearer tokens, local passwords, uploaded photos and database snapshots out of Git. Team members can recreate the demonstration with the migrations and seeder. For a separate disposable MySQL regression and recovery drill, use [the existing test instructions](../database-week5.md#run-the-checks) in another checkout without a local `.env`.
