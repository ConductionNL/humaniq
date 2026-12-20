# Proposal: time-entry-request-upsert

## Why

integriq keeps Nextcloud in sync with Tempo (lane jira-tempo-sync). The coordinator decided on
20 Dec 2026 that its live sync books hours through `TimeEntryRequestedEvent`, not by writing
humaniq's register directly, so the rule that a sibling app never writes into humaniq's register
(REQ-TEC-010, ADR-041) holds for live traffic too. The event cannot carry that sync today:

- It finds an existing entry by its host object only. One Jira issue carries many worklogs, and
  one worklog over the daily cap becomes several entries, so a lookup by object would fold them
  into one entry.
- It never updates. A worklog changed in Tempo must change its entry.
- It carries no `sourceStatus` (REQ-TEC-012), so a worklog deleted in Tempo cannot be marked.

## What changes

- The request may name the entry's `id` (a UUID the asking app chooses, deterministic in
  integriq's case). With an `id`, humaniq creates the entry under it when it is new, updates it
  with the request's fields over the stored ones when they differ, and answers `created: false,
  updated: false` when nothing differs. The per-object lookup is skipped.
- Only an entry an app booked (origin `import` or `migration`) can be updated this way; an
  entry typed by hand is refused with `not-allowed`.
- The request may carry `sourceStatus` (`active` / `removed-in-tempo`). An update that changes only
  `sourceStatus` passes a locked timesheet, as REQ-TEC-012 already allows; every other update
  goes through the same save and the same lock as before (REQ-TEC-005).
- A background sync may name the `employeeId` it already knows instead of a `user` (an Atlassian
  account of a former colleague has no Nextcloud user), and the `billable`, `projectId` and
  `allocationKey` it carries. Only a call without a signed-in user, or HR, may name an Employee.
- Hours keep four decimals (was two), so a re-synced entry compares equal to the historic load.
- Without these fields, the event behaves as before.

## Impact

- `lib/Service/TimeEntryRequestService.php`, its unit test. No schema change, no migration.
- integriq switches its Tempo time-entry writes to the event once this is merged.
