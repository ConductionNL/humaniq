# humaniq-timesheet-approval Specification

## Purpose
TBD - created by archiving change humaniq-timesheet-approval. Update Purpose after archive.

## Requirements

### Requirement: Timesheet object with declarative approval lifecycle

The system SHALL model the period aggregate as a `Timesheet` object ("urenstaat") in the
OpenRegister `hrmq` register, whose approval workflow is governed by a declarative
`x-openregister-lifecycle` state machine on its `status` field (initial `draft`), with
transitions `submit` (draft/rejected → submitted), `approve` (submitted → approved), `reject`
(submitted → rejected) and `reopen` (approved → draft) — unchanged. The object SHALL carry at
least `employeeId`, `period`, `hours`, `entryCount`, `status`, `submittedAt`, `approvedBy`,
`approvedAt`, and `rejectionReason`. The lifecycle MUST be expressed declaratively in the
register fragment — not in bespoke PHP transition code. Additionally: `hours` and `entryCount`
are server-maintained aggregates of the timesheet's TimeEntry bookings (time-entry-capture
REQ-TEC-004), the `submit` transition SHALL declare
`requires: OCA\Humaniq\Lifecycle\TimesheetNotEmptyGuard` (an empty timesheet cannot be submitted),
and `submittedAt`/`approvedBy`/`approvedAt`/`rejectionReason` are lifecycle-stamped process
fields per the process-field requirement below — never hand-entered data.

#### Scenario: Employee submits a draft timesheet
@e2e exclude covered by tests/Unit/Settings/TimesheetApprovalDeclarationTest.php::testADraftSubmitsBehindTheNotEmptyGuard and tests/Unit/Listener/TimesheetProcessStampListenerTest.php::testSubmitEdgeStampsSubmittedAt (phpunit): a lifecycle declaration and its stamping listener, asserted without a browser

- GIVEN a `Timesheet` in state `draft` with at least one booking (`entryCount` ≥ 1)
- WHEN the employee applies the `submit` transition
- THEN the timesheet MUST move to state `submitted`
- AND `submittedAt` MUST record the submission timestamp, stamped by the lifecycle machinery on
  the carrying write — not supplied by the client

#### Scenario: A rejected timesheet can be corrected and re-submitted
@e2e exclude covered by tests/Unit/Settings/TimesheetApprovalDeclarationTest.php::testARejectedTimesheetResubmitsThroughSubmit (phpunit): a lifecycle declaration, asserted without a browser

- GIVEN a `Timesheet` in state `rejected`
- WHEN the employee corrects its bookings and applies the `submit` transition
- THEN the timesheet MUST move to state `submitted`
- AND the previous `approvedBy`/`approvedAt`/`rejectionReason` MUST be cleared by the stamping

#### Scenario: An invalid transition is refused
@e2e exclude covered by tests/Unit/Settings/TimesheetApprovalDeclarationTest.php::testApproveIsOnlyReachableFromSubmitted (phpunit): a lifecycle declaration, asserted without a browser

- GIVEN a `Timesheet` in state `draft`
- WHEN the `approve` transition is attempted (which requires state `submitted`)
- THEN the lifecycle MUST refuse the transition and leave the state unchanged


### Requirement: Separation of duties on approval

The system SHALL prevent an employee from approving or rejecting their own timesheet. The
`approve` and `reject` transitions SHALL each declare `requires:
OCA\Humaniq\Lifecycle\NoSelfApprovalGuard`, an OpenRegister `LifecycleGuardInterface` that denies the
transition when the acting user equals the timesheet's `employeeId`. The guard MUST fail closed:
when the acting user or the claiming employee cannot be identified, the transition is denied.

**Feature tier**: MVP

#### Scenario: A manager approves another employee's timesheet
@e2e exclude covered by tests/Unit/Settings/TimesheetApprovalDeclarationTest.php::testApproveAndRejectRequireTheNoSelfApprovalGuard and tests/Unit/Listener/TimesheetProcessStampListenerTest.php::testApproveEdgeStampsActingUser (phpunit): a lifecycle declaration and its stamping listener, asserted without a browser

- GIVEN a `Timesheet` in state `submitted` whose `employeeId` is employee A
- WHEN a different user (manager B) applies the `approve` transition
- THEN the guard MUST allow the transition
- AND the timesheet MUST move to state `approved` with `approvedBy` = B and `approvedAt` set

@e2e exclude partly covered by tests/Unit/Lifecycle/NoSelfApprovalGuardTest.php::testAllowsAnotherUserToApprove (phpunit): the guard allows a different user to approve; that the timesheet then holds `approvedBy` and `approvedAt` is written by OpenRegister's transition and is not asserted here

