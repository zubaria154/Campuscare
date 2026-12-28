# CampusCare database design

**Week 1 · Paul, DB & Backend Dev · MySQL 8.4 (InnoDB) · For team review**

This design follows Tang’s [four migrations](https://github.com/westhappy/CampusCare/tree/d8dae5eb9b30ab7c7db62ec1d7c511394bf3a8a3/database/migrations) and [Laravel implementation](https://github.com/westhappy/CampusCare/tree/d8dae5eb9b30ab7c7db62ec1d7c511394bf3a8a3/app) at `westhappy/CampusCare` commit `d8dae5e` (`feature/redline-ui`). Week 2 implements **12 application tables, 100 columns and 18 foreign keys**. Framework tables are counted separately.

## Entity relationships

Each diagram shows one part of the same database. `PK`, `FK` and `UK` mark primary, foreign and single-column unique keys. The index table below lists composite keys. Numeric columns are unsigned, numeric primary keys auto-increment and unqualified `varchar` columns hold 255 characters. Columns are required unless marked “nullable”. A timestamp marked “current” defaults to `CURRENT_TIMESTAMP`.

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
        varchar old_status "nullable on submission"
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

## Decisions and changes from the first draft

| Area | Database and application rules |
| --- | --- |
| Accounts | MySQL enums allow roles `student`, `staff`, `admin` and statuses `pending`, `active`, `disabled`. Registration creates a pending student. Students can set their department later. Migration 000004 adds the hidden `session_version` counter. Disabling a student or changing an account’s role increments it to invalidate earlier sessions. |
| Reports | Three required location strings replace the `locations` table and room field. The API requires an active category. Priority and default priority use the enum `high`, `medium`, `low`. The first migration adds seven categories. |
| Workflow | The status enum allows `submitted` → `acknowledged` → `assigned` → `in_progress` → `resolved` → `closed`. The controller enforces the sequence and records each step in `issue_history`. Assignment details go into `audit_logs.details`. Closure is recorded in history. |
| Service targets | Assignment requires active staff in the selected department and copies `departments.slas_hours` into `issues.target_hours`. Migration 000003 backfills existing reports using the department target at migration time. Earlier targets may have differed. The dashboard compares elapsed time from creation to resolution with the snapshot for resolved or closed issues with a valid interval and target. |
| Settings | `settings` stores `campus.default_sla` as text. The settings API falls back to 48 hours. The department API requires an explicit `slas_hours` value from 1 to 8,760. Changing the default leaves existing snapshots intact. |
| Comments and attachments | Replies must share their parent’s issue and visibility. Moderation records an audit event and deletes the comment. Attachments store private file metadata. Removing the row leaves file cleanup to the application. |
| Following and inbox | `bookmarks` replaces `issue_follows`. The reporter follows on submission and the assignee follows on assignment. `ReportUpdates` writes `issue_id` and `event` as JSON text. The dotted link represents Laravel’s polymorphic recipient. The application handles recipient cleanup. |
| Feedback | MySQL enforces `valid_rating CHECK (rating BETWEEN 1 AND 5)` and one review per issue and user pair. The API allows only the student who reported a resolved or closed issue to rate it. |

## Foreign keys and deletion

Only `issues` uses soft deletion. Setting `deleted_at` preserves dependent records. The following rules apply when a parent row is permanently deleted. The directory API also blocks removal of departments in use.

| Parent | CASCADE — remove children | RESTRICT — block deletion | SET NULL — clear the reference |
| --- | --- | --- | --- |
| `users.id` | `bookmarks.user_id` | `issues.reporter_id`, `issue_history.changed_by`, `comments.user_id`, `attachments.uploaded_by`, `feedback.user_id` | `departments.head_user_id`, `issues.assigned_to`, `audit_logs.user_id` |
| `departments.id` | — | — | `users.department_id`, `issues.department_id` |
| `categories.id` | — | `issues.category_id` | — |
| `issues.id` | `issue_history.issue_id`, `comments.issue_id`, `attachments.issue_id`, `bookmarks.issue_id`, `feedback.issue_id` | — | — |
| `comments.id` | — | — | `comments.parent_id` |

Migration 000001 creates users and issues first. Migration 000002 creates departments with `head_user_id`, then adds both `department_id` references to complete the cycle.

## Indexes

InnoDB indexes primary and unique keys and supplies supporting indexes for foreign keys where needed. The migrations also declare these indexes.

| Table | Indexed columns | Purpose |
| --- | --- | --- |
| `issues` | Separate indexes on `status` and `created_at` | Queue filters and date ranges |
| `comments` | `issue_id` | Read the thread for one issue |
| `bookmarks` | UNIQUE `(user_id, issue_id)` | Prevent duplicate follows |
| `feedback` | UNIQUE `(issue_id, user_id)` | Prevent duplicate reviews |
| `notifications` | `(notifiable_type, notifiable_id)` and `notice_inbox (notifiable_type, notifiable_id, read_at)` | Recipient lookup and unread counts |

**Group extension.** Week 2 retains Paul’s MySQL-only FULLTEXT index `issues_title_description_fulltext` on `issues(title, description)` in a separate reversible migration. Tang’s keyword and location filters use escaped `LIKE` patterns. Using the index for keyword search would require a `MATCH ... AGAINST` query. SQLite skips this index.

## Framework tables

Laravel tracks migration batches in `migrations` (`id`, `migration`, `batch`). Sanctum’s `personal_access_tokens` has an auto-incrementing `id`, indexed `(tokenable_type, tokenable_id)`, `name`, unique `token` (64 characters), and nullable `abilities`, `last_used_at`, `expires_at`, `created_at` and `updated_at`. Both polymorphic links use application-level lookups. Tang’s example configuration uses files for sessions and cache and Redis for queues, so optional SQL tables for those drivers are excluded.

## Integration review

The [group API contract](api-contract.md) still uses `open`, a single `location` and an immediate registration token. Align the endpoint examples and clients with the six statuses, three location fields and pending approval before integrating the API.
