---
capability: time-entry-capture
status: done
built_by: openspec/changes/archive/2026-07-14-time-entry-capture
---

# time-entry-capture Specification

**Status**: done
**Scope**: humaniq
**OpenSpec changes**:
- [time-entry-capture](../../changes/archive/2026-07-14-time-entry-capture/) _(archived 2026-07-14)_ — verify-first: humaniq already owned time-entry capture + the submit→approve lifecycle (the `Timesheet` schema, its `x-openregister-lifecycle`, and `NoSelfApprovalGuard`); this change added the missing hand-off — a `nl.conduction.hrmq.timeentry.approved` CloudEvent emitted on the approval edge via OpenRegister's `WebhookService` so a finance app (shillinq) can consume approved hours for invoice-from-time / WBSO.
- [hrmq-hours-process-redesign](../../changes/archive/2026-08-22-hrmq-hours-process-redesign/) _(archived 2026-08-22, merged as humaniq#128)_ — splits capture into the `TimeEntry` booking and the `Timesheet` period aggregate (the lifecycle lives on the aggregate alone), derives `hours` server-side, recomputes the timesheet aggregates from the entries, freezes entries once their timesheet leaves `draft`/`rejected`, and fixes the empty approval provenance the transition-endpoint path used to emit — the CloudEvent envelope and its `data` keys are unchanged (kind: code+config)
- [matrix-rows-without-a-requirement](../../changes/archive/2026-11-21-matrix-rows-without-a-requirement/) _(archived 2026-11-21)_ — adds the requirements above that the HR matrix rows named without one

## Purpose

Home the fleet's timesheet / hours-capture surface in humaniq (HR's domain) and emit
an approved-time-entry event a finance app consumes — so shillinq's hours-consumers
(WBSO export, urencriterium, invoice-from-time) have a real source, closing the
dangling `bookkeeping-time-tracking` dependency declared by `zzp-urencriterium-tracker`.
Capture and the submit→approve lifecycle already existed at HEAD; the approval
**event** was the gap this capability fills. The shillinq consume side
(projecting the event onto invoice-from-time / WBSO) is a named, separate shillinq
follow-up and is not part of this capability.

## Requirements

### Requirement: humaniq captures time entries under a submit→approve lifecycle (REQ-TEC-001)

humaniq SHALL capture worked time at two granularities with English schema names (Dutch only via
l10n labels): an individual booking is a **`TimeEntry`** (NL "urenregistratie") carrying a `date`,
optional `startedAt`/`endedAt` timestamps, an optional `breakMinutes`, an `hours` value, a
`description`, an optional `projectId` and a `billable` flag; the per-employee, per-period
aggregate is the **`Timesheet`** (NL "urenstaat"), which keeps `period` and alone carries the
declarative `x-openregister-lifecycle` submit → approve/reject → reopen state machine on
`status`. A `TimeEntry` never has its own lifecycle.

A `TimeEntry` SHALL be recorded in one of exactly two shapes, and SHALL be refused when it is
neither:

- **Clocked.** `startedAt` and `endedAt` are both present. `hours` SHALL be derived server-side
  from `(endedAt − startedAt − breakMinutes)`; a booking whose end does not lie after its start,
  or whose break equals or exceeds the span, SHALL be refused with a structured error. This is
  unchanged.
- **Booked to a day.** Neither `startedAt` nor `endedAt` is present. A valid `date` and a
  positive `hours` SHALL both be required, and an `hours` above 24 SHALL be refused: on a single
  day that is a data error rather than a long shift, and accepting it would corrupt the timesheet
  total it feeds.

`startedAt`/`endedAt` were required and are no longer. The other two apps in the fleet that
record time — pipelinq and planninq — capture a duration booked to a day and no clock times at
all, so an owner that required them could only have taken their bookings by fabricating a start
and an end that nobody measured.

The either/or SHALL be enforced server-side rather than by the schema's `required`, which cannot
express it.

`date` SHALL be stamped on every write from the booking's reference day, so a clocked entry
written before the field existed gains one on its next write rather than needing a data
migration, and both shapes answer "which day?" identically for the timesheet grain and the
cost-centre lookup.

#### Scenario: A worker logs and submits hours for approval
@e2e exclude covered by tests/Unit/Listener/TimeEntryStampListenerTest.php::testSelfServiceCreateStampsEverything (09:00 to 17:30 with a 30 minute break stamps 8.00 hours, the day and a draft timesheet) (phpunit): a server-side rule asserted on the listener or guard, no browser needed

