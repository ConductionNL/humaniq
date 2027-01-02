## ADDED Requirements

### Requirement: A team SHALL name the group whose members approve its leave requests (REQ-LAS-010)

A team (`OrgUnit` of type `team`) SHALL carry an optional `leaveApproverGroup`, the id of a Nextcloud group. The members of the group of the employee's team SHALL be able to read and decide that employee's leave requests, and nothing else about the employee. The server SHALL stamp the members on the request as `approverUserIds`, ignoring any value sent by the client.

#### Scenario: A group member approves
- **GIVEN** the team of an employee names the Nextcloud group `mt` as its leave approver group
- **AND** that employee, without a manager, submits a leave request
- **WHEN** a member of `mt` approves it
- **THEN** the request is approved and the decision names that member

#### Scenario: Each team has its own group
- **GIVEN** team A names group `mt-a` and team B names group `mt-b`
- **WHEN** a member of `mt-a` tries to approve a request of an employee in team B
- **THEN** it is refused

#### Scenario: Approver rights stay narrow
- **GIVEN** a member of an approver group who is not in `humaniq-hr`
- **WHEN** they open employment contracts, payslips or another employee's file
- **THEN** they see nothing they could not see before

#### Scenario: No self-approval
- **GIVEN** a member of the approver group submits their own request
- **WHEN** they try to approve it
- **THEN** it is refused and another member can approve it
