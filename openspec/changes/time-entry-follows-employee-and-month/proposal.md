# Proposal: time-entry-follows-employee-and-month

## Why

integriq imports Tempo worklogs as TimeEntry objects. A resync replaces a derived employee id
with the real Employee on many of about 40,645 imported entries (integriq#5694). The stamp
listener kept every updated entry in its stored timesheet unless the write named another one, so
those entries would stay in a timesheet of an employee that does not exist. A clocked entry that
starts just after local midnight also landed on the previous day, and on the first of a month in
the previous month's timesheet, because the day and the month were read in UTC (humaniq#1982).

## What changes

- On update, `TimeEntryStampListener` keeps the stored parent only while it belongs to the
  write's employee and month. Otherwise the entry moves to that employee's draft or rejected
  timesheet for the month, which is created when none exists. A parent that the write merely
  carries over from the stored entry is not an explicit choice.
- A clocked entry's `date`, its timesheet month and the cost-centre reference date are read in
  the instance's default time zone. A booking without start and end keeps the date it was
  booked on.
- Both timesheets' totals are recomputed by the existing `TimesheetAggregateListener`, which
  already handles the old and the new parent of an update (REQ-TEC-004).

## Locked timesheets

REQ-TEC-005 governs, unchanged. A move is refused when the stored timesheet is submitted or
approved, and when the target month's only timesheet for the new employee is submitted or
approved. There is no exception for imported entries (`origin` `migration`): the only exempt
writes are humaniq's own internal ones, and an importer's exceptions are limited to the source
marks of REQ-TEC-012, REQ-TEC-017 and REQ-TEC-018. An importer that is refused records the
reason with `writeRefusal`; a reopen of the timesheet is the route to the correction.

## Impact

- `lib/Listener/TimeEntryStampListener.php` (new `IDateTimeZone` dependency) and the new
  `lib/Listener/TimeEntryPlacement.php`, which holds the day and the parent choice.
- No schema change, no migration. Existing entries move on their next write.
