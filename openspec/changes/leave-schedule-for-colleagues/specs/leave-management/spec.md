# leave-management Specification (delta)

## ADDED Requirements

### Requirement: A colleague's pending leave is not shown on the schedule (REQ-LVM-S04)

A reader who may not see a `LeaveRequest` in full SHALL be shown it on the department schedule only when it is approved, and then as unavailability only. A request that is still submitted SHALL NOT appear for that reader at all. A reader who may see the request in full, such as its owner, a manager or HR, SHALL still see it with its status and type.

#### Scenario: Pending requests
- **GIVEN** a colleague has a submitted request that is not yet approved
- **WHEN** an ordinary employee opens the schedule
- **THEN** it is not shown

#### Scenario: Approved leave of a colleague
- **GIVEN** a colleague of the same unit has approved leave
- **WHEN** an ordinary employee opens the schedule
- **THEN** the colleague and the dates are shown, without the leave type or the reason

@e2e exclude covered by tests/Unit/Service/LeaveTypeAndScheduleTest.php (testASubmittedRequestOfAColleagueIsNotShownToAReaderWhoMayNotSeeIt and testARequestTheReaderMayNotSeeIsRedactedToUnavailability); the page that shows the schedule is a later slice of humaniq#2268.
