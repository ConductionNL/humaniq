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

### Requirement: The schedule defaults to the caller's own colleagues (REQ-LVM-S05)

`GET /api/leave/schedule` SHALL accept a request without `orgUnitId`. It then covers the colleagues the caller may read the agenda of, as `AgendaReadAccess::employeeScope` answers for an empty unit: the caller's own unit for an employee, everybody for HR. A caller with nobody to read SHALL get 403. An unusable window still answers 400.

#### Scenario: An employee opens the schedule without naming a unit
- **GIVEN** an employee placed in a unit, and a colleague of that unit with approved leave next week
- **WHEN** the employee asks for the schedule without `orgUnitId`
- **THEN** the colleague's leave is in the answer and the answer's `orgUnitId` is empty

#### Scenario: A caller with nobody to read
- **GIVEN** a caller who may read nobody's agenda
- **WHEN** they ask for the schedule without `orgUnitId`
- **THEN** the answer is 403

@e2e exclude covered by tests/Unit/Controller/AgendaAndLeaveScheduleContractTest.php (testTheScheduleWithoutAnOrgUnitCoversTheCallersColleagues and testTheScheduleWithoutAnOrgUnitRefusesACallerWithNoColleagues) and the Newman collection; the page that calls it is a later slice of humaniq#2268.
