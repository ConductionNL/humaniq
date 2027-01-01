# Leave approver group per team

## Why

A small company wants its management team to approve leave without seeing every HR record, and without naming one manager per employee. Today only the employee's manager (and deputies), HR and payroll can decide a leave request. Ruben decided on 1 Jan 2027 that the approver group is set per team: each team names its own Nextcloud group.

## What changes

- A team (`OrgUnit` of type `team`) gets an optional `leaveApproverGroup`, the id of a Nextcloud group.
- A leave request carries `approverUserIds`, the current members of its employee's team's group, stamped by the server the way `managerUserId` and `deputyUserIds` are. Nothing comes from the incoming record.
- The LeaveRequest read and update rules admit a caller listed in `approverUserIds`, and nothing else: no other schema gets the field, so contracts, payslips and the employee file stay closed to the group.
- `LeaveApprovalStepGuard` still refuses self-approval first, so a member of the group who submits their own request cannot decide it.
- A named manager (or deputy) still decides first and keeps the same rights as before; the group is an additional approver, not a replacement.

## Out of scope

- One group for the whole company (split off by the same decision).
- The HR step: a type that needs HR still goes to `humaniq-hr` after the approval.
