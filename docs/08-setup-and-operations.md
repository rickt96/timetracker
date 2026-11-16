# 08 — Setup and operations

## Requirements

PHP 8.3 or later with the extensions required by Laravel, plus `zip`, `xml` and `dom` for Word and OpenDocument import; Composer; Node.js with npm for the Vite build. SQLite is the default database. MySQL works through the standard Laravel `DB_*` variables, and the report queries avoid database-specific date functions for that reason.

## Installation

```bash
composer setup
```

The `setup` script installs PHP dependencies, creates `.env` from `.env.example`, generates the application key, runs the migrations, installs npm packages and builds the assets. Then create the public storage link, which attachments and documents need in order to be served:

```bash
php artisan storage:link
```

On a fresh database the migrations currently stop with an error: the migration that adds `workspace_id` indexes refers to a `tags` table whose creation migration has been deleted. Until that is fixed (see [ISSUES.md](ISSUES.md)), a new installation needs the `tags` block removed from `2026_07_17_114731_add_workspace_id_indexes_to_tenant_scoped_tables.php`.

After registering a user, open `/app`: the first visit asks the user to create a workspace.

## Running locally

```bash
composer dev
```

This starts the PHP development server, a queue listener and the Vite dev server together. The application does not dispatch its own jobs at the moment, but the queue is used by framework features such as queued notifications.

## Environment

The relevant variables beyond the Laravel defaults are:

| Variable | Purpose |
| --- | --- |
| `DB_CONNECTION`, `DB_DATABASE` | Database; defaults to `database/database.sqlite` |
| `FILESYSTEM_DISK_LOCAL_ROOT` | Root of the `public` disk, where task, invoice, project and document attachments are stored. Defaults to `storage/app/public`; can point to a folder outside the project |
| `CLOCKIFY_API_KEY` | Clockify import |
| `NOTION_API_TOKEN` | Notion imports |
| `NOTION_API_VERSION` | Notion API version; keep the default `2022-06-28`, later versions change how databases are queried |
| `LOG_SYNC_DAYS` | Retention of the `sync` log, 30 days by default |

ClickUp credentials are not environment variables: they are configured per client in the client form.

If the SQLite file lives in a folder synchronised by Dropbox, OneDrive or Google Drive, keep in mind that SQLite in WAL mode is not safe on such folders: the database file and its `-wal` file may be synchronised at different moments and become corrupt. A local path is preferable.

## Configuration

`config/timetracker.php` holds the only application-specific setting, `budget_thresholds` (default `[80, 90, 100]`), which drives the budget indicator colours.

`AppServiceProvider` applies global defaults: dates are immutable, destructive database commands (`migrate:fresh`, `db:wipe` and similar) are blocked in production, and passwords in production must be at least 12 characters with mixed case, numbers and symbols and must not appear in known breaches.

## Logs

Besides the default Laravel log, the `sync` channel writes daily files to `storage/logs/sync-*.log` with the raw request and response of every outbound sync attempt. The same information is stored in the `activity_log` table, attached to the time entry.

## Quality tooling

| Command | What it does |
| --- | --- |
| `composer lint` | Formats the code with Pint |
| `composer lint:check` | Checks formatting without changing files |
| `composer types:check` | Runs Larastan (PHPStan) with the configuration in `phpstan.neon` |
| `composer test` | Clears the config cache, then runs the lint check, the type check and the Pest suite |

GitHub Actions workflows for linting and tests are defined in `.github/workflows`. The Pest suite under `tests/` is no longer maintained and does not reflect the current code (for example, it still contains tests for the removed Tag entity), so Pint and Larastan are the reliable checks today.
