# Week 5 database work

Paul, Database and Backend Developer

This branch adds queue indexes, opt-in demo data and a local recovery drill. It starts from `develop` and includes the pending implementation through [PR #13](https://github.com/zubaria154/Campuscare/pull/13) at `8632ef9`. Review [only the Week 5 changes](https://github.com/zubaria154/Campuscare/compare/8632ef9b050dedfe45ad3974b9966332a22b0c2d...feature/database-week5). Recheck the diff and run the tests again after the database, authentication, workflow and dashboard changes reach `develop`.

## Run the checks

Use a fresh checkout with no `.env` or cached configuration. The standard suite uses in-memory SQLite. The MySQL drill needs Docker, Bash, PHP with PDO MySQL and SQLite, Composer, MySQL clients (`mysql`, `mysqldump`), OpenSSL, tar and gzip. Run on the host, since the group's API image lacks the MySQL command-line tools.

```sh
composer install
php vendor/bin/phpunit
bash scripts/test-week5.sh
```

[The drill](../scripts/test-week5.sh) starts a temporary MySQL 8.4 container with a random loopback port and temporary storage. It checks the upgrade path, six migrations, 18 foreign keys, 17 expected indexes, two default seed runs, full-text search, rollback and PHPUnit. It then seeds a fresh demo, adds a private report photo and compares the source and restored data. It removes its own container, volume and temporary files on exit. The [Week 5 workflow](../.github/workflows/week5-mysql84.yml) runs on code pushes to this branch only.

## Query plans

The [issue list](../app/Http/Controllers/ListIssuesController.php) uses the signed-in student's reporter ID or the staff member's assignee ID and excludes deleted issues. The new indexes include the date and issue ID so reports created at the same time keep their order. Putting `deleted_at` first also leaves MySQL's foreign key indexes available during rollback.

[The comparison](../scripts/check-queue-plans.php) adds 4,096 temporary issues across 32 reporters and 32 staff, including ties and soft deletes. It compares `EXPLAIN FORMAT=TRADITIONAL` with both new indexes ignored against the optimizer's normal choice. Each query must produce the same first 20 IDs in the same order. MySQL's row estimates describe this test dataset. They do not measure elapsed time or guarantee performance on other data.

## Demonstration data

On a fresh, migrated local or testing database, use the following command.

```sh
php artisan db:seed --class=CampusDemoSeeder
```

The [demo](../database/seeders/CampusDemoSeeder.php) adds five fictional accounts, two departments, seven issues covering all six stages, 27 history entries, 12 bookmarks, four comments and two ratings. With the seven existing categories this gives 66 application rows. Rerunning it or finding a reserved email or department leaves existing data alone. The ordinary `DatabaseSeeder` still produces 43 rows including categories.

For a local classroom demonstration only, export `CAMPUSCARE_DEMO_PASSWORD` privately before the first seed and unset it afterwards. Use a temporary password of 12–72 bytes. The seeder otherwise generates independent random passwords. Students use `aina` or `kumar`, staff use `network` or `facilities`, and the administrator uses `admin`, all at `@demo.campuscare.test`. Keep demo accounts off shared and production systems.

On a clean demo just after seeding, check the unassigned queue for the fountain and library Wi-Fi issues. The 30-day dashboard reports two of three repairs on time (66.7%). The 7-day dashboard has one eligible repair, completed on time. Students can read the public thread on the lecture hall report. Assigned staff can also read the internal replies.

## Back up and restore a local demo

Use a dedicated local or testing MySQL 8.4 database and the project's local storage disk. Connect over TCP with a non-root user and `DB_HOST=127.0.0.1` or `db`. Leave `DB_URL` and `DB_SOCKET` unset. Pause writes, including uploads, throughout the backup. The SQL transaction and private files are captured separately.

1. Run `php artisan campus:backup`. The command prints a snapshot ID. Note the ID for the snapshot you want to verify.
2. Keep `storage/backups/<snapshot-id>/` private. It contains `database.sql.gz`, `uploads.tar.gz`, `inventory.json` and a final `SHA256SUMS`. The archive contains referenced report photos. Database content includes account hashes and token records. Files are unencrypted. Only use a trusted local snapshot, since a checksum alone cannot authenticate its source.
3. Prepare a new, empty schema such as `campuscare_restore_demo` on the same disposable server. Use a separate non-root account restricted to that schema. The test grants CREATE, SELECT, INSERT, ALTER, INDEX, REFERENCES and LOCK TABLES on the destination. Export its credentials privately as `CAMPUSCARE_RESTORE_USERNAME` and `CAMPUSCARE_RESTORE_PASSWORD`. Leave the source connection unchanged.
4. Run the following in Bash. Type the selected ID again to confirm it. The command checks the snapshot, refuses a populated database or existing restore directory, restores the SQL, then verifies row counts and private files.

```bash
read -r -p 'Snapshot ID to recover: ' id
read -r -p 'Confirm the same snapshot ID: ' confirmation
php artisan campus:restore "$id" campuscare_restore_demo --confirm="$confirmation"
unset CAMPUSCARE_RESTORE_USERNAME CAMPUSCARE_RESTORE_PASSWORD
```

Recovered photos are in `storage/backups/restored-campuscare_restore_demo/reports`. The command leaves the active database and private photos in place. If an import fails, treat the destination as incomplete and use a fresh destination for the next attempt. MySQL schema changes can commit partway through a restore. These commands support local recovery testing only.

## How the team’s work informed Week 5

| Member | Reference and use |
| --- | --- |
| Zubaria | The [admin queue](https://github.com/zubaria154/Campuscare/blob/e9f91bc8f7b850bfd35586351ff102b25f4255b3/docs/18%20%C2%B7%20Admin%20issue%20queue.png) informed the buildings, unassigned work and issue examples. The [backup screen](https://github.com/zubaria154/Campuscare/blob/e9f91bc8f7b850bfd35586351ff102b25f4255b3/docs/23%20%C2%B7%20System%20settings%20and%20backups.png) informed the explicit confirmation. |
| Tang | The [reference scripts](https://github.com/westhappy/CampusCare/tree/4bceece608f1e3d7a5a57dd6fa62fd6b138939ed/scripts) pair a database dump with uploads and verify a separate restore. The Artisan version adds a table and file inventory. It expects a snapshot created by this branch. [PR #11](https://github.com/zubaria154/Campuscare/pull/11) supplies role checks and private report paths. |
| Phyu | [Followed reports](https://github.com/westhappy/CampusCare/pull/4), the [Vue client](https://github.com/westhappy/CampusCare/pull/6) and [comment threads](https://github.com/zubaria154/Campuscare/pull/15) informed the bookmark and private reply checks. |
| Agee | The [QA plan](https://github.com/zubaria154/Campuscare/pull/9) and [PR #10](https://github.com/zubaria154/Campuscare/pull/10) informed the role and issue lifecycle checks. Tang’s proposed [test revision](https://github.com/zubaria154/Campuscare/pull/16) and [contract revision](https://github.com/zubaria154/Campuscare/pull/17) remain separate. |
| Paul | The [design](https://github.com/zubaria154/Campuscare/pull/7), [schema](https://github.com/zubaria154/Campuscare/pull/8), [workflow](https://github.com/zubaria154/Campuscare/pull/12) and [queue APIs](https://github.com/zubaria154/Campuscare/pull/13) define the data, history and ordering that the tests must preserve. |

## Results on 30 December 2026

| Check | Result |
| --- | --- |
| [Live MySQL 8.4.13 job at a513a5c](https://github.com/zubaria154/Campuscare/actions/runs/52654234388/job/162946653137) | PHP 8.3.6, Laravel 12.78.0. All 61 tests passed with 574 assertions. Schema upgrade, full-text search, both default seed runs and rollback passed. |
| Query plans | The staff and student queries both changed from a separate sort to a backward index scan. Estimated rows went from 128 to 100 for staff and 128 to 102 for students. The ordered IDs matched. |
| Recovery | All 14 tables including Sanctum and the migration ledger had matching data. The report photo matched byte for byte. The source stayed unchanged. Missing confirmation, the source as a target, a modified dump and an occupied destination were rejected. |
| Local SQLite | PHP 8.4.29. All 61 tests passed with 574 assertions. |
| SQLite plus original QA tests at `ec9a456` | 66 of 69 passed with 596 assertions. Three tests expected `open` on creation. The API returns `submitted`. |
| SQLite plus proposed QA tests at `9b78fda` | All 70 tests passed with 635 assertions. The revised cases cover the six-stage workflow and admin-only deletion. |

The last two runs used independent test overlays. Neither QA branch was changed. These are backend checks. Browser integration and approval of the QA changes remain separate team tasks.
