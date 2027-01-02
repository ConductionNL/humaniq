# Design

## Decisions

1. **Stamp the members, match with `$contains`.** OpenRegister's `group` rule entries name a fixed group, so a per-team group cannot be written as a rule. The existing pattern for per-record access is a stamped field matched with `{"match": {"deputyUserIds": {"$contains": "$userId"}}}`. `approverUserIds` follows it exactly, stamped beside `managerUserId` and `deputyUserIds` in `ManagerAccessStamps` and kept fresh by the same repair step, scheduled refresh and org-change refresh. A change to a group's membership reaches open requests on the next refresh; the refresh interval is the same as for managers.
2. **The field is on LeaveRequest only.** Read and update admit the caller from `approverUserIds`; create and delete are unchanged. Other schemas keep their rules, which is what keeps the approver rights narrow.
3. **Team resolved through the current `OrgAssignment`.** The employee's current assignment gives the unit; the nearest unit of type `team` at or above it gives the group. A unit with no group gives no approvers.
4. **Self-approval stays refused** by `NoSelfApprovalGuard`, which runs first; the stamp also leaves the employee's own account out of `approverUserIds`.
5. **Fail closed.** A group that cannot be read gives an empty list.
