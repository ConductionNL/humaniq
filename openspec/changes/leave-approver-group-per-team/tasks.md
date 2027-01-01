# Tasks

- [x] Write the OpenSpec change `leave-approver-group-per-team`
- [x] Add `leaveApproverGroup` to the `OrgUnit` schema in `lib/Settings/register.d/hr-org.json`
- [ ] Stamp `approverUserIds` on LeaveRequest in `ManagerAccessStamps` (and add `approverUserIds` to the LeaveRequest schema)
- [ ] Extend the LeaveRequest read and update rules with `{"group": "authenticated", "match": {"approverUserIds": {"$contains": "$userId"}}}`
- [ ] `LeaveApprovalStepGuard`: admit the group's members at the manager step, keep self-approval refused
- [ ] Tests (`tests/Unit/Lifecycle/LeaveApprovalStepGuard*Test.php`, stamps test), each seen failing with the logic broken
