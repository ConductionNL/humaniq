## 1. Field and guard

- [x] 1.1 Add `sourceStatus` to `TimeEntry` in `register.d/hr-timesheet.json` (enum, English
      title and description, default `active`), schema version 0.5.0, l10n en and nl.
      Verify: `npm run check:l10n` and `RegisterParityTest` pass.
- [x] 1.2 Let an update that changes only `sourceStatus` pass a locked parent unstamped
      (`TimeEntrySourceMark`). Verify: `TimeEntryStampListenerTest::testOnlyTheSourceMarkPassesALockedParent`
      (mark passes, unmark passes, mark plus an hours change refused, re-save refused).

## 2. Close

- [x] 2.1 Once merged, integriq builds the TimeEntry half of its reconcile against the field
      (integriq main: flow `tempo-reconcile`, mapping `tempo-time-entry-held`).
- [x] 2.2 Archive the change into `openspec/specs/time-entry-capture/spec.md`.
