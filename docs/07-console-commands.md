# 07 — Console commands

The application's own Artisan commands fall into three groups: imports from external systems, refreshes from ClickUp, and data maintenance. One-off commands written for a specific migration of the author's data live in `app/Console/Commands/OneShot/`, which is listed in `.gitignore`: they are still discovered by Artisan, but they are private and not part of the product (see [One-off commands](#one-off-commands-private)). Every command that writes data in bulk accepts `--dry-run`, which prints what would change without touching the database. Running a dry run first is the recommended habit.

## Imports

### `clockify:import`

```bash
php artisan clockify:import {clockify-workspace} --workspace={id}
    [--user-email=admin@mail.com] [--from=Y-m-d] [--until=Y-m-d] [--dry-run]
```

Imports clients, projects, tasks and time entries from a Clockify workspace into a local workspace. `--workspace` is required. All imported entries are attributed to the user identified by `--user-email`, created if missing and added to the workspace as admin. `--from` and `--until` restrict the time entries by date. Requires `CLOCKIFY_API_KEY`. See [06 — Integrations](06-integrations.md) for the mapping rules.

### `notion:import-tasks`

```bash
php artisan notion:import-tasks [--project={id}] [--with-body] [--dry-run]
```

Imports the personal Notion "Task" database into local tasks, under an "Import Notion" Work Package per project. `--project` limits the import to one local project. `--with-body` also reads the content of each page, which costs at least one extra API call per task. Requires `NOTION_API_TOKEN`.

### `notion:import-documents`

```bash
php artisan notion:import-documents {database} {project} [--dry-run]
```

Imports the pages of any Notion database as documents attached to the given local project, page content included.

## ClickUp refreshes

### `clickup:sync-task-names`

```bash
php artisan clickup:sync-task-names [--dry-run]
```

For every task with an `external_id` under a project whose client uses the ClickUp driver, replaces the local name with the name currently on ClickUp. Clients without an `api_key` are skipped with a warning.

## Data maintenance

### `projects:create-default-work-packages`

```bash
php artisan projects:create-default-work-packages [--dry-run]
```

For each project without any Work Package, creates one named after the project, inheriting its description, budget hours and hourly rate. Time entries logged directly on the project, and tasks or entries left under a soft-deleted Work Package of the same project, are moved into it. Runs in a single transaction.

## One-off commands (private)

These live in `app/Console/Commands/OneShot/` (namespace `App\Console\Commands\OneShot`). The folder is git-ignored; files committed before the rule was added stay tracked until they are removed with `git rm --cached`. A fresh clone may not have them.

### `app:import-invoice`

Imports invoices from a Notion CSV export. **Not reusable as is**: the CSV path is hard-coded to a file on the author's machine, and the command force-deletes every existing invoice and invoice–project link before reimporting. Treat it as a historical one-off.

### `app:consolidate-invoice-notes {path}`

Reads a folder of Markdown files exported from Notion, one per invoice, and merges their content into the matching invoices' notes.

### `clickup:sync-task-details`

```bash
php artisan clickup:sync-task-details {project} [--dry-run]
```

For the tasks of one project, keeps the previous local name as a note in the description, renames the task to ClickUp's `custom_id` and name, and stores the ClickUp URL.

### `projects:transfer-to-work-packages`

```bash
php artisan projects:transfer-to-work-packages [--dry-run]
```

Consolidates several "source" projects — historically used as one project per year or scope — into Work Packages of a single "master" project. The source projects' Work Packages are re-parented rather than recreated, their time entries follow, and the source projects are archived, not deleted. The master and source ids are constants at the top of the command (`MASTER_PROJECT_ID`, `SOURCE_PROJECT_IDS`) and are currently set to empty values, so the file must be edited before each use.

### `app:sync-workpackage-budget-from-clockify {clockify-workspace}`

For every local project that has a namesake on Clockify, copies the Clockify budget hours and hourly rate onto all of the local project's Work Packages. Supports `--dry-run`.

### `app:set-old-sync-log-command`

Marks a hard-coded list of time entries, identified by their Clockify id, as synced at a given date. It was used once to record which entries had already been pushed to ClickUp before the sync feature existed. It has no further use and can be deleted.
