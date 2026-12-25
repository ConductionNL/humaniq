## ADDED Requirements

### Requirement: An importer SHALL record the source record of an entry once (REQ-TEC-013)

A TimeEntry SHALL carry an optional `sourceRef`, the identifier of the record it was imported
from in its source system. The system SHALL accept an update that changes nothing but filling an
empty `sourceRef` (optionally together with the REQ-TEC-012 source mark), also when the parent
Timesheet is submitted or approved, and SHALL leave the entry's other values unstamped. An update
that replaces a stored `sourceRef` with another value, or fills it together with any other change,
SHALL on a locked timesheet still be refused (REQ-TEC-005).

#### Scenario: The sync backfills the reference of an approved entry

@e2e exclude Server-side pre-save guard written by an importer; no UI. Verified by TimeEntrySourceMarkTest::testFillingAnEmptySourceRefStandsAside.
- **GIVEN** an imported entry without `sourceRef` on an approved Timesheet
- **WHEN** the importer updates it with the same values plus `sourceRef`
- **THEN** the write is saved and the entry's hours and approval are unchanged

#### Scenario: A stored reference cannot be replaced through the exception

@e2e exclude Server-side pre-save guard; no UI. Verified by TimeEntrySourceMarkTest::testReplacingASourceRefDoesNotStandAside.
- **GIVEN** an entry with `sourceRef` `4711` on an approved Timesheet
- **WHEN** an update sets `sourceRef` to `4712`
- **THEN** the write is refused and the entry is unchanged