- **GIVEN** an employee with a linked Nextcloud account
- **WHEN** they book a TimeEntry with `startedAt` 2026-05-04T09:00Z, `endedAt` 2026-05-04T17:30Z
  and `breakMinutes` 30
- **THEN** the entry persists with a server-derived `hours` of 8.00 and a stamped `date` of
  2026-05-04

#### Scenario: A manager may not approve their own hours
@e2e exclude covered by tests/Unit/Lifecycle/NoSelfApprovalGuardTest.php::testDeniesWhenTheClaimantsAccountIsTheActingUser and tests/Unit/Settings/TimesheetApprovalDeclarationTest.php::testApproveAndRejectRequireTheNoSelfApprovalGuard (phpunit): a server-side rule asserted on the listener or guard, no browser needed

- **GIVEN** a submitted Timesheet whose `employeeId` resolves to the acting user
- **WHEN** the acting user attempts the `approve` transition
- **THEN** `NoSelfApprovalGuard` denies the transition (unchanged from the pre-redesign
  contract)

#### Scenario: An impossible time span is refused
@e2e exclude covered by tests/Unit/Listener/TimeEntryStampListenerTest.php::testImpossibleSpansAreRefused (an end before the start and a break longer than the span are both stopped) (phpunit): a server-side rule asserted on the listener or guard, no browser needed

- **WHEN** a TimeEntry is written whose `endedAt` is not after its `startedAt`
- **THEN** the write is refused with a structured 422 and no object is persisted

#### Scenario: A duration is booked to a day
@e2e exclude covered by TimeEntryStampListenerTest::testADayBookingIsAcceptedWithoutClockTimes (phpunit)

- **GIVEN** an employee with a linked Nextcloud account
- **WHEN** they book a TimeEntry with `date` 2026-05-04 and `hours` 6.5, and no clock times
- **THEN** the entry persists with `hours` 6.5 and is filed on the 2026-05 timesheet

#### Scenario: An entry in neither shape is refused

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Listener/TimeEntryStampListenerTest.php (testAnEntryWithNeitherShapeIsRefused) (phpunit)

- **WHEN** a TimeEntry is written with no clock times and no date
- **THEN** it is refused with a structured error naming the missing date

#### Scenario: An impossible day booking is refused
@e2e exclude covered by TimeEntryStampListenerTest::testADayBookingWithImpossibleHoursIsRefused (no hours, 0, -3, 25: each refused naming its reason) (phpunit)

- **WHEN** a TimeEntry is booked to a day with no hours, with zero or negative hours, or with
  more than 24 hours
- **THEN** it is refused with a structured error naming that reason

### Requirement: Approving a timesheet emits the approved-time-entry CloudEvent (REQ-TEC-002)

When a `Timesheet` transitions **into** `approved` (old status not `approved`, new
status `approved`), humaniq SHALL emit exactly one `nl.conduction.hrmq.timeentry.approved`
CloudEvent through OpenRegister's `WebhookService`, dispatched fire-and-forget so a
missing consumer or an unavailable OpenRegister never fails the approval write. A
change that is not the approval edge — a non-approval transition, or a re-save of an
already-approved timesheet — SHALL NOT emit. A status change into `approved` on any
schema other than `Timesheet` SHALL NOT emit this event.

#### Scenario: A submitted→approved timesheet emits the event
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/TimeEntryEventServiceTest.php (testSubmittedToApprovedEmitsEvent) (phpunit)

- GIVEN a `Timesheet` at status `submitted`
- WHEN it transitions to `approved`
- THEN exactly one `nl.conduction.hrmq.timeentry.approved` CloudEvent is dispatched through OpenRegister's WebhookService

#### Scenario: An unapproved change emits nothing
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/TimeEntryEventServiceTest.php (testUnapprovedTransitionDoesNotEmit) (phpunit)

- GIVEN a `Timesheet` transitioning `draft → submitted`
- WHEN the change is saved
- THEN no `nl.conduction.hrmq.timeentry.approved` event is dispatched

#### Scenario: Re-saving an already-approved timesheet does not re-emit
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/TimeEntryEventServiceTest.php (testAlreadyApprovedDoesNotReEmit) (phpunit)

- GIVEN a `Timesheet` already at status `approved`
- WHEN it is saved again (still `approved`)
- THEN no event is dispatched (the emit is bound to the approval edge, idempotent)

