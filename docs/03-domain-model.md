# 03 — Domain model

## The core hierarchy

The model is built around one chain of ownership: a **Workspace** contains **Clients**, a Client has **Projects**, a Project is split into **Work Packages**, a Work Package contains **Tasks**, and **Time Entries** record the hours spent.

The distinction between Project, Work Package and Task is the most important design decision in the application, and it comes straight from the original specification. A Project is the overall contract with the client. A Work Package is a contractual and accounting line of that contract — "Implementation", "Testing", a yearly maintenance package — with its own hour budget and optionally its own rate. A Task is a unit of operational work and the only thing that maps to an item in an external tool such as ClickUp. Keeping budget lines out of the task tree means tasks never have to carry accounting responsibilities, and Work Packages never need to be synced anywhere.

A Time Entry always belongs to a Project. It may also reference a Task and a Work Package; when it references a Task, its Work Package is always the Task's own. The Work Package is stored directly on the time entry (rather than derived through the Task) so that entries logged at Work Package level without a Task can still count against the right budget.

```mermaid
erDiagram
    WORKSPACE ||--o{ WORKSPACE_USER : has
    USER ||--o{ WORKSPACE_USER : "member of"
    WORKSPACE ||--o{ CLIENT : owns
    WORKSPACE ||--o{ PROJECT : owns
    WORKSPACE ||--o{ INVOICE : owns
    WORKSPACE ||--o{ DOCUMENT : owns
    CLIENT ||--o{ PROJECT : has
    PROJECT ||--o{ WORK_PACKAGE : "split into"
    PROJECT }o--o{ USER : "members (project_user)"
    WORK_PACKAGE ||--o{ TASK : contains
    PROJECT ||--o{ TIME_ENTRY : logs
    WORK_PACKAGE |o--o{ TIME_ENTRY : "counts against"
    TASK |o--o{ TIME_ENTRY : "logged on"
    USER ||--o{ TIME_ENTRY : authors
    USER |o--o{ TASK : "assignee"
    CLIENT ||--o{ INVOICE : billed
    INVOICE }o--o{ PROJECT : "invoice_project"
    INVOICE }o--o{ TIME_ENTRY : "invoice_time_entry"
    DOCUMENT |o--o{ DOCUMENT : "parent"
```

## Entities

### Workspace and membership

`workspaces` holds the tenant: name, description, owner (`owner_id`) and a free `settings` JSON column that is currently unused. `workspace_user` links users to workspaces with a `role` (`owner`, `admin`, `member`) and a unique constraint on the pair. The owner is also a member with the owner role; `owner_id` is used only to decide who may delete the workspace.

### User

The standard Laravel user, extended by Fortify with two-factor columns and by the passkeys table. Users have relations to their workspaces, projects (`project_user`), time entries, favorites (projects, clients, documents) and page visits.

### Client

Belongs to a workspace and carries contact details, a color and an `is_active` flag. It also holds the integration settings: `sync_driver` (enum `ClientSyncDriver`, nullable) and `sync_configuration` (JSON whose shape depends on the driver). The driver is configured on the Client, not on the Project, because a client normally uses one tool for all its work. Soft-deleted.

### Project

Belongs to a workspace and a client. Besides name, description, color and a free `note`, it has a `status` (`active`, `archived`), a `visibility` (`public`, `private`), an overall `budget_hours` and a default `hourly_rate`. Projects have members, Work Packages, time entries, invoices, attachments (media library) and documents. The `selectable` scope returns only active projects. Soft-deleted.

`visibility` and the members relation are stored and editable, but no query currently restricts private projects to their members.

### Work Package

Belongs to a project and has a name, description, `budget_hours`, an optional `hourly_rate`, a `sort_order` and a `status` (`planned`, `in_progress`, `completed`, `on_hold`). `effectiveHourlyRate()` returns its own rate or, if empty, the project's. Soft-deleted.

### Task

Belongs to a Work Package. Fields: name, description, `status`, `type`, `priority`, `expire` (due date and time), `assignee_id`, free tags (JSON array) and several external identifiers:

