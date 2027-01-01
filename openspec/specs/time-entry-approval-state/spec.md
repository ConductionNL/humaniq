# time-entry-approval-state Specification

## Purpose
Shillinq bills approved, billable hours to a customer. Its open change `sales-time-and-expense-billing` (ConductionNL/shillinq, from shillinq matrix rows on invoicing time and expenses) reads hours through one interface, `BillableHoursSource::unbilled(projectId, from, to)`, returning "approved, billable hours for a project", each with person, date, hours and description. Hours are humaniq's under hydra ADR-107 decision 6, so shillinq's `hours-to-humaniq` supplies that read. The cross-project line of `sales-time-and-expense-billing`, verbatim:

## Requirements

### Requirement: A time entry SHALL carry the approval state of its timesheet (REQ-TAS-001)

Every `TimeEntry` SHALL carry `approvalState`, equal to its timesheet's
status, and `approvedAt` when that status is `approved`. humaniq SHALL stamp
both on the entry's own write and on every status edge of its timesheet, and
SHALL ignore any client value for either.

Requested by shillinq `sales-time-and-expense-billing` through
`hours-to-humaniq`.

#### Scenario: Approving a timesheet approves its entries
- **GIVEN** employee Visser's submitted timesheet for 2026-09 with three entries
- **WHEN** her manager approves the timesheet in humaniq
- **THEN** all three entries carry `approvalState: approved` and the approval time

@e2e exclude covered by tests/Unit/Listener/TimesheetEntryStateListenerTest.php::testEveryStatusEdgeReachesTheEntries (phpunit): the approve edge sets every entry to approved with the approval time

#### Scenario: Reopening takes the approval back
- **GIVEN** the same approved timesheet
- **WHEN** HR reopens it for a correction
- **THEN** its entries carry `approvalState: draft` and no approval time

@e2e exclude covered by tests/Unit/Listener/TimesheetEntryStateListenerTest.php::testEveryStatusEdgeReachesTheEntries (phpunit): the reopen edge sets every entry to draft with no approval time

#### Scenario: A client cannot approve its own entry
- **GIVEN** an employee booking hours on a draft timesheet
- **WHEN** the booking is sent with `approvalState: approved`
- **THEN** the saved entry carries `approvalState: draft`

@e2e exclude covered by tests/Unit/Listener/TimeEntryStampListenerTest.php::testAClientCannotApproveItsOwnEntry (phpunit): the saved entry carries draft and no approval time

### Requirement: Approved billable hours SHALL be readable per project and period in one query (REQ-TAS-002)

A caller with read access to time entries SHALL be able to list the entries of
one project in a date range that are billable and approved by filtering
`TimeEntry` on `projectId`, `date`, `billable` and `approvalState`.

#### Scenario: Shillinq lists the hours to invoice
@e2e tests/e2e/spec-coverage/time-entry-approval-state.spec.ts
- **GIVEN** approved entries of 8 and 4.5 billable hours and 2 non-billable hours on project "Renovatie Kade 12" in September 2026
- **WHEN** shillinq's hours source asks for the approved billable hours of that project for September
- **THEN** it receives the two billable entries, 12.5 hours, with person, date and description
- @e2e tests/e2e/spec-coverage/time-entry-approval-state.spec.ts