#### Scenario: Approval on a non-Timesheet schema does not emit
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/TimeEntryEventServiceTest.php (testNonTimesheetSchemaDoesNotEmit) (phpunit)

- GIVEN a non-`Timesheet` object transitioning into a status `approved`
- WHEN the change is saved
- THEN no `nl.conduction.hrmq.timeentry.approved` event is dispatched

### Requirement: The event carries what a finance consumer needs (REQ-TEC-003)

The `nl.conduction.hrmq.timeentry.approved` CloudEvent envelope and `data` keys SHALL remain
byte-compatible with the pre-redesign contract (`timesheetId`, `employeeId`, `period`, `hours`,
`billable`, `projectId`, `costCenter`, `clientRef`, `description`, `approvedBy`, `approvedAt`) —
no key added, removed, or retyped. Under the entry/aggregate split their semantics SHALL be:
`hours` is the aggregate of the timesheet's entries; `projectId` and `costCenter` carry the
single shared value when every entry agrees and `''` otherwise (a value the contract has always
permitted); `billable` is true iff every entry is billable. `approvedBy` and `approvedAt` SHALL
be populated from the lifecycle stamping of the carrying write — the pre-redesign behaviour of
emitting empty provenance on the transition-endpoint path is a defect this change removes, not a
compatible behaviour to preserve. A consumer needing per-entry granularity reads the entries via
the register API using the `timesheetId` the event already carries; the event itself SHALL NOT
grow an entries array in this change.

#### Scenario: The payload exposes hours, project and billable

@e2e exclude Backend-only event contract; no UI surface — verified by PHPUnit against TimeEntryEventService, matching the capability's existing exclusion precedent
- **GIVEN** an approved Timesheet whose entries all name `projectId` "project-alpha" and are all
  billable, summing to 152 hours
- **WHEN** the approval edge emits the CloudEvent
- **THEN** `data.hours` is 152, `data.projectId` is "project-alpha", `data.billable` is true

#### Scenario: Heterogeneous entries yield empty allocation fields, not a guess

@e2e exclude Backend-only event contract; no UI surface — verified by PHPUnit
- **GIVEN** an approved Timesheet whose entries name two different projects
- **WHEN** the approval edge emits the CloudEvent
- **THEN** `data.projectId` is `''` and `data.hours` is still the exact aggregate
- **AND** no event key is added, removed or retyped relative to the pre-redesign envelope

#### Scenario: Approval provenance is populated on the sanctioned UI path

@e2e exclude Provenance rendering is asserted in the UI by hours-process.spec.ts journey (d); the emitted payload itself is backend-only and verified by PHPUnit
- **GIVEN** a manager approves a submitted Timesheet through the transition endpoint
- **WHEN** the approval edge emits the CloudEvent
- **THEN** `data.approvedBy` is the manager's uid and `data.approvedAt` is the stamped timestamp
  (neither empty)

#### Scenario: The envelope is a valid CloudEvents 1.0 shape
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/TimeEntryEventServiceTest.php (testBuildApprovedEventEnvelope) (phpunit)

- GIVEN any approved `Timesheet`
- WHEN the event is built
- THEN `specversion` is `1.0`, `type` is `nl.conduction.hrmq.timeentry.approved`, `datacontenttype` is `application/json`, and `time` is non-empty (falling back to the current UTC time when `approvedAt` is unset)

### Requirement: A time entry's parent timesheet aggregates its entries (REQ-TEC-004)

The system SHALL maintain `Timesheet.hours` and `Timesheet.entryCount` as server-recomputed
aggregates over the TimeEntry objects whose `timesheetId` references it, recomputed on every
TimeEntry create, update, delete and reparent (both the old and new parent). The denormalized
`projectId`/`costCenter`/`billable` aggregate semantics of REQ-TEC-003 SHALL be maintained by
the same recompute. Aggregation SHALL be recompute-from-truth (never increment), so a re-run
over unchanged entries is a no-op. The aggregates SHALL never be client-writable: client input
to them is inert and overwritten by the recompute.

#### Scenario: Booking updates the running total before submission
@e2e exclude covered by tests/Unit/Service/TimesheetAggregationServiceTest.php::testComputesHomogeneousAggregates (8 and 4.25 hours give 12.25 hours and 2 entries) and tests/Unit/Listener/TimesheetAggregateListenerTest.php::testCreateRecomputesTheParentValues (phpunit): a server-side rule asserted on the listener or guard, no browser needed