#### Scenario: An employee cannot approve their own timesheet

- GIVEN a `Timesheet` in state `submitted` whose `employeeId` is employee A
- WHEN employee A applies the `approve` (or `reject`) transition
- THEN the guard MUST deny the transition with a separation-of-duties message
- AND the timesheet MUST remain in state `submitted`

@e2e exclude covered by tests/Unit/Lifecycle/NoSelfApprovalGuardTest.php::testDeniesWhenTheClaimantsAccountIsTheActingUser, tests/Unit/Lifecycle/NoSelfApprovalGuardTest.php::testDeniesSelfRejectionToo and tests/Unit/Settings/TimesheetApprovalDeclarationTest.php::testApproveAndRejectRequireTheNoSelfApprovalGuard (phpunit): a lifecycle or manifest declaration and its guard, asserted without a browser

#### Scenario: The actor cannot be identified

- GIVEN a transition is attempted with no resolvable acting user
- WHEN the guard runs
- THEN it MUST deny the transition (fail closed)

@e2e exclude covered by tests/Unit/Lifecycle/NoSelfApprovalGuardTest.php::testDeniesAnAnonymousCaller (phpunit): a lifecycle or manifest declaration and its guard, asserted without a browser

### Requirement: Declarative timesheet pages

The system SHALL surface the hours process through declarative manifest pages rendered
generically by the `@conduction/nextcloud-vue` library — NOT bespoke Vue components — authored
as manifest fragments (`src/manifest.d/`). The page set SHALL comprise: `MijnUren`
(`/mijn/uren`, TimeEntry booking, Add enabled), `MijnUrenstaten` (`/mijn/urenstaten`,
read-only own Timesheets), `TimeEntries` (`/time-entries`, HR booking index),
`TimeEntryDetail` (`/time-entries/:id`), `Timesheets` (`/timesheets`, HR aggregate index with
Add disabled — timesheets are server-created), `TimesheetApproval` (`/timesheets/approval`,
default filter `status == submitted`), `TeamUrengoedkeuring` (`/timesheets/team-approval`,
additionally `managerUserId: @me`), and `TimesheetDetail` (`/timesheets/:id`, carrying the
lifecycle actions, the read-only process panels and the bookings list). Every page that offers a
create or edit form SHALL declare an explicit `config.includeFields` allowlist (with
`fieldOverrides` as needed) so the form shows exactly the process-relevant fields; no hours form
may rely on the schema's full property set. Humaniq SHALL appear in the Nextcloud app menu via an
`<navigations>` entry routing to the SPA shell. The exact per-page configs are fixed by this
change's design.md Decision 8.

**Feature tier**: MVP

#### Scenario: The approval queue lists pending timesheets
@e2e exclude covered by tests/Unit/Settings/TimesheetApprovalDeclarationTest.php::testTheApprovalQueueListsSubmittedTimesheetsReadOnly (phpunit): a manifest declaration, asserted without a browser

- GIVEN submitted, approved and rejected timesheets exist in the `hrmq` register
- WHEN a manager opens the "Urengoedkeuring" (TimesheetApproval) page
- THEN the page MUST default its filter to `status == submitted`
- AND MUST render the list generically from the `Timesheet` schema without a bespoke component
- AND opening a row MUST land on `TimesheetDetail`, where the allowed transitions render as
  lifecycle actions


#### Scenario: Humaniq is reachable from the app menu

- GIVEN humaniq is installed and enabled
- WHEN the user opens the Nextcloud app menu
- THEN Humaniq MUST appear and open its SPA shell at the timesheets list

#### Scenario: The booking form is an allowlist

- GIVEN the `MijnUren` page
- WHEN the employee opens the create dialog
- THEN the form MUST show exactly `startedAt`, `endedAt`, `breakMinutes`, `description`,
  `activityCode`, `projectId`, `billable` (`activityCode` books non-project time,
  time-non-project-activities 1.3)
- AND MUST NOT show `status`, `submittedAt`, `approvedBy`, `approvedAt`, `rejectionReason`,
  `employeeId`, `userId`, `managerUserId`, `administrationId`, `costCenter`, `hours` or
  `allocationKey`

@e2e exclude covered by tests/Unit/Settings/TimesheetApprovalDeclarationTest.php::testTheBookingFormIsAnAllowlist (phpunit): a lifecycle or manifest declaration and its guard, asserted without a browser

### Requirement: Process fields are server-stamped and inert to client input

