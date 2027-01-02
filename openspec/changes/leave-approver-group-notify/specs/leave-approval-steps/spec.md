## ADDED Requirements

### Requirement: Leave requests SHALL reach the approver group of the team (REQ-LAS-011)

When a leave request is submitted, every account in its `approverUserIds` SHALL receive the `leave-submitted` notification, in addition to the manager and the deputies. The requester SHALL NOT be notified, and nobody SHALL be notified twice. A menu entry SHALL list the open requests whose `approverUserIds` contains the signed-in user.

#### Scenario: requests reach the group
@e2e exclude no screen; covered by tests/Unit/Notification/ManagerOrDeputyRecipientResolverTest.php::testEveryMemberOfTheTeamApproverGroupIsNotifiedOnceAndNotTheRequester and ::testTheApproverGroupAloneIsEnoughSoHrIsNotNotified (phpunit)
- **GIVEN** a team names an approver group and an employee of that team submits a request
- **WHEN** the request is submitted
- **THEN** each member of the group receives the `leave-submitted` notification

#### Scenario: the list shows the team's requests
@e2e exclude covered in part, no browser case yet: tests/Unit/Manifest/TeamLeaveGroupApprovalMenuTest.php::testItListsTheSubmittedRequestsNamingTheSignedInUserAsApprover pins the entry's query (approverUserIds = @me, status submitted) and its visibility, and the LeaveRequest read rule from leave-approver-group-per-team keeps another team's requests out of the reader's reach. That `@me` matches inside the list field is not yet shown against a running stack; a Playwright case is the next step
- **GIVEN** a member of the approver group
- **WHEN** they open "Team leave approval (approver group)"
- **THEN** the open requests of their team are listed, and no request of another team is
