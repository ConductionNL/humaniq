## ADDED Requirements

### Requirement: An importer SHALL mark an entry whose source record is gone (REQ-TEC-012)

A TimeEntry SHALL carry `sourceStatus`, `active` by default or `removed-in-tempo` when the Tempo
worklog it was imported from has been deleted. The system SHALL accept an update that changes
nothing but `sourceStatus`, also when the parent Timesheet is submitted or approved, and SHALL
leave the entry's other values unstamped. Any other change to an entry of a locked timesheet
SHALL still be refused (REQ-TEC-005). An entry SHALL never be deleted because its source record
is gone.

#### Scenario: A deleted Tempo worklog marks its approved entry

@e2e exclude Server-side pre-save guard written by an importer; no UI. Verified by TimeEntryStampListenerTest::testOnlyTheSourceMarkPassesALockedParent.
- **GIVEN** an imported entry on an approved Timesheet
- **WHEN** the importer updates it with only `sourceStatus` `removed-in-tempo`
- **THEN** the write is saved and the entry's hours and approval are unchanged

#### Scenario: The mark cannot carry an edit

@e2e exclude Server-side pre-save guard; no UI. Verified by TimeEntryStampListenerTest::testOnlyTheSourceMarkPassesALockedParent.
- **GIVEN** an entry on an approved Timesheet
- **WHEN** an update sets `sourceStatus` and also changes its end time
- **THEN** the write is refused and the entry is unchanged