- **GIVEN** a draft Timesheet with one 8-hour entry
- **WHEN** the employee books a second 4-hour entry in the same period
- **THEN** the timesheet lists `hours` 12.00 and `entryCount` 2 without any submit having
  happened

#### Scenario: An empty timesheet cannot be submitted
@e2e exclude covered by tests/Unit/Lifecycle/TimesheetNotEmptyGuardTest.php::testDeniesEmptyTimesheet and tests/Unit/Settings/TimesheetApprovalDeclarationTest.php::testADraftSubmitsBehindTheNotEmptyGuard (phpunit): a server-side rule asserted on the listener or guard, no browser needed

- **GIVEN** a draft Timesheet whose entries have all been deleted (`entryCount` 0)
- **WHEN** the employee attempts the `submit` transition
- **THEN** the transition is refused with a message that there are no hours to submit
- **AND** the timesheet remains in `draft`


### Requirement: Entries of a submitted or approved timesheet are immutable (REQ-TEC-005)

The system SHALL refuse any create, update or delete of a TimeEntry whose parent Timesheet is
not in state `draft` or `rejected`, with a structured error naming the parent's state. The
`reopen` transition (unchanged) is the sanctioned route to correcting an approved timesheet.
humaniq's own migration and aggregation writes are exempt via an internal-writer marker that is
request-scoped, never global.

#### Scenario: A booking cannot be edited after submission
@e2e exclude covered by tests/Unit/Listener/TimeEntryStampListenerTest.php::testASubmittedBookingIsLockedUntilTheTimesheetIsReopened (phpunit): a server-side rule asserted on the listener or guard, no browser needed

- **GIVEN** a Timesheet in state `submitted` with an attached entry
- **WHEN** the employee attempts to edit that entry's hours
- **THEN** the write is refused and the entry is unchanged

#### Scenario: Reopening restores editability
@e2e exclude covered by TimeEntryStampListenerTest::testASubmittedBookingIsLockedUntilTheTimesheetIsReopened (phpunit)

- **GIVEN** an approved Timesheet
- **WHEN** the `reopen` transition returns it to `draft`
- **THEN** its entries accept edits again

### Requirement: TimeEntry declares the host object it was booked on (REQ-TEC-006)

The shipped register SHALL declare on `TimeEntry` the optional properties
`domainObjectType` (string, pattern `^[a-z0-9-]+:[a-zA-Z0-9-]+$`, the
`<app>:<schema>` literal) and `domainObjectRef` (string, uuid), both
indexed, with English titles and Dutch labels through l10n only. An entry
without them SHALL remain valid.

#### Scenario: A filter on the pair finds the case's entries

@e2e exclude register import has no browser surface; covered by tests/Unit/Settings/TimeEntryHostDeclarationTest.php::testThePairIsIndexedTogether (phpunit, on the merged register: one `x-openregister-indexes` entry over the pair, which OpenRegister turns into a composite index on the TimeEntry table) and ::testTheReferenceIsAUuidAndBothStayOptional

- **GIVEN** a fresh instance with the shipped register imported and two entries carrying `dossiq:case` and one case uuid
- **WHEN** `TimeEntry` is filtered on that `domainObjectType` and `domainObjectRef`
- **THEN** both entries are returned and the filter runs on the index

@e2e exclude partly covered by tests/Unit/Service/ObjectWeekHoursTest.php::testTheWeekIsSummedPerPersonMostHoursFirst (phpunit): the week service reads `TimeEntry` filtered on exactly `domainObjectType` and `domainObjectRef`, as the caller, and sums what comes back; the register declares no index on the pair, so that the filter runs on the index is not asserted

#### Scenario: A wrongly cased type is refused

- **GIVEN** a write with `domainObjectType = Dossiq:Case`
- **WHEN** OpenRegister validates it
- **THEN** the write is refused with a structured validation error

@e2e exclude register import and schema validation have no browser surface; covered by tests/Unit/Settings/TimeEntryHostDeclarationTest.php::testTheTypePatternAcceptsOnlyTheAppSchemaLiteral (phpunit, on the merged register: the declared pattern refuses `Dossiq:Case` and accepts `dossiq:case`). OpenRegister's own validator applies the pattern on write.

### Requirement: The booking surfaces carry the pair from the leaf (REQ-TEC-007)

