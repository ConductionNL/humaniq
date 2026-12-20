## ADDED Requirements

### Requirement: A sibling app MAY name the id of its entry to keep it in step (REQ-TEC-013)

A `TimeEntryRequestedEvent` request MAY carry an `id` (a UUID) and a `sourceStatus`. With an `id`, humaniq SHALL skip the lookup by host object, SHALL create the entry under that id when it is new, SHALL update it with the request's fields over the stored ones when they differ, and SHALL otherwise answer `created: false, updated: false` without saving. An update SHALL go through the ordinary save, so a locked timesheet refuses it unless only `sourceStatus` changes (REQ-TEC-012).

#### Scenario: A synced worklog is created, then left alone

@e2e exclude Server-side typed event between apps; no UI. Verified by TimeEntryRequestServiceTest::testANewIdCreatesTheEntryUnderIt and testAKnownIdIsUpdatedOnlyWhenItChanged.
- **GIVEN** no entry with id `5b0c1f7e-...`
- **WHEN** integriq dispatches the event with that id for 2.5 hours, and then again unchanged
- **THEN** the first answer is `created: true` with the entry under that id
- **AND** the second answer is `created: false, updated: false` and nothing is saved

#### Scenario: A changed worklog updates its entry

@e2e exclude Server-side typed event; verified by TimeEntryRequestServiceTest::testAKnownIdIsUpdatedOnlyWhenItChanged.
- **GIVEN** an entry with origin `migration` under a known id, booked at 2.5 hours
- **WHEN** the event names that id with 3 hours
- **THEN** humaniq saves the entry with 3 hours and keeps its other stored fields
- **AND** answers `updated: true`

### Requirement: Only an entry an app booked can be kept in step by its id (REQ-TEC-014)

Humaniq SHALL refuse with `not-allowed` a request whose `id` names an entry with an origin other than `import` or `migration`, and with `invalid-request` an `id` that is not a UUID or a `sourceStatus` other than `active` or `removed-in-tempo`. A request without an `id` SHALL be handled as REQ-TEC-010 describes.

#### Scenario: An entry typed by hand is not taken over

@e2e exclude Server-side typed event; verified by TimeEntryRequestServiceTest::testAHandTypedEntryAndBadShapesAreRefused.
- **GIVEN** an entry with origin `manual`
- **WHEN** the event names its id
- **THEN** humaniq refuses with `not-allowed` and saves nothing

### Requirement: A background sync MAY name the Employee and the booking details (REQ-TEC-015)

A request MAY carry `employeeId` (a UUID) instead of `user`, and `billable` (a boolean), `projectId` and `allocationKey`. Humaniq SHALL accept `employeeId` only from a call without a signed-in user or from HR, SHALL then not look the Employee up by user, and SHALL store the details on the entry. Hours SHALL keep up to four decimals, so an entry synced again from its source compares equal to the historic load.

#### Scenario: A Tempo worklog is booked for a known Employee

@e2e exclude Server-side typed event; verified by TimeEntryRequestServiceTest::testASyncNamesTheEmployeeAndTheDetails.
- **GIVEN** a background job without a signed-in user
- **WHEN** it dispatches the event with `employeeId`, `billable` false, `projectId`, `allocationKey` and 1.3333 hours
- **THEN** humaniq saves the entry for that Employee with those details and 1.3333 hours
- **AND** the same request from a signed-in user who is not HR is refused with `not-allowed`

### Requirement: A sync MAY mark an entry by its id alone (REQ-TEC-016)

A request with only `id` and `sourceStatus` (no `date`, no `hours`) SHALL set that source status on the stored entry and change nothing else, so the mark passes a locked timesheet (REQ-TEC-012). Humaniq SHALL accept it only from a call without a signed-in user or from HR, and SHALL refuse with `not-allowed` an id with no entry an app booked.

#### Scenario: A deleted Tempo worklog is marked through the command

@e2e exclude Server-side typed event; verified by TimeEntryRequestServiceTest::testAnIdAloneMarksTheEntry.
- **GIVEN** an entry with origin `migration` under a known id
- **WHEN** integriq dispatches the event with that id and `sourceStatus` `removed-in-tempo`
- **THEN** humaniq saves the stored fields with only `sourceStatus` changed and answers `updated: true`
- **AND** the same mark again saves nothing, and an unknown id is refused with `not-allowed`
