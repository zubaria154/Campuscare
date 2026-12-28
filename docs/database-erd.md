# CampusCare Database Design

- **Owner:** Paul (DB & Backend Dev)
- **Status:** Draft for team review
- **Database:** MySQL 8.4 (InnoDB)
- **Based on:** the wireframes in `docs/` and the [API contract](api-contract.md)

This is the Week 1 design. Migrations, factories, seeders and models follow in Week 2.

## 1. ERD

```mermaid
erDiagram
    departments |o--o{ users : "has members"
    users |o--o{ departments : "leads"
    departments |o--o{ issues : "handles"
    users ||--o{ issues : "reports"
    users |o--o{ issues : "is assigned"
    categories ||--o{ issues : "classifies"
    locations ||--o{ issues : "is site of"
    issues ||--o{ attachments : "has"
    users |o--o{ attachments : "uploads"
    issues ||--o{ comments : "has"
    users ||--o{ comments : "writes"
    users |o--o{ comments : "moderates"
    comments |o--o{ comments : "has replies"
    issues ||--o{ issue_history : "logs"
    users |o--o{ issue_history : "makes change"
    users |o--o{ issue_history : "was assignee"
    users |o--o{ issue_history : "becomes assignee"
    issues ||--o{ issue_follows : "is followed"
    users ||--o{ issue_follows : "follows"
    issues ||--o| feedback : "is rated by"
    users ||--o{ notifications : "receives"
    users |o--o{ audit_logs : "performs"

    departments {
        bigint id PK
        varchar name UK
        bigint lead_id FK "nullable, users.id"
        boolean is_service_team "true if it resolves issues"
        smallint resolution_sla_hours "nullable, uses system default"
        timestamp created_at
        timestamp updated_at
    }
    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at "nullable"
        varchar password "hashed"
        varchar phone "nullable"
        varchar role "student, staff, admin"
        varchar status "pending, active, disabled"
        bigint department_id FK "nullable"
        varchar remember_token "nullable"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "nullable, soft delete"
    }
    categories {
        bigint id PK
        varchar name UK
        varchar default_priority "low, medium, high"
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }
    locations {
        bigint id PK
        varchar building "unique with floor"
        varchar floor "unique with building"
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }
    issues {
        bigint id PK "shown as CC-id"
        bigint reporter_id FK "users.id"
        bigint category_id FK
        bigint location_id FK
        bigint department_id FK "nullable until assigned"
        bigint assigned_to FK "nullable, users.id"
        varchar title
        text description
        varchar room_or_area "nullable"
        varchar priority "low, medium, high"
        varchar status "see section 2"
        timestamp sla_due_at "nullable"
        timestamp resolved_at "nullable"
        timestamp closed_at "nullable"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "nullable, soft delete"
    }
    attachments {
        bigint id PK
        bigint issue_id FK
        bigint uploaded_by FK "nullable, users.id"
        varchar disk
        varchar path
        varchar original_name
        varchar mime_type
        int size_bytes
        timestamp created_at
        timestamp updated_at
    }
    comments {
        bigint id PK
        bigint issue_id FK
        bigint user_id FK
        bigint parent_id FK "nullable, comments.id"
        text body
        boolean is_internal "staff and admin only"
        varchar moderation_status "visible, needs_review, hidden"
        varchar moderation_reason "nullable"
        bigint moderated_by FK "nullable, users.id"
        timestamp moderated_at "nullable"
        timestamp created_at
        timestamp updated_at
        timestamp deleted_at "nullable, soft delete"
    }
    issue_history {
        bigint id PK
        bigint issue_id FK
        bigint changed_by FK "nullable, users.id"
        varchar from_status "nullable on first row"
        varchar to_status
        bigint from_assignee_id FK "nullable, users.id"
        bigint to_assignee_id FK "nullable, users.id"
        text note "nullable, e.g. resolution note"
        timestamp created_at
    }
    issue_follows {
        bigint user_id PK, FK
        bigint issue_id PK, FK
        timestamp created_at
    }
    feedback {
        bigint id PK
        bigint issue_id FK, UK "one rating per issue"
        tinyint rating "CHECK 1 to 5"
        text comment "nullable"
        timestamp created_at
        timestamp updated_at
    }
    notifications {
        char id PK "UUID"
        varchar type
        varchar notifiable_type "polymorphic"
        bigint notifiable_id "polymorphic, no FK"
        json data
        timestamp read_at "nullable"
        timestamp created_at
        timestamp updated_at
    }
    audit_logs {
        bigint id PK
        bigint actor_id FK "nullable, users.id"
        varchar event "e.g. issue.assigned"
        varchar auditable_type "polymorphic"
        bigint auditable_id "polymorphic, no FK"
        json old_values "nullable"
        json new_values "nullable"
        timestamp created_at
    }
```

Framework tables, such as `migrations` and Sanctum's `personal_access_tokens`, are not counted in the 12.

## 2. Design decisions