- `external_id` — the id of the task in the client's sync tool; required for pushing time to it.
- `url` — a direct link to the external task.
- `notion_id` — the Notion page uuid, used as the match key by the Notion import.
- `import_old_id` — the Clockify task id, kept for traceability only.

Tasks support attachments (media library collection `attachments`) and comments (`filament_comments`). Soft-deleted.

### Time Entry

The central fact table. Each row stores the author (`user_id`), `project_id`, optional `work_package_id` and `task_id`, a description, the `date`, `started_at` and `ended_at`, the computed `duration_seconds`, a `status`, the snapshotted `hourly_rate`, the computed `total_amount`, free tags and the sync state (`sync_status`, `synced_at`, `sync_error`, plus an `import_old_id` holding the Clockify id of imported entries). The migrations also create an `external_id` column that nothing writes, and do not create `import_old_id`; see [ISSUES.md](ISSUES.md) for this schema drift. Indexes cover `(user_id, started_at)` and `(project_id, date)`. Soft-deleted.

The model exposes a derived `client` attribute (through the project) and implements the calendar package's `Eventable` contract, so it can be rendered directly as a calendar event coloured with its project's color.

### Invoice

Belongs to a workspace and a client and is identified by `year` and `number`, unique per workspace; the `label` attribute renders as `year-number`. It has an `amount`, a `status` (`draft`, `sent`, `collected`, `cancelled`), `sent_at` and `collected_at` dates, a note and attachments. Invoices link to many projects (`invoice_project`) and to the specific time entries they bill (`invoice_time_entry`). Soft-deleted.

### Document

A rich-text page belonging to a workspace, organised as a tree through `parent_id` (the root level uses `-1`, as required by `solution-forest/filament-tree`) and ordered by `sort_order`. A document can optionally be attached to a Client or a Project through the polymorphic `documentable` relation. It has a title, an auto-generated `slug` used in URLs as `{id}-{slug}`, HTML `content`, the author (`created_by`), a `notion_id` for re-imports and file attachments. Documents are not soft-deleted.

### Supporting tables

| Table | Purpose |
| --- | --- |
| `favorites` | Polymorphic favorites per user (projects, clients, documents) |
| `page_visits` | Last time a user opened a record page; one row per user and record |
| `activity_log` | Spatie activity log; currently written by the sync drivers to keep the raw request and response on the time entry |
| `filament_comments` | Comments on tasks |
| `media` | Spatie media library attachments |
| `permissions`, `roles`, `model_has_*`, `role_has_permissions` | Spatie permission tables, unused |
| `jobs`, `cache`, `sessions`, `passkeys` | Framework infrastructure |

## Enums

| Enum | Values | Notes |
| --- | --- | --- |
| `WorkspaceRole` | owner, admin, member | Owner and admin can manage the workspace |
| `ProjectStatus` | active, archived | Archived projects cannot receive new time |
| `ProjectVisibility` | public, private | Stored only |
| `WorkPackageStatus` | planned, in_progress, completed, on_hold | |
| `TaskStatus` | backlog, todo, in_progress, test, done, cancelled | The Kanban board shows only backlog, todo, in_progress and test |
| `TaskType` | activity, bug, feature, improvement | Nullable column |
| `TaskPriority` | high, medium, low, nice-to-have | See the default-value issue in [ISSUES.md](ISSUES.md) |
| `TimeEntryStatus` | running, completed | Only `completed` is ever written |
| `TimeEntrySyncStatus` | pending, synced, failed | New entries start as `pending` |
| `InvoiceStatus` | draft, sent, collected, cancelled | |
| `ClientSyncDriver` | clickup, jira | Null means no sync |

## Tags

Tags are not an entity. Tasks and time entries each have a `tags` JSON column holding an array of strings. `App\Support\TagOptions` builds the list of suggestions from the values already in use, and reports filter on them with `whereJsonContains`. This keeps tags cheap to use, at the cost of no colours, no renaming and no workspace-level management.
