# Week 2 database implementation

This branch implements the [Week 1 design in PR #7](https://github.com/zubaria154/Campuscare/pull/7). The reference is Tang’s [CampusCare backend at d8dae5e](https://github.com/westhappy/CampusCare/tree/d8dae5eb9b30ab7c7db62ec1d7c511394bf3a8a3) on `feature/redline-ui`. The first four [migration files](https://github.com/westhappy/CampusCare/tree/d8dae5eb9b30ab7c7db62ec1d7c511394bf3a8a3/database/migrations) are unchanged, including their timestamps. The models and sample records follow Tang’s relationships and workflow. This branch also includes ten factories, integration tests and a separate reversible MySQL FULLTEXT index.

**Use a fresh database for this replacement of the unmerged draft.** Existing databases built with the earlier `2026_12_28` migrations need a separate conversion if their data must be kept. Keep the old database intact. The upgrade check below starts with Tang’s first two migrations. It does not convert the old group draft.

## Changes from the previous draft

| Area | Aligned implementation |
| --- | --- |
| Reports | Use `location_building`, `location_floor` and `location_room` directly on issues. The separate location catalogue is gone. Only issues use soft deletion. |
| Assignments | Departments use `head_user_id` and `slas_hours`. A report retains its `target_hours` snapshot. The separate `settings` table holds values such as `campus.default_sla`. |
| Accounts | Add Sanctum, preserve the group’s PHP 8.2 compatibility and keep role, account status and issue status as strings for Tang’s comparisons. Protect `session_version` from mass assignment and serialization. |
| Activity | Record `old_status`, `new_status` and `changed_by` in history. Use `action` and JSON `details` for audit events. Parent deletion clears a reply’s parent ID. Private file paths are unique and hidden when serializing attachments. |
| Following and feedback | Replace `issue_follows` with `bookmarks`. The database allows one rating of 1–5 per issue and user pair. Tang’s API separately limits eligibility to the reporter after resolution. |
| Relationships | Use `reports()`, `assignments()`, `head()`, `members()`, `actor()` and the other reference relationships. Eloquent user deletion clears polymorphic notifications and tokens. Bulk SQL deletion bypasses these model events. |
| Search | Keep `issues_title_description_fulltext` for MySQL. Tang’s existing escaped `LIKE` searches are unchanged. The verifier exercises `MATCH … AGAINST` directly. |

The 12 application tables have 100 columns and 18 foreign keys. Sanctum adds `personal_access_tokens` with 10 columns. Laravel maintains its own `migrations` ledger. The [group API contract](api-contract.md) still needs team review for registration approval, location fields and the six statuses. This change leaves frontend and endpoint code untouched.

## Run the standard tests

Use PHP with PDO SQLite and the locked Composer dependencies. The default test bootstrap selects in-memory SQLite.

```sh
composer install
php artisan test
```

The migrations create seven categories. In a fresh local or testing database, `php artisan db:seed` adds three example accounts with random passwords, one department, six issues, 21 history entries, three comments, a bookmark and a rating. The total is 43 rows including categories. If any demo email already exists, the seeder leaves existing data alone.

## Run the live MySQL 8.4 checks

Run the following from the repository root with Docker, OpenSSL, PHP with PDO MySQL and the dependencies above. The subshell uses a new temporary container with a local port, random credentials and no shared data volume. It removes that container on exit. Use an uncached configuration.

```sh
(
  set -eu
  unset DB_URL DB_SOCKET
  export APP_ENV=testing DB_CONNECTION=mysql DB_HOST=127.0.0.1
  export DB_DATABASE=campuscare_w2_test DB_USERNAME=campuscare_w2
  export DB_PASSWORD="$(openssl rand -hex 24)"
  export MYSQL_DATABASE="$DB_DATABASE" MYSQL_USER="$DB_USERNAME" MYSQL_PASSWORD="$DB_PASSWORD"
  export MYSQL_ROOT_PASSWORD="$(openssl rand -hex 24)"
  db=$(docker run --rm -d -p 127.0.0.1::3306 -e MYSQL_DATABASE -e MYSQL_USER \
    -e MYSQL_PASSWORD -e MYSQL_ROOT_PASSWORD mysql:8.4)
  trap 'docker stop "$db" >/dev/null' EXIT
  export DB_PORT=$(docker port "$db" 3306/tcp | cut -d: -f2)
  for attempt in $(seq 1 60)
  do
    if docker exec "$db" mysqladmin ping -h 127.0.0.1 --silent >/dev/null 2>&1
    then
      break
    fi
    sleep 2
  done
  docker exec "$db" mysqladmin ping -h 127.0.0.1 --silent
  php scripts/verify-mysql84.php
)
```

The [verifier](../scripts/verify-mysql84.php) requires an empty `campuscare_w2_test` schema and a dedicated non-root account. It checks assignment backfill and session defaults, installs the migrations from scratch and verifies InnoDB tables, delete rules and expected indexes. It seeds twice, exercises full-text search and rolls back. It then runs PHPUnit on the same MySQL server without the SQLite bootstrap, checks the migration ledger and returns the test schema to its empty state on success.

On the [Week 5 branch](database-week5.md), the verifier also checks a sixth migration, two queue indexes and their MySQL execution plans.
