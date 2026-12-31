## 1. Field and guard

- [x] 1.1 Add `sourceRef` to `TimeEntry` in `register.d/hr-timesheet.json` (string, English
      title and description), schema version 0.6.0, l10n en and nl.
- [x] 1.2 Let a write that only fills an empty `sourceRef` pass a locked parent unstamped
      (`TimeEntrySourceMark`). Verify: `TimeEntrySourceMarkTest` (fill passes, replace refused,
      fill plus an hours change refused, mark with the same reference passes).

## 2. Close

- [x] 2.1 integriq writes `sourceRef` from the import and pages `tempo-reconcile` on it
      (integriq main: mapping `tempo-worklog-to-time-entry`, flow `tempo-reconcile`).
- [x] 2.2 Archive the change into `openspec/specs/time-entry-capture/spec.md`.
