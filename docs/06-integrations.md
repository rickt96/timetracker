# 06 — Integrations

The application talks to three external systems. Time flows **out** to the client's project management tool (ClickUp, and in future Jira). Data flows **in** from Clockify, Notion and ClickUp through one-way imports. No integration runs on a schedule: everything is triggered by a user action or a console command.

## Outbound: pushing time entries

### Design

The design follows the specification's strategy pattern. Each provider is a driver implementing [SyncDriverInterface](../app/Services/Sync/Contracts/SyncDriverInterface.php):

```php
public function validateConfiguration(array $configuration): bool;
public function syncTimeEntry(TimeEntry $timeEntry): SyncResult;
public function testConnection(): bool;
```

[SyncDriverManager](../app/Services/Sync/SyncDriverManager.php) maps the client's `sync_driver` enum to a driver instance and is the only class that knows the full list of drivers. A client without a driver gets the `NullDriver`. All provider-specific details — URLs, authentication, payload shape — stay inside the driver.

The application never creates remote tasks. A local task is linked to its remote counterpart by storing the remote id in `Task.external_id`, either by hand or through the ClickUp import described below.

### Flow

[SyncTimeEntryAction](../app/Actions/Sync/SyncTimeEntryAction.php) is the single entry point. It is invoked from the "sync" row action and the "sync" bulk action of the time entry tables.

1. The entry must have a task with an `external_id`, and the project's client must have a driver; otherwise the entry is marked failed with an explanatory message and no request is made.
2. The driver validates the client's `sync_configuration`.
3. The driver sends the entry. Any exception is caught and turned into a failure.
4. On success the entry gets `sync_status = synced`, `synced_at = now` and an empty `sync_error`; on failure, `sync_status = failed` and the error message.

An entry can be synced again at any time, including after a success. Nothing prevents a second push of an already-synced entry, so a repeated sync creates a duplicate entry on the remote side.

Every request and response is logged twice: to the dedicated `sync` log channel (`storage/logs/sync-YYYY-MM-DD.log`, kept 30 days by default) and to the activity log, attached to the time entry, so the raw exchange can be audited from the record itself.

### Drivers

| Driver | Status | Configuration keys | Request |
| --- | --- | --- | --- |
| ClickUp | Sync implemented | `api_key`, `team` | `POST https://api.clickup.com/api/v2/team/{team}/time_entries` with start and stop in epoch milliseconds, description and task id (`tid`); the key is sent raw in the `Authorization` header |
| Jira | Stub | none defined | Every method throws `SyncDriverNotImplementedException` |
| Null | Used when no driver is set | — | Never sends anything |

`testConnection()` is not implemented in any real driver. The interface method takes no arguments, so a driver has no configuration to test with; the method signature needs to change before it can be implemented.

The client form pre-fills `sync_configuration` with the keys returned by `ClientSyncDriver::defaultConfig()` when a driver is chosen.

## Inbound: imports

All imports are idempotent: running them again updates or skips what was already imported instead of duplicating it. Each one files records that have no natural Work Package under a dedicated Work Package created per project on demand ("Import Clockify", "Import Notion", "Import ClickUp").

### Clockify

[ClockifyImportService](../app/Services/Clockify/ClockifyImportService.php), run by `clockify:import`, migrates clients, projects, tasks and time entries from a Clockify workspace into a local workspace through the Clockify v1 API. It was written for a one-time, single-user migration: only the API key owner's entries are fetched, and all imported entries are attributed to one local user, created on demand.

Clockify projects without a client are attached to a fallback "unspecified client". Clients, projects and tasks are matched by name; time entries are matched by their Clockify id stored in `import_old_id`. Time entries are created through `CreateTimeEntryAction`, so they get the same rate snapshot and validation as manual ones. When a Clockify task description contains a ClickUp task id, it is copied into `external_id`, which makes the imported task immediately syncable. Tags are copied as strings. Entries without a project are skipped and reported. A dry-run mode prints the counts without writing.

A companion command, `app:sync-workpackage-budget-from-clockify`, copies budget hours and hourly rate from Clockify projects (matched by name) to all the Work Packages of the corresponding local project.

### Notion

Two services import from Notion through the API version pinned to `2022-06-28`, the last one where databases are queried at `/databases/{id}/query`.

[NotionTaskImportService](../app/Services/Notion/NotionTaskImportService.php) pulls a personal "Task" database (its id is a constant in the class) into local tasks. Pages are matched on `Task.notion_id`. Notion projects are resolved to local projects through a known internal id, and pages that cannot be resolved are skipped and counted. Notion's eleven statuses are mapped lossily onto the six local ones, and properties with no local column are written into a delimited block at the top of the description so that re-imports can replace it without losing manual edits. The page body can optionally be imported too, flattened into plain text by [NotionPageBodyRenderer](../app/Services/Notion/NotionPageBodyRenderer.php).

[NotionDocumentImportService](../app/Services/Notion/NotionDocumentImportService.php) imports any Notion database as documents under a given project. The page body is required: a page whose body cannot be read is skipped. Pages are matched on `Document.notion_id`, and title and content are fully overwritten on every run.

### ClickUp

ClickUp is used in both directions. Besides the outbound driver, three inbound features exist:

- **Import tasks by id** (`ClickUpDriver::importTask()`), available from the task board: the user picks a project and pastes one or more ClickUp task ids. Each task is fetched, created locally with its name and URL, and linked through `external_id`. Importing the same task twice into a project is refused.
- **Refresh task names** (`clickup:sync-task-names`): for every task with an `external_id` under a ClickUp client, the local name is replaced with the current ClickUp name.
- **Refresh task details** (`clickup:sync-task-details {project}`): for one project's tasks, the old local name is kept as a note in the description, the task is renamed to ClickUp's `custom_id` and name, and the URL is set.

## Credentials

Clockify and Notion credentials are global and come from the environment (`CLOCKIFY_API_KEY`, `NOTION_API_TOKEN`). ClickUp credentials are per client and stored in plain text in `clients.sync_configuration`; anyone who can edit a client can read them. Encrypting that column with an `encrypted:array` cast would be a small change worth considering.
