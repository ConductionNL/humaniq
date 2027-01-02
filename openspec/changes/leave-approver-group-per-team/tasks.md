# Tasks

- [x] Write the OpenSpec change `leave-approver-group-per-team`
- [x] Add `leaveApproverGroup` to the `OrgUnit` schema in `lib/Settings/register.d/hr-org.json`
- [x] `LeaveApproverGroups` resolves a team's group members (nearest team above the placement, employee left out), with unit tests
- [x] Stamp `approverUserIds` on LeaveRequest before every save (`LeaveApproverStampListener`) and add the property to the LeaveRequest schema
- [x] Extend the LeaveRequest read and update rules with `{"group": "authenticated", "match": {"approverUserIds": {"$contains": "$userId"}}}`
- [x] `LeaveApprovalStepGuard`: admit the group's members at the manager step, keep self-approval refused (the guard already allows any non-self caller; the rules decide who may reach it, and a test pins both cases)
- [x] Tests (`tests/Unit/Lifecycle/LeaveApprovalStepGuard*Test.php`, stamp listener and group tests); the group and listener tests were seen failing with the logic broken
