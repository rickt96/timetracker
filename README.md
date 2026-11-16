# Time Tracker

Time Tracker is a personal, multi-workspace time tracking and project control application built on Laravel 13 and Filament 5. It started as a Clockify-inspired tool and has grown into a small back office that also covers contract budgets (Work Packages), task management, invoicing, internal documentation and integrations with ClickUp, Clockify and Notion.

## Quick start

```bash
composer setup        # install dependencies, create .env, migrate, build assets
php artisan storage:link
composer dev          # server, queue listener and Vite together
```

Then open `/app`, sign in and create a workspace. A fresh database currently fails to migrate because of a stale reference to a removed `tags` table; [Setup and operations](docs/08-setup-and-operations.md) explains the workaround, together with the environment variables and quality tooling.

## Documentation

The [docs](docs/) folder describes the application as it exists in the code today. Where the code diverges from the original Italian specification ([DETAILS.md](DETAILS.md)), the documents follow the code and point out the difference.

| Document | What it covers |
| --- | --- |
| [01 — Overview](docs/01-overview.md) | Purpose, scope, technology stack, and how the current product compares with the original specification |
| [02 — Architecture](docs/02-architecture.md) | Layers, multi-tenancy, authorization, the Filament panel and the coding conventions in use |
| [03 — Domain model](docs/03-domain-model.md) | Entities, relationships, database schema and enums |
| [04 — Business rules](docs/04-business-rules.md) | Time entry rules, rate snapshots, budget calculations, Work Package and transfer rules |
| [05 — Features](docs/05-features.md) | What the user can do in the panel: time log, calendar, task board, reports, billing, documents |
| [06 — Integrations](docs/06-integrations.md) | Outbound sync drivers (ClickUp, Jira) and inbound imports (Clockify, Notion, ClickUp) |
| [07 — Console commands](docs/07-console-commands.md) | Artisan commands for imports, migrations of legacy data and maintenance |
| [08 — Setup and operations](docs/08-setup-and-operations.md) | Installation, environment variables, configuration, logging, quality tooling |
| [09 — Roadmap](docs/09-roadmap.md) | Open features and planned improvements |

A new contributor should read the overview, the domain model and the business rules first: together they explain why the data is shaped the way it is, especially the split between Projects, Work Packages and Tasks. The architecture document then explains where each kind of logic lives. The remaining documents are reference material.
