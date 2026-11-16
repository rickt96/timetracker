# 04 — Business rules

This document lists the rules the application enforces, where they live in the code, and the rules from the original specification that are not enforced.

## Recording time

Every time entry is written through [CreateTimeEntryAction](../app/Actions/TimeEntry/CreateTimeEntryAction.php) or [UpdateTimeEntryAction](../app/Actions/TimeEntry/UpdateTimeEntryAction.php). Forms, the calendar, the Kanban "log time" modal, the duplication features and the Clockify import all go through them, so the rules below hold regardless of the entry point. The transfer services described later are the exception: they bulk-update `project_id` and `work_package_id` directly, without recalculating anything.

### Entry modes

The form accepts two input shapes, and [TimeEntryCalculator](../app/Services/TimeEntryCalculator.php) reduces both to a start and an end instant:

- **Time range**: a date plus a start and end time (`09:00`–`12:30`). The times are anchored to the date. A value that already contains a date (for example a full datetime from an import) is parsed as-is, which allows entries that cross midnight.
- **Duration**: a date plus a number of minutes, with no start time. The entry starts at midnight of that date and ends after the given duration. The specification's "duration" and "minutes only" modes are the same thing at a different UI granularity.

The end must be strictly after the start, otherwise the action throws a validation error on `ended_at`. The duration is always computed as `ended_at − started_at` in seconds and is never taken from the user. The entry's `date` is always the date of `started_at`.

### Project eligibility

[TimeEntryEligibilityService](../app/Services/TimeEntryEligibilityService.php) rejects an entry when its project is archived or its client is inactive. The check runs on both create and update, so an existing entry on a project that has since been archived cannot be edited until the project is reactivated. The client selects in the project and invoice forms also list only active clients.

### Overlapping entries

The specification forbids overlapping intervals for the same user. The check exists (`assertNoOverlap()`, with a row lock to avoid races) but both calls are commented out with the note *"consento l'overlap"*. Overlaps are therefore allowed, which is consistent with duration-mode entries that all start at midnight.

### Work Package resolution

When an entry references a Task, its Work Package is always the Task's own, and any `work_package_id` sent by the caller is ignored. Without a Task, an explicitly submitted Work Package is used. On update, the Work Package is re-derived whenever `task_id` is part of the payload, so the two can never drift apart.

## Rates, amounts and history

The hourly rate is copied onto the time entry once, at creation, using the first value available among the Work Package's own rate, the Project's rate and nothing (null). `total_amount` is `duration in hours × hourly_rate`, rounded to two decimals, or null when there is no rate.

The update action deliberately never re-reads the rate: it recalculates `total_amount` from the new duration and the rate already stored on the entry. As a result, changing a Project's or Work Package's rate never alters entries already recorded, which is what keeps historical costs stable. A different rate for a single entry can be set by editing the entry's rate directly.

The application does not distinguish cost from revenue: both are the sum of `total_amount`. The budget snapshot exposes `totalCost` and `totalRevenue`, but they hold the same value.

## Budgets

[BudgetUtilizationService](../app/Services/Budget/BudgetUtilizationService.php) produces a `BudgetSnapshot` for a Project (all its entries) or for a Work Package (entries whose `work_package_id` matches). The snapshot contains:

| Figure | Formula |
| --- | --- |
| Consumed hours | Sum of `duration_seconds` ÷ 3600, rounded to 2 decimals |
| Remaining hours | `budget_hours − consumed hours` (null without a budget) |
| Utilization % | `consumed ÷ budget_hours × 100` (null without a positive budget) |
| Total amount | Sum of `total_amount` |
| Average rate | `total amount ÷ consumed hours` |
| Economic budget | `budget_hours × hourly rate` (the Work Package uses its effective rate) |
| Economic budget remaining | `economic budget − total amount` |

The visual state follows the thresholds in `config/timetracker.php` (`[80, 90, 100]` by default): below the first threshold the indicator is green, from the first threshold up to the last it is amber, and at or above the last it is red.

An entry contributes to both its Work Package's budget and its Project's budget. Project and Work Package budgets are independent figures: nothing checks that the Work Package budgets of a project add up to the project budget.

## Moving work between containers

Several services move records while keeping the hierarchy consistent. They all update soft-deleted time entries too, so that a later restore does not bring back an entry pointing at the wrong place.

- **Moving tasks** to another Work Package ([TaskTransferService](../app/Services/Task/TaskTransferService.php)) is allowed only within the same project, and updates the `work_package_id` of the tasks' time entries.
- **Moving a Work Package** to another project ([WorkPackageTransferService](../app/Services/WorkPackage/WorkPackageTransferService.php)) is allowed only within the same workspace and moves the `project_id` of its time entries; tasks follow automatically.
- **Assigning orphan entries** ([AssignOrphanTimeEntriesService](../app/Services/TimeEntry/AssignOrphanTimeEntriesService.php)) attaches a project's entries without a Work Package to a chosen Work Package. As an escape hatch the Work Package may belong to another project, in which case the entries move with it.
- **Consolidating projects into Work Packages** and **creating default Work Packages** are console-only operations described in [07 — Console commands](07-console-commands.md).

Because budgets are always computed live from the time entries, no statistic needs to be recalculated after a move.

## Duplication

[DuplicateTimeEntryAction](../app/Actions/TimeEntry/DuplicateTimeEntryAction.php) creates a new entry with the same project, task, Work Package, description and tags on a target date, through the create action (so the rate is re-read from the current Project or Work Package rather than copied from the source). Without a start time the copy is a duration-mode entry; with one, it keeps the original duration from that start time. Times are copied with minute precision.

"Copy previous day" duplicates all of yesterday's entries onto today, keeping each one's time of day, inside one transaction. "Copy last activity" duplicates the user's most recent entry starting now. Both actions exist but their buttons are currently commented out of the time entry list page; duplication of a single entry is available from the tables and the calendar.

## Invoicing

An invoice number is unique per workspace and year. Time entries are linked to an invoice with a bulk action that adds them without removing entries attached earlier. The invoice amount is entered by hand; a helper button fills it with the sum of `total_amount` of the linked entries, but the two are not kept in sync afterwards.

The billing figures distinguish three values on purpose. *Produced* is the sum of `total_amount` of the time entries in the period, whether invoiced or not. *Invoiced* is the amount of invoices that are sent or collected; drafts and cancelled invoices are excluded. *Collected* is the amount of collected invoices only. The gap between produced and invoiced is the backlog still to bill.

## External sync

The rules for pushing time to external tools are described in [06 — Integrations](06-integrations.md). In short: sync is always manual, a time entry can be synced only if its task has an `external_id` and its client has a valid driver configuration, the outcome is stored on the entry, and an entry can be synced again any number of times.

## Rules from the specification that are not enforced

| Rule | Status |
| --- | --- |
| One running timer per user | Not applicable: there is no timer |
| No overlapping intervals per user | Implemented but disabled |
| Private projects visible only to members | Not enforced |