The booking dialog and the timer SHALL accept `domainObjectType` and
`domainObjectRef` as seed values and write them on the entry unchanged. An
entry that carries them SHALL show them read-only. Humaniq's own timesheet
page SHALL NOT ask a worker to type them.

#### Scenario: Hours booked from a case carry the case

@e2e exclude no e2e drives the booking dialog on a case yet; covered by tests/js/hoursBooking.golden.test.mjs 'recordHours, ok' (node --test: CnHoursWidget books with domainObjectType dossiq:case and the case's id, then reloads the week so the leaf's total follows) and tests/Unit/Service/TimeEntryRequestServiceTest.php::testABookingIsSavedForTheUsersEmployee (phpunit: the pair is stored on the entry)

- **GIVEN** the `humaniq-hours` leaf opens the booking dialog on a case
- **WHEN** the worker saves two hours
- **THEN** the entry carries the case's `domainObjectType` and `domainObjectRef` and the leaf's total rises by two

e2e: `tests/e2e/hours-leaf.spec.ts`

### Requirement: The mock register cannot declare what the shipped one lacks (REQ-TEC-008)

A unit test SHALL assert that every property the mock register declares on
`TimeEntry` exists in the shipped register. The test SHALL run in the normal
PHPUnit suite.

#### Scenario: A property added only to the mock fails the suite

- **GIVEN** the mock register declares a `TimeEntry` property the shipped register does not
- **WHEN** PHPUnit runs
- **THEN** `RegisterParityTest` fails naming the property

@e2e exclude a unit-level guard on two JSON files; no UI

### Requirement: A billable booking SHALL carry the rate it is billed at (REQ-TEC-009)

A `TimeEntry` with `billable: true` SHALL carry an `hourlyRate` in integer cents, taken from the
project's rate when the entry is written and editable by the project manager. The approved-time
event SHALL carry the hours and the amount, hours times rate, per project.

Rows: `tim-billable-rates` (humaniq matrix).

#### Scenario: A billable booking takes the project's rate

@e2e exclude Needs planninq with a rated project; verified by TimeEntryBillableRateTest (rate stamp, merge into the stamp listener, event amount per project).
- **GIVEN** a project billed at 95 euros an hour
- **WHEN** an employee books 3 billable hours on it
- **THEN** the entry carries an `hourlyRate` of 9500 cents
- **AND** once its timesheet is approved, the event carries 3 hours and 285 euros for that project

#### Scenario: A non-billable booking has no rate

@e2e exclude Rate stamp rule; verified by TimeEntryBillableRateTest::testANonBillableBookingHasNoRate.
- **WHEN** an employee books hours with `billable: false`
- **THEN** the entry carries no `hourlyRate`

### Requirement: A sibling app SHALL book hours through a typed command, never into humaniq's register (REQ-TEC-010)

Hours live once, on humaniq's `TimeEntry`. An app that bills, plans or reports on hours (pipelinq's
billing lines, for one) SHALL book them by dispatching `OCA\Humaniq\Event\TimeEntryRequestedEvent`
with `user`, `date` (Y-m-d), `hours` (more than 0, at most 24), an optional `description`, the
object the hours were worked on (`domainObjectType` as `<app>:<schema>` and `domainObjectRef`,
both or neither) and an `origin` of `import` (default) or `migration`. Humaniq SHALL save the entry
through the same save as a booking typed by hand, so the stamping listener resolves the timesheet,
refuses a closed period and stamps the user and administration. Humaniq SHALL answer on the same
event with the stored entry and `created`, or refuse with a `code` (`invalid-request`,
`not-allowed`, `no-employee`, `refused`, `unavailable`) and a `reason`. A request whose object
already has an entry SHALL be answered with that entry and `created: false`, so a migration that
runs twice does not double the hours. A signed-in caller SHALL book only their own hours unless
they are HR; a call without a signed-in user (a background job or a repair step of the asking app)
is not narrowed, as TimeEntry's create rule already admits any authenticated writer.

Decision: FINISH-ORDER.md DECISIONS, 28 Nov 2026 (pipelinq billing-hours-live-in-humaniq,
option (a)): humaniq offers the write and read seams first.

#### Scenario: A billing line's hours are booked in humaniq

@e2e exclude Server-side typed event between apps; no UI. Verified by TimeEntryRequestServiceTest::testABookingIsSavedForTheUsersEmployee.
- **GIVEN** a user with an Employee record
- **WHEN** pipelinq dispatches TimeEntryRequestedEvent for 2.5 hours on 2026-11-20 on its
  `pipelinq:billingTimeEntry` line
