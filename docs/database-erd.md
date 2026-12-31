# CampusCare database design

**Week 1 · Paul, DB & Backend Dev · MySQL 8.4 (InnoDB)**

Both versions use **12 application tables, 100 columns and 18 foreign keys**. The two Laravel and Sanctum tables bring the installed total to **14 tables**. The diagrams cover the application tables. PR #23 adds three indexes without changing any table, column or relationship.

| Schema reference | Migrations | Explicit secondary indexes |
| --- | --- | --- |
| [Team `develop` at `050e703`](https://github.com/zubaria154/Campuscare/tree/050e703929498b1557607138cd7b83f26666e2b0/database/migrations) after [PR #22](https://github.com/zubaria154/Campuscare/pull/22) | 000001–000004 | 14 |
| [PR #23 at `8688b32`](https://github.com/zubaria154/Campuscare/tree/8688b3249940dcad9506e3b868d326b38e8529f2/database/migrations) | The same four migrations plus 000005 and 000006 | 17 |

The original design follows [Tang’s four migrations](https://github.com/westhappy/CampusCare/tree/d8dae5eb9b30ab7c7db62ec1d7c511394bf3a8a3/database/migrations). The two team snapshots above identify the versions compared here. Index counts include unique keys and Sanctum indexes. They exclude primary keys and any supporting indexes InnoDB creates automatically for foreign keys.

## Entity relationships

Each diagram shows part of the same database. `PK`, `FK` and `UK` mark primary, foreign and single-column unique keys. The [index tables](#indexes) list composite keys. Solid links show foreign keys. The dotted notification link shows a Laravel polymorphic association.

Integer fields shown as `bigint`, `smallint` or `tinyint` are unsigned. Integer primary keys auto-increment. MySQL stores `boolean` as `tinyint(1)`. Unqualified `varchar` fields hold 255 characters. Columns are required unless marked “nullable”. A timestamp marked “current” defaults to `CURRENT_TIMESTAMP`.

### Accounts and reporting

```mermaid
erDiagram
    departments |o--o{ users : "has members"
    users |o--o{ departments : heads
    departments |o--o{ issues : handles
    users ||--o{ issues : reports
    users |o--o{ issues : "is assigned"
    categories ||--o{ issues : classifies

    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at "nullable"
        varchar password "hashed"
        enum role "student by default"
        enum status "pending by default"
        varchar phone "nullable"
        varchar(100) remember_token "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
        bigint department_id FK "nullable"
        bigint session_version "default 0"
    }
    departments {
        bigint id PK
        varchar name UK
        bigint head_user_id FK "nullable"
        varchar email "nullable"
        smallint slas_hours "default 48"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    categories {
        bigint id PK
        varchar name UK
        varchar description "nullable"
        varchar icon "nullable"
        varchar color_code "nullable"
        enum default_priority "medium by default"
        boolean is_active "default true"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    issues {
        bigint id PK
        varchar(100) title
        text description
        bigint category_id FK
        enum priority
        enum status
        varchar location_building
        varchar location_floor
        varchar location_room
        bigint reporter_id FK
        bigint assigned_to FK "nullable"
        timestamp resolved_at "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
        timestamp deleted_at "nullable"
        bigint department_id FK "nullable"
        smallint target_hours "nullable"
    }
```

### Timeline, comments and photos

```mermaid
erDiagram
    issues ||--o{ issue_history : records
    users ||--o{ issue_history : changes
    issues ||--o{ comments : contains
    users ||--o{ comments : writes
    comments |o--o{ comments : "has replies"
    issues ||--o{ attachments : includes
    users ||--o{ attachments : uploads

    issue_history {
        bigint id PK
        bigint issue_id FK
        bigint changed_by FK
        varchar old_status "nullable, NULL on submission"
        varchar new_status
        text note "nullable"
        timestamp created_at "current"
    }
    comments {
        bigint id PK
        bigint issue_id FK
        bigint user_id FK
        bigint parent_id FK "nullable"
        text body
        boolean is_internal "default false"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    attachments {
        bigint id PK
        bigint issue_id FK
        varchar filename
        varchar filepath UK
        varchar file_type
        bigint file_size "bytes"
        bigint uploaded_by FK
        timestamp created_at "current"
    }
```

### Following, feedback and administration

```mermaid
erDiagram
    users ||--o{ bookmarks : saves
    issues ||--o{ bookmarks : "is followed through"
    users ||--o{ feedback : writes
    issues ||--o{ feedback : receives
    users ||..o{ notifications : "receives via morph"
    users |o--o{ audit_logs : performs

    bookmarks {
        bigint id PK
        bigint user_id FK
        bigint issue_id FK
        timestamp created_at "current"
    }
    feedback {
        bigint id PK
        bigint issue_id FK
        bigint user_id FK
        tinyint rating "CHECK 1 to 5"
        text comment "nullable"
        timestamp created_at "current"
    }
    notifications {
        char(36) id PK "UUID"
        varchar type
        varchar notifiable_type
        bigint notifiable_id
        text data "encoded JSON"
        timestamp read_at "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    settings {
        bigint id PK
        varchar key UK
        text value
        varchar description "nullable"
        timestamp created_at "nullable"
        timestamp updated_at "nullable"
    }
    audit_logs {
        bigint id PK
        bigint user_id FK "nullable"
        varchar action
        json details "nullable"
        varchar(45) ip_address "nullable"
        text user_agent "nullable"
        timestamp created_at "current"
    }
```

## How the application uses the schema

| Area | Rules shared by both versions |
| --- | --- |
| Accounts | Roles are `student`, `staff` and `admin`. Account states are `pending`, `active` and `disabled`. Registration creates a pending student. An approved student can sign in and set a department. Disabling a student or changing a role increments `users.session_version` to invalidate earlier sessions. |
| Reports | A student submits an active category, priority and three location fields (`location_building`, `location_floor`, `location_room`). Priority is required even though `categories.default_priority` defaults to `medium`. Both priority fields accept `high`, `medium` and `low`. The server sets the reporter and initial status. |
| Status history | The controller enforces `submitted` → `acknowledged` → `assigned` → `in_progress` → `resolved` → `closed`. Each step writes to `issue_history`. Submission has no previous status. Assignment details are also recorded in `audit_logs.details`. |
| Edits | The student who reported an unfinished issue can edit it. A successful change records `issue.updated` with the issue ID, current status and changed field names in `audit_logs`. An edit leaves the status history intact. Rejected and unchanged edits add no audit row. |
| Service targets | Assignment requires active staff in the selected department and copies `departments.slas_hours` into `issues.target_hours`. Migration 000003 backfills reports that already have a department using its target at migration time. Reports without a department retain `NULL`. The dashboard measures service compliance for resolved or closed reports with a valid creation-to-resolution interval and a target. |
| Settings | `settings` stores `campus.default_sla` as text. The settings API falls back to 48 hours. The department API requires an explicit `slas_hours` value from 1 to 8,760. Changing the default leaves existing snapshots intact. |
| Comments and attachments | Replies must share their parent’s issue and visibility. Moderation records an audit event and deletes the comment. Attachments store private file metadata. Removing the row leaves file cleanup to the application. |
| Following and inbox | `bookmarks` records follows. The reporter follows on submission and the assignee follows on assignment. `ReportUpdates` writes `issue_id` and `event` as JSON text in `notifications.data`. |
| Feedback | MySQL enforces `valid_rating CHECK (rating BETWEEN 1 AND 5)` and one review per issue and user pair. The API allows only the student who reported a resolved or closed issue to rate it. |

## Foreign keys and deletion

Only `issues` uses soft deletion. Setting `deleted_at` preserves dependent records. The directory API blocks removal of a category or department referenced by any report, including a soft-deleted one. It also blocks removal of departments with members. The 18 database rules below apply to permanent deletion.

| Parent | CASCADE — remove children | RESTRICT — block deletion | SET NULL — clear the reference |
| --- | --- | --- | --- |
| `users.id` | `bookmarks.user_id` | `issues.reporter_id`, `issue_history.changed_by`, `comments.user_id`, `attachments.uploaded_by`, `feedback.user_id` | `departments.head_user_id`, `issues.assigned_to`, `audit_logs.user_id` |
| `departments.id` | — | — | `users.department_id`, `issues.department_id` |
| `categories.id` | — | `issues.category_id` | — |
| `issues.id` | `issue_history.issue_id`, `comments.issue_id`, `attachments.issue_id`, `bookmarks.issue_id`, `feedback.issue_id` | — | — |
| `comments.id` | — | — | `comments.parent_id` |

Migration 000001 creates users and issues first. Migration 000002 creates departments with `head_user_id`, then adds both `department_id` references to complete the cycle.

## Indexes

### Shared by both versions

| Table | Indexed columns | Purpose |
| --- | --- | --- |
| `users` | UNIQUE `email` | Identify an account |
| `departments`, `categories` | UNIQUE `name` on each table | Prevent duplicate names within each directory |
| `issues` | Separate indexes on `status` and `created_at` | Filter by status or creation date |
| `comments` | `issue_id` | Read a report’s thread |
| `attachments` | UNIQUE `filepath` | Prevent duplicate storage paths |
| `bookmarks` | UNIQUE `(user_id, issue_id)` | Prevent duplicate follows |
| `feedback` | UNIQUE `(issue_id, user_id)` | Prevent duplicate reviews |
| `notifications` | `(notifiable_type, notifiable_id)` and `notice_inbox (notifiable_type, notifiable_id, read_at)` | Find a recipient’s notifications and count unread items |
| `settings` | UNIQUE `key` | Keep one value per setting |
| `personal_access_tokens` | UNIQUE `token` and `(tokenable_type, tokenable_id)` | Authenticate tokens and find their owner |

### Additional issue indexes in PR #23

| Migration | Index on `issues` | Columns in index order | Purpose |
| --- | --- | --- | --- |
| [000005](https://github.com/zubaria154/Campuscare/blob/8688b3249940dcad9506e3b868d326b38e8529f2/database/migrations/2026_12_28_000005_add_issue_search_index.php) | `issues_title_description_fulltext` | `(title, description)` | MySQL FULLTEXT search |
| [000006](https://github.com/zubaria154/Campuscare/blob/8688b3249940dcad9506e3b868d326b38e8529f2/database/migrations/2026_12_30_000006_index_issue_queues.php) | `issues_student_queue` | `(deleted_at, reporter_id, created_at, id)` | List a student’s reports by date |
| 000006 | `issues_staff_queue` | `(deleted_at, assigned_to, created_at, id)` | List a staff member’s assignments by date |

The queue indexes support queries that select non-deleted rows for one user and order by creation time with `id` as the tie-breaker. The active dashboard queue also sorts by priority. The [query-plan checks](https://github.com/zubaria154/Campuscare/blob/8688b3249940dcad9506e3b868d326b38e8529f2/scripts/check-queue-plans.php) cover date ordering.

Migration 000005 runs only on MySQL. The list API still uses escaped `LIKE` patterns for substring searches. The [MySQL verification script](https://github.com/zubaria154/Campuscare/blob/8688b3249940dcad9506e3b868d326b38e8529f2/scripts/verify-mysql84.php) exercises full-text search separately. Rolling back 000006 and then 000005 removes only the three additional indexes.

## Framework tables and sessions

Laravel tracks migration batches in `migrations` (`id`, `migration`, `batch`). Sanctum’s `personal_access_tokens` holds `id`, `tokenable_type`, `tokenable_id`, `name`, `token` (64 characters) and nullable `abilities`, `last_used_at`, `expires_at`, `created_at` and `updated_at`.

The token owner and notification recipient use polymorphic type and ID pairs. Neither has a database foreign key. [PR #23’s User model](https://github.com/zubaria154/Campuscare/blob/8688b3249940dcad9506e3b868d326b38e8529f2/app/Models/User.php) removes tokens and notifications when an Eloquent user deletion fires the `deleted` event. Direct SQL deletion bypasses that event.

Both versions use [session login](https://github.com/zubaria154/Campuscare/blob/050e703929498b1557607138cd7b83f26666e2b0/routes/web.php). A successful `POST /api/v1/login` returns 204 and establishes a session. The example environment uses files for sessions and cache, and Redis for queues. These drivers require no additional SQL tables.

## Reading reports through the API

Both versions support full report edits with `PUT /api/v1/issues/{id}`. The [PR #23 API contract](https://github.com/zubaria154/Campuscare/blob/8688b3249940dcad9506e3b868d326b38e8529f2/docs/api-contract.md) also supports partial edits with `PATCH` and exposes `GET /api/v1/issues/{id}/history`. Student history responses omit staff notes and the actor ID.

Both dashboards count the first four workflow states as open. On `develop` at `050e703`, the list accepts the six stored statuses. PR #23 adds two query options without changing the status enum.

| PR #23 list filter | Matching stored statuses |
| --- | --- |
| `status=open` | `submitted` only |
| `status_group=active` | `submitted`, `acknowledged`, `assigned`, `in_progress` |

Use `status_group=active` with the same account and dashboard filters to reproduce the open count. The two filter options are mutually exclusive.
