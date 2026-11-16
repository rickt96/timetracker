# 01 — Overview

## Purpose

Time Tracker records the hours spent on client work and turns them into the figures a freelancer or small team needs to run the business: how much of a contract's budget has been consumed, how much work has been produced but not yet invoiced, and how much has been invoiced but not yet collected.

The application is primarily used by a single person across several clients, but it is built as a multi-workspace, multi-user system. Every workspace is an isolated tenant with its own clients, projects, invoices and documents, and users can belong to more than one workspace with a different role in each.

## Scope

The current product covers six areas.

**Time tracking.** Manual entry of time entries by time range or by duration, duplication, a calendar view, quick logging from a task card or from the global search, and a dense "advanced management" table for bulk work.

**Project and budget control.** Clients own Projects; Projects are split into Work Packages, which represent the contractual budget lines (hours and hourly rate). Every time entry snapshots its hourly rate, so costs and revenue stay historically correct when rates change.

**Task management.** Tasks belong to a Work Package and have status, type, priority, assignee, due date, tags, attachments and comments. A Kanban board shows them by status.

**Reporting and billing.** Overview, Summary, Detailed and Weekly reports with Excel and PDF export; invoices linked to clients, projects and individual time entries; a billing dashboard comparing produced, invoiced and collected value.

**Documentation.** A tree of rich-text documents per workspace, optionally attached to a Client or a Project, with file import (txt, md, html, docx, odt) and Notion import.

**Integrations.** Manual push of time entries to external project management tools (ClickUp implemented, Jira stubbed), plus one-way imports from Clockify, Notion and ClickUp.

## Technology stack

| Layer | Technology |
| --- | --- |
| Language | PHP 8.3+ |
| Framework | Laravel 13 |
| Admin UI | Filament 5 (single panel at `/app`, multi-tenant) |
| Reactive UI | Livewire 4, Flux, Blaze |
| Authentication | Laravel Fortify (with two-factor and passkeys) |
| Database | SQLite by default; MySQL is supported through standard Laravel configuration |
| Calendar | `guava/calendar` |
| Kanban | `mokhosh/filament-kanban`, vendored under `packages/` and patched for Filament 4+ |
| Rich text | `kisame76/filament-advanced-rich-editor` (TipTap) with custom plugins |
| Document tree | `solution-forest/filament-tree` |
| Attachments | `spatie/laravel-medialibrary` via the Filament plugin |
| Audit trail | `spatie/laravel-activitylog` |
| Comments | `parallax/filament-comments` |
| Export | `maatwebsite/excel` (xlsx/csv), `barryvdh/laravel-dompdf` (PDF) |
| Document import | `phpoffice/phpword` |
| Quality | Pint, Larastan (PHPStan), Pest |

`spatie/laravel-permission` is installed and its tables are migrated, but the application does not use it: authorization is based on workspace roles and Laravel policies (see [02 — Architecture](02-architecture.md)).

## The product compared with the original specification

[DETAILS.md](../DETAILS.md) is the original specification, written in Italian for Laravel 12 and Filament 4. The application has since moved to Laravel 13 and Filament 5 and has diverged from the specification in several deliberate ways.

The **live timer** (start, stop, resume, one running timer per user) was never built. Time is always entered manually, either as a start/end range or as a duration. The `running` value of the time entry status enum is a leftover of that plan and is not produced by any code path.

The **Tag entity** was replaced by free-form string tags stored as a JSON array on both tasks and time entries. There is no Tag resource and no tag table.

The **"no overlapping entries" rule** is implemented in `TimeEntryEligibilityService::assertNoOverlap()` but switched off: the calls in the create and update actions are commented out, so overlapping entries are allowed.

On the other hand, the application now includes several things the specification did not ask for: invoicing and the billing dashboard, the document tree, the task Kanban board, favorites and recently opened records, activity logging on sync attempts, task comments and attachments, and the Clockify, Notion and ClickUp import tools.
