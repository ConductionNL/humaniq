# Tasks

- [x] 1.1 A reader who may not see a request in full is shown approved leave only (`DepartmentLeaveScheduleService`), with unit tests.
- [x] 1.2 Read `GET /api/leave/schedule` on a page of its own, `WhoIsAway` (My HR menu). The `LeaveSchedule` page over LeaveRequest stays as it is: it carries the approve and reject actions the approval queue does not replace.
- [x] 1.3 Let the endpoint default to the caller's own unit when no `orgUnitId` is given (`AgendaReadAccess::employeeScope` with an empty unit).
- [x] 1.4 Render the redacted rows for ordinary colleagues: each entry carries `employeeName`, and the leave type column stays empty for a redacted entry.
- [x] 1.5 Add a "Who is away" widget to the My HR dashboard from the same endpoint.
