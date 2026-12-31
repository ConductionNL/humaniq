# Tasks: time-entry-request-upsert

## 1. Event

- [x] 1.1 Accept an optional `id` (UUID) and `sourceStatus` on `TimeEntryRequestedEvent`; refuse
      other shapes with `invalid-request`. Verify:
      `TimeEntryRequestServiceTest::testAHandTypedEntryAndBadShapesAreRefused`.
- [x] 1.2 With `id`: create under it when new, update the merged fields when they differ, answer
      unchanged otherwise; refuse an entry not booked by an app. Verify:
      `TimeEntryRequestServiceTest::testANewIdCreatesTheEntryUnderIt`,
      `testAKnownIdIsUpdatedOnlyWhenItChanged`, `testAHandTypedEntryAndBadShapesAreRefused`.

- [x] 1.3 Accept `employeeId` (system or HR callers only), `billable`, `projectId`, `allocationKey`;
      keep four decimals of hours (REQ-TEC-015). Verify:
      `TimeEntryRequestServiceTest::testASyncNamesTheEmployeeAndTheDetails`.

- [x] 1.4 A request with only `id` and `sourceStatus` marks the stored entry (REQ-TEC-016). Verify:
      `TimeEntryRequestServiceTest::testAnIdAloneMarksTheEntry`.

## 2. Close

- [ ] 2.1 integriq books Tempo worklogs through the event (lane integriq-jira-tempo-sync-1220).
- [x] 2.2 Archive the change into `openspec/specs/time-entry-capture/spec.md`.