`status`, `submittedAt`, `approvedBy`, `approvedAt` and `rejectionReason` SHALL never appear on
any create or edit form, and SHALL be inert to client input on every write path (UI form, direct
API): a write that supplies them without the corresponding lifecycle edge SHALL have those
values replaced by the stored values before persistence. On the lifecycle edges the system SHALL
stamp them on the carrying write: `submit` stamps `submittedAt` and clears the approval fields;
`approve` and `reject` stamp `approvedBy` (the acting session user) and `approvedAt`; `reopen`
clears all four. The stamping SHALL complete within the same persisted write that changes
`status`, so post-save consumers (including the approved-time-entry event) observe stamped
provenance. On CREATE the object SHALL always start at `status: "draft"` with all process fields
empty, whatever the client sent.

#### Scenario: Hand-writing an approval does not approve anything

@e2e exclude API-tamper path has no UI surface; verified by the TimesheetProcessStampListener unit tests (client-supplied approvedBy with no status edge is restored to the stored value)
- **GIVEN** a Timesheet in state `submitted`
- **WHEN** a client writes the object with `approvedBy: "attacker"` and `approvedAt` set but
  `status` unchanged
- **THEN** the persisted object carries the stored (empty) approval fields — the input is inert

#### Scenario: Approving stamps provenance on the carrying write
@e2e exclude covered by tests/Unit/Listener/TimesheetProcessStampListenerTest.php::testApproveEdgeStampsActingUser (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** a submitted Timesheet of another employee
- **WHEN** a manager applies the `approve` transition from `TimesheetDetail`
- **THEN** the timesheet renders `approved` with `approvedBy` = the manager's uid and
  `approvedAt` set — with no separate follow-up write

### Requirement: Rejection reason is captured when the approver rejects

The `reject` transition SHALL capture a `rejectionReason` from the approver at rejection time,
never via the object's edit form. The Timesheet schema SHALL declare the reason as a required
transition input (`x-openregister-lifecycle.transitions.reject.inputs`), `TimesheetDetail`'s
Reject action SHALL declare the same input so the page prompts for it before posting the
transition, and OpenRegister SHALL refuse a reject without it. The reject-edge stamping accepts
`rejectionReason` as the single allowlisted client-supplied process value.

#### Scenario: Rejecting prompts for and records the reason

- **GIVEN** a submitted Timesheet and a manager on `TimesheetDetail`
- **WHEN** the manager chooses Reject and enters "Uren komen niet overeen met aanwezigheid"
- **THEN** the timesheet moves to `rejected` with that `rejectionReason` persisted on the
  carrying write
- **AND** the employee sees the reason on their read-only Goedkeuring panel

#### Scenario: A reject without a reason is refused
@e2e exclude an API path with no screen of its own; the page cannot send it because the dialog requires the field

- **GIVEN** a submitted Timesheet
- **WHEN** a client posts the `reject` transition without a `rejectionReason`
- **THEN** OpenRegister refuses it and the timesheet stays `submitted`

#### Scenario: The reason cannot ride any other write

@e2e exclude API-tamper path has no UI surface; verified by the stamping listener unit tests
- **WHEN** a client supplies `rejectionReason` on a write that is not a submitted→rejected edge
- **THEN** the supplied value is discarded and the stored value persists

### Requirement: An empty timesheet SHALL NOT be submitted

The `submit` transition SHALL be refused for a timesheet with no bookings (`entryCount` 0). The
refusal SHALL say that the timesheet has no hours.

Rows: `tim-timesheet-not-empty` (humaniq matrix).

#### Scenario: An employee submits a timesheet with no bookings

@e2e exclude Guard with no journey of its own beyond the hours-process suite; verified by TimesheetNotEmptyGuardTest.
- **GIVEN** a `Timesheet` in state `draft` with `entryCount` 0
- **WHEN** the employee applies the `submit` transition
- **THEN** the transition is refused, the state stays `draft` and the refusal names the missing hours

### Requirement: An approved timesheet SHALL be reopenable until payroll has used it

The `reopen` transition SHALL move an approved timesheet back to `draft` and clear its approval
fields. It SHALL be refused once a payroll run that is approved or later has paid hours from the
timesheet.

Rows: `tim-reopen` (humaniq matrix).

#### Scenario: HR reopens an approved timesheet for a correction

@e2e exclude Lifecycle guard; verified by TimesheetReopenGuardTest (reopen allowed before payroll used the hours).
- **GIVEN** an approved timesheet that no payroll run has used
- **WHEN** HR applies `reopen`
- **THEN** the timesheet is `draft`, its entries are editable and `approvedBy` and `approvedAt` are empty

#### Scenario: Payroll already paid the hours

@e2e exclude Needs a payroll run that paid the timesheet; verified by TimesheetReopenGuardTest (reopen refused once paid).
- **GIVEN** an approved timesheet whose hours an approved payroll run has paid
- **WHEN** HR applies `reopen`
- **THEN** the transition is refused and the refusal names the payroll run