- **THEN** humaniq saves a TimeEntry for that Employee with origin `import` and the line as host object
- **AND** the event's answer carries the stored entry and `created: true`

#### Scenario: Booking the same object twice keeps one entry

@e2e exclude Server-side typed event; verified by TimeEntryRequestServiceTest::testTheSameObjectIsBookedOnce.
- **GIVEN** the line already has its humaniq entry
- **WHEN** the migration asks again for that line
- **THEN** humaniq saves nothing and answers with the stored entry and `created: false`

#### Scenario: A booking humaniq cannot take is refused with a reason

@e2e exclude Server-side typed event; verified by TimeEntryRequestServiceTest refusal tests.
- **WHEN** the request names no user, an impossible day, 0 or more than 24 hours, a user without an
  Employee, or a period whose timesheet is approved
- **THEN** the event carries a refusal with its code and reason and no entry is saved
- **AND** a signed-in non-HR caller booking for another user is refused `not-allowed`

### Requirement: A sibling app SHALL read hours through a typed query (REQ-TEC-011)

An app that keeps only a reference to a humaniq `TimeEntry` SHALL read its `date`, `hours`,
`userId`, `employeeId`, `description`, `approvalState`, `domainObjectType` and `domainObjectRef`
by dispatching `OCA\Humaniq\Event\TimeEntriesRequestedEvent` with the ids. Humaniq SHALL answer
with `entries` keyed by id. An id that does not exist is absent. A signed-in caller who is not HR,
payroll or an administrator SHALL get only their own entries, TimeEntry's read rule; a call
without a signed-in user is not narrowed. An event nobody answered (`isHandled()` false) means
humaniq is not listening, which the asking app SHALL NOT read as zero hours.

#### Scenario: Billing reads the hours of its lines

@e2e exclude Server-side typed event; verified by TimeEntryRequestServiceTest::testARepairStepReadsEveryRequestedEntry.
- **GIVEN** three billing lines pointing at two humaniq entries and one removed entry
- **WHEN** pipelinq dispatches TimeEntriesRequestedEvent with the three ids
- **THEN** the answer carries the two entries with their hours and the removed id is absent

#### Scenario: An employee reads only their own entries

@e2e exclude Server-side typed event; verified by TimeEntryRequestServiceTest::testAnEmployeeReadsOnlyTheirOwnEntries.
- **GIVEN** a signed-in employee outside HR and payroll
- **WHEN** the query names their entry and a colleague's
- **THEN** only their own entry is answered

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

### Requirement: An importer SHALL record the source record of an entry once (REQ-TEC-017)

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

### Requirement: An importer SHALL record that the source refused a write of an entry (REQ-TEC-018)

A TimeEntry SHALL carry an optional `writeRefusal`, the reason the source system refused the last write of the entry to it. The system SHALL accept an update that changes nothing but `writeRefusal` (optionally together with the REQ-TEC-012 and REQ-TEC-017 marks), also when the parent Timesheet is submitted or approved, and SHALL leave the entry's other values unstamped.

#### Scenario: A refused write is marked on an approved entry

@e2e exclude Server-side pre-save guard written by an importer; no UI. Verified by TimeEntrySourceMarkTest::testWriteRefusalStandsAside.
- **GIVEN** an entry on an approved Timesheet
- **WHEN** the importer updates it with the same values plus `writeRefusal`
- **THEN** the write is saved and the entry's hours and approval are unchanged

### Requirement: A TimeEntry SHALL carry its WBSO tag (REQ-TEC-019)

A TimeEntry SHALL carry an optional boolean `wbso`, default `false`, that says whether the hours count as WBSO (research and development) work. The tag is stored with the hour, so a consuming app that checks a subsidy rule reads it from humaniq and keeps no copy.

#### Scenario: A new entry is not a WBSO hour

@e2e exclude Register declaration read by another app's guard; no UI. Verified by TimeEntryWbsoDeclarationTest.
- **GIVEN** a new TimeEntry saved without `wbso`
- **WHEN** it is read back
- **THEN** `wbso` is `false`

#### Scenario: An entry can be tagged WBSO

@e2e exclude Register declaration read by another app's guard; no UI. Verified by TimeEntryWbsoDeclarationTest.
- **GIVEN** a TimeEntry
- **WHEN** it is saved with `wbso` set to `true`
- **THEN** a consumer reading the entry sees `wbso` `true`
