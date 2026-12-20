# Design: time-entry-source-status

## D1 A marker, never a delete

`sourceStatus` says whether the record an entry was imported from still exists. Only an importer
sets it (integriq's Tempo reconcile: `removed-in-tempo` when a worklog is gone, `active` when it
returns). Hand-entered bookings keep the default. The name is source-neutral so a later source
can add its own value; only Tempo exists today.

## D2 The mark passes a locked parent

Most imported worklogs sit on approved timesheets, which REQ-TEC-005 locks. The mark moves no
hours, no day, no employee and no approval, so the listener treats an update whose payload equals
the stored one apart from `sourceStatus` (and the `@self` / `id` metadata) as a mark: it stands
aside, with no guard and no restamp. A mark combined with any other change, or a write that
re-saves the same value, goes through the normal guard and is refused on a locked parent. The
check lives in its own class (`TimeEntrySourceMark`) to keep the listener under the class
complexity limit.

Who may set it is the schema's update rule (HR, or the entry's own user). The marker carries no
money and no approval, so no extra role check is added.
