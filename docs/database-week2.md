# CampusCare Week 2 database

The five migrations create 12 application tables. Ten have application models and factories. Laravel supplies the database notification model, and the `issue_follows` pivot connects `User::followedIssues()` and `Issue::followers()`. Its composite primary key prevents duplicate follows.

## 1. Run the tests

Install the locked dependencies with Composer, using the PHP version in the [backend setup](architecture.md) or another compatible PHP installation with PDO SQLite.

```sh
composer install
php artisan test
```

The test bootstrap selects in-memory SQLite. The feature tests cover the issue timeline, relationships, feedback constraints, account defaults, duplicate follows, permanent and soft deletion, and repeat seeding. The MySQL full-text index requires a separate MySQL check.

## 2. Check MySQL 8.4 locally

Create the local `.env` using the [backend setup](architecture.md). From the repository root, use a new Compose project so that these checks have their own database volume. Verify that the local environment points at the project’s `db` service and has no external `DB_URL`.

```sh
project="campuscare-week2-$(date +%s)"
docker compose -p "$project" up --build -d --wait db redis api
docker compose -p "$project" exec -T api php artisan migrate --seed
docker compose -p "$project" exec -T api php artisan db:seed
docker compose -p "$project" exec -T api php artisan migrate:status
docker compose -p "$project" exec -T api php artisan db:table issues
docker compose -p "$project" exec -T api php artisan test
docker compose -p "$project" down
```

Expect all five migrations to run and a full-text index on `issues.title` and `issues.description`. The final command stops the project and retains the local volume.

## 3. Inspect the demo

The seeder runs only in local and testing environments. It creates a student, staff member and administrator with random passwords, one resolved Wi-Fi report, five history entries and linked examples in every table. The sample attachment contains metadata only. The seeder skips the demo if any demo email already exists, including on a soft-deleted account.

Use Eloquent instance deletion for users. A successful permanent deletion removes their polymorphic notifications. Bulk deletes bypass model events. Audit records retain the target type and ID even after the target is removed.

## 4. Confirm the open design choices

[PR #7](https://github.com/zubaria154/Campuscare/pull/7) is the design reference. Pending team review, this implementation uses six issue statuses, a required `location_id` with optional `room_or_area`, nullable user department membership and no extra settings table. The [API contract](api-contract.md) still describes three statuses and a single location string. Confirm the mapping before integrating the endpoints. The registration policy remains a separate decision.
