## ADDED Requirements

### Requirement: A time entry SHALL follow its employee and month to the right timesheet (REQ-TEC-020)

On every create and update the system SHALL book a TimeEntry into a timesheet of the entry's
employee for the month of the entry's day. An update that changes the employee or moves the day
into another month, and names no other timesheet, SHALL move the entry to that employee's draft
or rejected timesheet for the month, creating a draft one when none exists. The day of a clocked
entry SHALL be its start in the instance's default time zone; a booking without start and end
SHALL keep the date it was booked on. A move SHALL be refused when the stored or the target
timesheet is submitted or approved (REQ-TEC-005), for imported entries too. Both timesheets'
totals SHALL be recomputed (REQ-TEC-004).

#### Scenario: An employee change moves the entry

@e2e exclude Server-side pre-save stamp; no UI. Verified by TimeEntryStampListenerTest::testAnUpdateThatChangesTheEmployeeMovesTheEntry and testAnEmployeeChangeCreatesTheTargetTimesheetWhenMissing.
- **GIVEN** an entry in a draft timesheet of employee A
- **WHEN** an update names employee B and no `timesheetId`
- **THEN** the entry is in B's draft or rejected timesheet for its month, created when missing

#### Scenario: A month change moves the entry

@e2e exclude Server-side pre-save stamp; no UI. Verified by TimeEntryStampListenerTest::testAnUpdateThatChangesTheMonthMovesTheEntry.
- **GIVEN** an entry in the May timesheet
- **WHEN** an update moves its start into June
- **THEN** the entry is in the June timesheet, and an update within May leaves it in place

#### Scenario: A locked timesheet refuses the move

@e2e exclude Server-side pre-save guard; no UI. Verified by TimeEntryStampListenerTest::testALockedStoredTimesheetRefusesTheMove and testAMonthChangeIntoALockedPeriodIsRefused.
- **GIVEN** an imported entry in an approved timesheet, or a target month whose only timesheet is submitted
- **WHEN** an update changes its employee or month
- **THEN** the write is refused and no second timesheet is created for that month

#### Scenario: A booking after local midnight is on the local day

@e2e exclude Server-side pre-save stamp; no UI. Verified by TimeEntryStampListenerTest::testAClockedEntryAfterLocalMidnightIsStampedWithTheLocalDay and testADayBookingKeepsItsDateInAnyTimeZone.
- **GIVEN** an instance in Europe/Amsterdam
- **WHEN** a clocked entry starts at 2026-11-30T23:30Z
- **THEN** its `date` is 2026-12-01 and it is in the December timesheet
