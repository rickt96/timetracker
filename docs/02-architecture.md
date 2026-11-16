# 02 — Architecture

## Shape of the application

Time Tracker is a conventional Laravel monolith whose entire user interface is a single Filament panel. The public routes in `routes/web.php` only serve the welcome page, the starter-kit dashboard and the Livewire settings pages inherited from the Laravel starter kit; all day-to-day work happens inside the panel mounted at `/app`, configured in [AppPanelProvider](../app/Providers/Filament/AppPanelProvider.php).

The code is organised so that Filament classes deal only with presentation, while anything that changes data in a non-trivial way goes through an Action or a Service. This rule comes from the original specification and is followed fairly consistently.

| Directory | Responsibility |
| --- | --- |
| `app/Models` | Eloquent models, casts, relationships and small helpers (`WorkPackage::effectiveHourlyRate()`, `Document::urlSegment()`) |
| `app/Enums` | Backed enums for every status-like column, implementing Filament's label and color contracts |
| `app/Actions` | Single-purpose write operations: create, update and duplicate a time entry, create a workspace, sync a time entry |
| `app/Services` | Calculations, queries and multi-step operations: budgets, reports, billing, transfers, imports, sync drivers |
| `app/Policies` | Authorization per model, based on the user's role in the workspace |
| `app/Filament` | Resources, pages, widgets, form components and shared actions |
| `app/Console/Commands` | Imports and one-off data maintenance |
| `app/Livewire` | Settings pages from the starter kit, plus the global "log time" modal |
| `packages/mokhosh/filament-kanban` | Vendored Kanban package, autoloaded through `composer.json` |

## Actions and services

Actions are invokable-style classes with a single `handle()` method, resolved from the container. The time entry actions are the most important ones: `CreateTimeEntryAction` and `UpdateTimeEntryAction` are the only places that write time entries from the UI, and every other entry point (duplicate, copy previous day, copy last activity, quick log from a task) is built on top of them. This guarantees that duration, Work Package resolution and rate snapshots are computed in one place. The details are in [04 — Business rules](04-business-rules.md).

Services fall into three groups. Calculation services (`TimeEntryCalculator`, `BudgetUtilizationService`) are stateless and return plain values or readonly value objects such as `BudgetSnapshot`. Query services (`TimeReportService`, `InvoiceReportService`, `DashboardStatsService`) take the current workspace and a filter array and return aggregates; every report page and widget reads through them, so the same filter means the same thing everywhere. Operational services (transfers, imports, ClickUp pulls) perform multi-step writes, usually inside a transaction, and many accept a `$dryRun` flag and a progress callback so the console commands can preview their effect. Import and sync services return small summary objects (`*Summary`) that the commands render as tables.

## Multi-tenancy

The tenant is the `Workspace` model. Filament's tenancy is enabled with `->tenant(Workspace::class)`, a tenant menu and a registration page, so every panel URL carries the workspace id and Filament scopes resources automatically.

Automatic scoping only works for models that have a direct `workspace_id` column: Clients, Projects, Invoices and Documents. Work Packages, Tasks and Time Entries reach their workspace indirectly, through the Project. Their resources therefore set `$isScopedToTenant = false` and override `getEloquentQuery()` with a `whereHas` on the project's `workspace_id`. Any new query on these three models outside their resources must apply the same constraint by hand; the report services do so by joining `projects` and filtering on `projects.workspace_id`.

Membership is stored in the `workspace_user` pivot (model `WorkspaceUser`) together with the user's role. `User::canAccessTenant()` checks membership, and `User::getTenants()` feeds the tenant switcher. Creating a workspace goes through `CreateWorkspaceAction`, which attaches the creator as owner in the same transaction.

## Authorization

Authorization is role-based per workspace, not global. `WorkspaceRole` has three cases — owner, admin and member — and `canManageWorkspace()` is true for owners and admins. `User::roleIn($workspace)` returns the role, or null for non-members.

The policies share one pattern. Listing is always allowed, because the tenant scope already restricts the rows, and viewing a single record requires membership of its workspace. For master data (clients, projects, work packages, tasks) creating, updating and deleting require a managing role. Time entries are more permissive: any member of the current workspace can create one, and an entry can be edited or deleted by its author or by a manager. Since a "create" check has no record to derive a workspace from, the shared `ChecksWorkspaceRole` trait resolves the role in the current Filament tenant instead. Deleting a workspace is reserved to its owner.

There is no policy for Invoices or Documents; access to them is governed only by the tenant scope.

## The Filament panel

Resources follow Filament's split layout: the Resource class wires things together, while forms live in `Schemas/*Form.php`, tables in `Tables/*Table.php`, and relation managers in `RelationManagers/`. Navigation is grouped in Italian: *Anagrafiche* (clients, projects, work packages, tasks, documents), *Report*, *Fatturazione* and *Amministrazione* (workspaces), with the time tracker, calendar and task board at the top level.

A few cross-cutting pieces are worth knowing about:

- `AppServiceProvider` sets defaults for every table (pagination options 25/50/100/250, 50 per page, filters in a modal), switches dates to `CarbonImmutable`, enforces strong passwords and blocks destructive database commands in production.
- `LogTimeEntryAction` is a reusable "Registra ore" modal that logs time on a task. It is mounted from the Kanban card and, through the `LogTimeEntryModal` Livewire component injected at `BODY_END`, from global search results, which cannot host actions on their own.
- The `TracksPageVisit` concern records the last time the user opened a record page into `page_visits`; the dashboard's "recents" widget reads it.
- The rich editor is extended with a task mention provider, a checklist block, and a TipTap plugin that opens links on Ctrl+click (registered as a Filament asset).
- A custom Vite theme (`resources/css/filament/app/theme.css`) compiles the Tailwind utilities used by the project's own Blade views and by the Kanban package.

## Conventions

The code is written in English; the user interface, validation messages and notifications are in Italian, as are some comments in newer files. Status-like columns are always stored as strings and cast to enums. Money is stored as `decimal(10,2)` and handled as strings formatted with two decimals to avoid float drift; durations are stored as integer seconds. Soft deletes are used on clients, projects, work packages, tasks, time entries and invoices, but not on documents or workspaces. Comments marked `ponytail:` flag deliberate simplifications with a known ceiling.
