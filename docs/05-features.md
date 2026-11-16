# 05 — Features

This document describes what a user can do in the Filament panel. Labels in the interface are in Italian; they are quoted here where it helps to find the feature.

## Access and workspaces

Users sign in at `/app/login`. Registration of new accounts, password reset, email verification, two-factor authentication and passkeys are provided by Fortify and the Laravel starter kit; profile, appearance and security settings live on the starter-kit Livewire pages under `/settings`.

After sign-in the user works inside one workspace at a time and can switch from the tenant menu. A new workspace can be created from the panel's registration page; its creator becomes the owner. Owners and admins manage members and their roles from the workspace resource (*Amministrazione*).

## Home dashboard

The panel's home page is a personal summary rather than an analytics page. It shows hours logged today, this week and this month; the user's open tasks with a due date, grouped into due today, overdue and upcoming; the favourite projects, clients and documents; and the records the user opened most recently. Documents in both lists, as in global search, open inside their project's or client's *Documenti* tab. The previous analytics dashboard was moved to *Report → Panoramica*.

## Logging time

The **time tracker** page (*Time tracker*) is the day-to-day list of the user's entries, tuned for quick logging. Each row can be duplicated, edited or synced to the client's external tool, and several rows can be synced in bulk.

**Advanced management** (*Gestione avanzata*) is a second, denser table over the same data, meant for administrative work: it shows rate, amount, sync status and linked invoices, and offers bulk actions to attach entries to an invoice or to sync them.

The **calendar** shows entries as events coloured by project. Clicking an event opens it for editing, and an entry can be duplicated from the calendar.

Time can also be logged **directly on a task** with the *Registra ore* modal, which asks only for the date, the start and end time and a description; the project, Work Package and rate come from the task. The modal is available on Kanban cards and from the global search results, so finding a task and logging time on it takes two steps.

All of these entry points share the rules described in [04 — Business rules](04-business-rules.md).

## Master data

Clients, projects, Work Packages and tasks each have a full Filament resource under *Anagrafiche*, with search, filters and relation managers that let the user navigate down the hierarchy: a client shows its projects; a project shows its Work Packages, tasks, time entries and members; a Work Package shows its tasks.

Work Package lists (both the resource and the project's relation manager) display a budget column with consumed hours against the budget and a colour that follows the configured thresholds. The equivalent column on the project list is currently commented out; project-level budget figures appear in the summary report. Projects, clients and documents can be marked as favourites.

The resources also expose the transfer operations: moving tasks to another Work Package of the same project, moving a Work Package to another project, and assigning a project's orphan time entries to a Work Package.

## Tasks

Besides the task resource, the **task board** (*Task board*) is a Kanban view of the tasks in the current workspace, with columns for backlog, to do, in progress and test; done and cancelled tasks are not shown. Cards can be dragged between columns to change status, and each column loads 30 cards at first with a "load more" button. The board can be filtered by text, project, assignee and priority.

From the board the user can create a task, open its details, log time on it, switch to the table view, and import one or more tasks from ClickUp by pasting their ids (see [06 — Integrations](06-integrations.md)).

Task details include a rich-text description with task mentions and checklists, attachments, comments, tags, the external link and the due date.

## Reports

Four report pages live under *Report*, all reading from [TimeReportService](../app/Services/Reports/TimeReportService.php) and sharing the same filters: date range, client, project, Work Package, task, user and tag.

- **Panoramica** (overview) shows the hours by project as a chart, a table and a doughnut.
- **Riepilogo** (summary) shows the total hours, totals by project, client, user and Work Package, a daily chart stacked by project and a budget-planned-versus-consumed comparison per project. It can be exported to Excel or PDF.
- **Dettagliato** (detailed) lists the individual entries matching the filters, with Excel export.
- **Settimanale** (weekly) shows a week grid of hours per project and day, with buttons to move to the previous and next week.

Weekly and monthly totals are bucketed in PHP rather than with database-specific date functions, so the reports behave the same on SQLite and MySQL.

## Billing

Under *Fatturazione*, the **invoice** resource manages invoices per client, with linked projects, linked time entries, attachments and notes. The **billing dashboard** filters by year and client and shows produced, invoiced and collected value, the collection rate, monthly invoiced totals by status, a per-client breakdown, and the list of invoices sent but not yet collected, oldest first.

## Documents

Each workspace has a tree of rich-text documents (*Documenti*). Pages can be nested, reordered by drag and drop, renamed and cloned. A document can be attached to a client or a project, and clients and projects each have a *Documenti* tab showing the tree of their own documents.

The *Documenti* tab works like ClickUp Docs. The sidebar tree can be collapsed branch by branch; the closed branches are remembered for the session, and the branch holding the open document is always expanded. The open document is highlighted. *+* (new page, or new sub-page on a row) creates a page called *Senza titolo* and opens it straight away with the title selected. The title is edited in place at the top of the page, and the slug follows it (links keep working because they resolve by id). Changes are saved automatically one second after the user stops typing; `Ctrl+S` saves at once, opening another document saves first, and closing the tab with unsaved changes asks for confirmation. Deleting the open document, or one of its ancestors, moves to the deleted page's parent, or to the empty view if it was a root page.

The *Nascondi elenco* / *Mostra elenco* action in the page header removes or brings back the sidebar (remembered for the session), and the editor is centred at a readable width. The breadcrumb shows the project or client, the parent pages and the open page, each link going to that level. The sidebar search matches titles and document text; a match found only in the text shows a short excerpt under the title. `Ctrl+K` opens the sidebar and focuses the search. *Duplica* copies the page with all its sub-pages and attachments, places the copy right after the original, and makes the current user its author; the Notion id is not copied.

Documents can be created by importing files: plain text, Markdown, HTML, Word (`.docx`) and OpenDocument (`.odt`) are converted to HTML, and images embedded in Word and OpenDocument files are extracted and stored as attachments. Documents can also be imported from a Notion database with a console command.

## Global search

The search box in the top bar searches across the resources that declare searchable attributes. Task results offer the *Registra ore* action described above. Document results (searched by title, slug and text) open the document inside its project's or client's *Documenti* tab; a document with no owner opens on the plain document view page.
