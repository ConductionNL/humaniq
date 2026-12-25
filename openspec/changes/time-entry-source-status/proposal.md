# Proposal: time-entry-source-status

## Why

integriq keeps Nextcloud in sync with Tempo (lane jira-tempo-sync). When a worklog is deleted in
Tempo, its imported TimeEntry must not disappear: approved hours are history, and a delete would
also fail on a locked timesheet. The coordinator decided on 20 Dec 2026 that humaniq carries a
marker instead: a TimeEntry property `sourceStatus` (`active` / `removed-in-tempo`, default
`active`).

## What changes

- `TimeEntry` gains `sourceStatus`, an enum with English title and description, facetable,
  default `active`. Schema version 0.4.0 to 0.5.0. Additive: existing entries read as `active`.
- `TimeEntryStampListener` lets an update that changes nothing but `sourceStatus` through,
  also when the parent timesheet is submitted or approved, and does not restamp it. Every other
  change to a locked entry is refused as before (REQ-TEC-005).

## Impact

- `lib/Settings/register.d/hr-timesheet.json`, `lib/Listener/TimeEntryStampListener.php`,
  new `lib/Listener/TimeEntrySourceMark.php`, l10n (en, nl).
- No migration, no change to hours, payroll or approval. Nothing in humaniq reads the marker yet.
