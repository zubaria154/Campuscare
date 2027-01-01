# CampusCare database design

**Week 1 · Paul, DB & Backend Dev · MySQL 8.4 (InnoDB)**

The [six migrations](../database/migrations) on [`develop` at `3225546`](https://github.com/zubaria154/Campuscare/tree/322554685b273e4a6e6f36f1afca88c5a5593720) define **12 application tables, 100 application columns and 18 foreign keys**. Laravel’s migration ledger and Sanctum’s token table bring the installed total to **14 tables**. The diagrams cover the 12 application tables.

The schema defines **17 explicit secondary indexes** on MySQL including unique keys and Sanctum indexes. This count excludes primary keys and any supporting indexes InnoDB creates automatically for foreign keys. Migrations 000005 and 000006 already provide the search and queue indexes.

[Tang’s proposed PR #27](https://github.com/zubaria154/Campuscare/pull/27) at `ffe2bc8` uses the same schema. Its three new operations use the existing notification table and Sanctum credentials. See [the proposed inbox contract](issue-api-week3.md#proposed-notifications-in-pr-27).

[PR #30](https://github.com/zubaria154/Campuscare/pull/30) adds [reporter feedback](issue-api-week3.md#reporter-feedback) using the existing `feedback` table. This updates the API behaviour described in [PR #29](https://github.com/zubaria154/Campuscare/pull/29). Neither feedback nor the notification preview requires a migration.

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

| Area | Behaviour with reporter feedback enabled |
| --- | --- |
| Accounts | Roles are `student`, `staff` and `admin`. Account states are `pending`, `active` and `disabled`. Registration creates a pending student with an optional department. Admin approval activates the student and revokes their registration tokens. |
| Reports | Students supply a title, description, active category and three location fields (`location_building`, `location_floor`, `location_room`). The [controller](../app/Http/Controllers/IssueController.php) sets the reporter, starts the issue at `submitted` and fills any omitted priority from `categories.default_priority`. Every stored issue has a priority. Priorities are `high`, `medium` and `low`. |
| Status history | The controller enforces `submitted` → `acknowledged` → `assigned` → `in_progress` → `resolved` → `closed`. Each step writes to `issue_history`. Submission has no previous status. Assignment details are also recorded in `audit_logs.details`. |
| Edits | The [issue policy](../app/Policies/IssuePolicy.php) allows admins to edit reports. Students may edit their own unassigned reports only in `submitted` or `acknowledged`. A change records `issue.updated` with the issue ID, current status and changed field names in `audit_logs`. Edits leave status history intact. Rejected and unchanged edits add no audit row. |
| Service targets | Assignment requires active staff in the selected department and copies `departments.slas_hours` into `issues.target_hours`. Migration 000003 backfills reports that already have a department using its target at migration time. Reports without a department retain `NULL`. The dashboard measures service compliance for resolved or closed reports with a valid creation-to-resolution interval and a target. |
| Comments and attachments | Replies share their parent’s issue and visibility. Only assigned staff and admins can read internal notes. Attachments store private file metadata. The download route checks both the signed URL and the caller’s access to the issue. |
| Following | `bookmarks` records follows. The reporter follows on submission and the assignee follows on assignment. A bookmark grants no additional access to an issue. |
| Feedback | MySQL enforces `valid_rating CHECK (rating BETWEEN 1 AND 5)` and a unique `(issue_id, user_id)` pair. The [controller](../app/Http/Controllers/IssueFeedbackController.php) locks the report and accepts a single rating from its active student reporter after resolution or closure. The API limits the optional comment to 1,000 characters. |
| Ratings and deletion | A review leaves status and history unchanged. Soft deletion retains the feedback row but excludes the issue from dashboard rating counts and averages. Hard deletion of the issue cascades to feedback. |
| Settings | The schema includes settings storage. The [API routes](../routes/api.php) expose no settings management endpoint. |

### Notification storage proposed in PR #27

The proposed [listener](https://github.com/zubaria154/Campuscare/blob/ffe2bc8ea7a7b64070bf118b90e94b407708c2a8/app/Listeners/RecordIssueNotifications.php) writes one row per eligible recipient in the same transaction as a submission, a status change, a comment or a successful feedback submission. A rejected or duplicate rating creates no inbox rows. Recipients are active admins, the active assigned staff member and the active student reporter. Internal notes exclude the student. An eligible actor also receives a row so their other devices can refresh.

- `notifications.id` is a UUID. `notifiable_type` and `notifiable_id` identify the recipient.
- `type` stores `issue.submitted`, `issue.status`, `issue.comment` or, with PR #30, `issue.feedback`. The rating and comment stay out of the inbox. The JSON text in `data` contains only `issue_id` and the status at that time, for example `{"issue_id":42,"status":"assigned"}`.
- `read_at` stays `NULL` until the recipient marks the notification as read. The historical issue ID in `data` has no foreign key. Fetch the current issue under its own access policy.

## Foreign keys and deletion

Only admins can delete a report through the API. The controller sets `issues.deleted_at`, preserves dependent records and writes `issue.deleted` to `audit_logs`. The 18 database rules below apply to permanent deletion.

| Parent | CASCADE — remove children | RESTRICT — block deletion | SET NULL — clear the reference |
| --- | --- | --- | --- |
| `users.id` | `bookmarks.user_id` | `issues.reporter_id`, `issue_history.changed_by`, `comments.user_id`, `attachments.uploaded_by`, `feedback.user_id` | `departments.head_user_id`, `issues.assigned_to`, `audit_logs.user_id` |
| `departments.id` | — | — | `users.department_id`, `issues.department_id` |
| `categories.id` | — | `issues.category_id` | — |
| `issues.id` | `issue_history.issue_id`, `comments.issue_id`, `attachments.issue_id`, `bookmarks.issue_id`, `feedback.issue_id` | — | — |
| `comments.id` | — | — | `comments.parent_id` |

Migration 000001 creates users and issues first. Migration 000002 creates departments with `head_user_id`, then adds both `department_id` references to complete the cycle.

## Indexes

### Base indexes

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

### Search and queue indexes

| Migration | Index on `issues` | Columns in index order | Purpose |
| --- | --- | --- | --- |
| [000005](../database/migrations/2026_12_28_000005_add_issue_search_index.php) | `issues_title_description_fulltext` | `(title, description)` | MySQL FULLTEXT search |
| [000006](../database/migrations/2026_12_30_000006_index_issue_queues.php) | `issues_student_queue` | `(deleted_at, reporter_id, created_at, id)` | List a student’s reports by date |
| 000006 | `issues_staff_queue` | `(deleted_at, assigned_to, created_at, id)` | List a staff member’s assignments by date |

The queue indexes support queries that select non-deleted rows for one user and order by creation time with `id` as the tie-breaker. The active dashboard queue also sorts by priority. The [query-plan checks](../scripts/check-queue-plans.php) cover date ordering.

Migration 000005 creates its full-text index only on MySQL. The list API still uses escaped `LIKE` patterns for substring searches. The [MySQL verification script](../scripts/verify-mysql84.php) exercises full-text search separately. Rolling back 000006 and then 000005 removes only the three additional indexes.

## Framework tables and bearer tokens

Laravel tracks migration batches in `migrations` (`id`, `migration`, `batch`). Sanctum’s `personal_access_tokens` holds `id`, `tokenable_type`, `tokenable_id`, `name`, `token` (64 characters) and nullable `abilities`, `last_used_at`, `expires_at`, `created_at` and `updated_at`.

The token owner and notification recipient use polymorphic type and ID pairs. Neither has a database foreign key. [The User model](../app/Models/User.php) removes tokens and notifications when an Eloquent user deletion fires the `deleted` event. Direct SQL deletion bypasses that event.

[Login](../app/Http/Controllers/AuthController.php) at `POST /api/v1/auth/login` returns HTTP 200 with `user`, `token` and `expires_at` for an active account. Send `Authorization: Bearer <token>` on protected requests. A portal token lasts two hours, or 30 days with `remember: true`. The [portal gate](../app/Providers/AppServiceProvider.php) checks active status and the token’s portal, role and `session_version` abilities. Logout deletes the current token.

## Reading reports through the API

The [issue API](issue-api-week3.md) accepts partial edits via `PUT` or `PATCH` at `/api/v1/issues/{issue}`. Both the issue detail and `GET /api/v1/issues/{issue}/history` omit staff notes and actor IDs for students.

The [dashboard](../app/Http/Controllers/IssueAnalyticsController.php) counts the first four workflow states as open. The [list filters](../app/Http/Requests/ListIssuesRequest.php) distinguish that count from the legacy alias.

| Query on `GET /api/v1/issues` | Matching stored statuses |
| --- | --- |
| `status=open` | `submitted` only |
| `status_group=active` | `submitted`, `acknowledged`, `assigned`, `in_progress` |

To verify the dashboard, use the same staff or admin account and the same `days`, `building` and `department_id` filters. Compare `open` with `meta.total` from the list using `status_group=active`. Sending `status` and `status_group` together returns HTTP 422.