- **Issue status:** `submitted` → `acknowledged` → `assigned` → `in_progress` → `resolved` → `closed`, as shown in the wireframes.
- **Status, role and priority are `varchar`**, validated by PHP enums, so adding a value does not require altering the table.
- **Locations:** each row is one building and floor. The room is free text, so it is stored on the issue.
- **SLA:** `sla_due_at` is stored on the issue so later changes to a department's target do not alter past results. An issue meets its SLA when `resolved_at <= sla_due_at`.
- **Feedback has no `user_id`:** only the reporter can rate an issue, so the user is already known through `issues.reporter_id`.
- **Internal and assignment notes** are comments with `is_internal = true`. `issue_history.note` is visible to the reporter.
- **`issue_history` and `audit_logs` are separate:** history feeds the issue timeline that reporters see. The audit log is admin-only and also covers account and moderation changes.
- **`notifications`** uses Laravel's standard database notification structure.
- **Circular reference:** `users` and `departments` point to each other. In Week 2, create both tables first, then add the `departments.lead_id` foreign key in a later migration.

## 3. ON DELETE rules

- **CASCADE:** delete the child rows too.
- **RESTRICT:** block the delete while child rows exist.
- **SET NULL:** keep the child row and clear the link. The column must be nullable.

Users, issues and comments are normally soft deleted, which does not trigger these rules. They apply only to permanent deletes.

| Foreign key | References | ON DELETE | Reason |
| :--- | :--- | :--- | :--- |
| `users.department_id` | `departments` | SET NULL | Accounts outlive a department |
| `departments.lead_id` | `users` | SET NULL | A department can be without a lead |
| `issues.reporter_id` | `users` | RESTRICT | Keep reports and statistics; disable the account instead |
| `issues.assigned_to` | `users` | SET NULL | The issue survives and can be reassigned |
| `issues.category_id` | `categories` | RESTRICT | Deactivate a used category instead |
| `issues.location_id` | `locations` | RESTRICT | Deactivate a used location instead |
| `issues.department_id` | `departments` | SET NULL | The issue returns to unassigned |
| `attachments.issue_id` | `issues` | CASCADE | Meaningless without the issue |
| `attachments.uploaded_by` | `users` | SET NULL | Keep the photo as evidence |
| `comments.issue_id` | `issues` | CASCADE | Meaningless without the issue |
| `comments.user_id` | `users` | RESTRICT | Keep authorship; disable the account instead |
| `comments.parent_id` | `comments` | CASCADE | Replies make no sense without the original comment |
| `comments.moderated_by` | `users` | SET NULL | Keep the moderation result |
| `issue_history.issue_id` | `issues` | CASCADE | Meaningless without the issue |
| `issue_history.changed_by` | `users` | SET NULL | Keep the timeline |
| `issue_history.from_assignee_id` | `users` | SET NULL | Keep the timeline |
| `issue_history.to_assignee_id` | `users` | SET NULL | Keep the timeline |
| `issue_follows.user_id` | `users` | CASCADE | A follow needs both sides |
| `issue_follows.issue_id` | `issues` | CASCADE | A follow needs both sides |
| `feedback.issue_id` | `issues` | CASCADE | Meaningless without the issue |
| `audit_logs.actor_id` | `users` | SET NULL | Audit records must survive |

`notifications.notifiable_id` and `audit_logs.auditable_id` are polymorphic, so they cannot have foreign keys. The application must remove a user's notifications when permanently deleting that user.

## 4. Indexes

Primary keys and unique keys are indexed automatically. InnoDB also indexes any foreign key that has no suitable index, so only the additional indexes are listed.

| Table | Index | Used by |
| :--- | :--- | :--- |
| `locations` | UNIQUE (`building`, `floor`) | Prevents duplicates; building filter |
| `users` | (`role`, `status`) | Manage users filters |
| `issues` | (`reporter_id`, `created_at`) | My reports, newest first |
| `issues` | (`assigned_to`, `status`) | Staff queue |
| `issues` | (`department_id`, `status`) | Unassigned and department views |
| `issues` | (`status`, `created_at`) | Admin queue, newest first |
| `issues` | (`category_id`, `created_at`) | Issues by category, last 30 days |
| `issues` | (`location_id`, `created_at`) | Top locations, last 30 days |
| `issues` | (`status`, `resolved_at`) | Auto-close job |
| `issues` | FULLTEXT (`title`, `description`) | Keyword search |
| `comments` | (`issue_id`, `created_at`) | Comment thread in order |
| `comments` | (`moderation_status`, `created_at`) | Moderation queue |
| `issue_history` | (`issue_id`, `created_at`) | Status timeline |
| `notifications` | (`notifiable_type`, `notifiable_id`, `read_at`) | Unread count |
| `audit_logs` | (`auditable_type`, `auditable_id`) | Events for one record |
| `audit_logs` | (`event`, `created_at`) | Event type and date filters |
| `audit_logs` | (`created_at`) | Date filter across all events |

- `issue_follows` has the primary key (`user_id`, `issue_id`), which prevents duplicate follows and serves the Following page.
- `priority` has no index of its own because three values narrow the results very little.
- SQLite does not support this FULLTEXT index. If CI tests run on SQLite, the migration must skip it there.

## 5. Open questions for the team

1. **Statuses:** the wireframes show six, but the API contract has three (`open`, `in_progress`, `resolved`). This design uses six. Can the contract be updated?
2. **Location:** the contract accepts one `location` string. This design needs `location_id` and `room_or_area`, plus an endpoint that lists locations.
3. **Registration:** the wireframe asks for a department, but the contract's register request does not include one.
4. **System settings:** the default SLA and auto-close days need storage. Is a 13th `settings` table acceptable, or is 12 a strict limit?
