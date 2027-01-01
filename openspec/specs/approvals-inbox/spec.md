# approvals-inbox Specification

## Purpose
A manager, or a deputy standing in for one, sees every waiting leave request, timesheet, expense claim and leave trade in one inbox and decides on it there, and can look back at what they decided with each request's timeline. Built by self-service-approvals-inbox (archived 2026-09-29).

## Requirements

### Requirement: A manager SHALL have one inbox for every waiting request (REQ-API-001)

humaniq SHALL offer a `MijnGoedkeuringen` page listing every submitted leave request, timesheet,
expense claim and leave transaction waiting for the caller, with the employee, the dates, the
waiting time and the status, filterable by kind, with approve and reject in place. A second view
SHALL list the requests the caller decided with each request's timeline.

Rows: `dm-approvals-dashboard` (humaniq matrix).

#### Scenario: A manager clears the week's requests
@e2e exclude covered by tests/Unit/Service/ApprovalsInboxServiceTest.php::testAManagerSeesAllSixWaitingRequestsOldestFirst (phpunit): the Then is decided server-side and the test asserts it on the service/controller result the page shows verbatim
- **GIVEN** a manager with two leave requests, three timesheets and one expense claim waiting
- **WHEN** they open `MijnGoedkeuringen`
- **THEN** all six are listed oldest first, and approving one there applies the same
  transition as on the team page


#### Scenario: Looking back at a decision
- **GIVEN** a leave request the manager rejected last week
- **WHEN** they open the decided view
- **THEN** the request shows when it was submitted, when it was rejected, by whom and why

@e2e exclude the timeline is composed server side from the decision stamps; covered by ApprovalsInboxServiceTest::testTheDecidedViewShowsWhenWhoAndWhy and ApprovalDecisionStampListenerTest::testARejectionStampsWhoDecidedAndWhen

### Requirement: A manager SHALL be able to hand their approvals to a deputy for a period (REQ-API-002)

A manager, or HR, SHALL be able to record a deputy with a start and end date. During that period
the deputy's inbox SHALL hold the manager's waiting requests and the deputy SHALL receive the
submit notifications; after it the deputy SHALL receive neither. A manager SHALL NOT be their own
deputy.

Rows: `td-manager-deputy` (humaniq matrix), tender
https://www.tenderned.nl/aankondigingen/overzicht/415705.

#### Scenario: A deputy covers the summer holiday
@e2e exclude covered by tests/Unit/Service/ApprovalsInboxServiceTest.php::testADeputySeesTheManagersRequestsOnlyDuringThePeriod (phpunit): the Then is decided server-side and the test asserts it on the service/controller result the page shows verbatim
@e2e exclude covered by tests/Unit/Service/ApprovalsInboxServiceTest.php::testADeputySeesTheManagersRequestsOnlyDuringThePeriod and tests/Unit/Notification/ManagerOrDeputyRecipientResolverTest.php::testTheActiveDeputyIsNotifiedAndTheExpiredOneIsNot (phpunit): the deputy is notified and sees the requests during the period, and not after it
- **GIVEN** a manager who records a colleague as deputy from 14 July to 1 August
- **WHEN** an employee of the team submits leave on 20 July
- **THEN** the deputy is notified and sees the request in their inbox, and on 2 August the
  deputy no longer sees the manager's requests

#### Scenario: A request from an employee without a manager reaches HR
@e2e exclude covered by tests/Unit/Notification/ManagerOrDeputyRecipientResolverTest.php::testARequestWithoutAManagerReachesEveryHrMemberExceptTheRequester and ::testARequestWithAManagerDoesNotReachHr (phpunit): the recipients are decided server-side by the resolver
- **GIVEN** an employee without a manager submits a leave request
- **WHEN** the `leave-submitted` notification is sent
- **THEN** every member of `humaniq-hr` except the requester receives it, and when the employee has a manager, the manager or their deputy receives it as before and HR does not

#### Scenario: HR sees the submitted requests nobody manages
@e2e exclude covered by tests/Unit/Manifest/LeaveWithoutManagerMenuTest.php (phpunit): the menu entry is manifest configuration, the filter it names (`managerUserId` IS NULL, status submitted) is read by OpenRegister's list
- **GIVEN** a submitted leave request whose employee has no manager
- **WHEN** an HR member opens "Leave requests without a manager"
- **THEN** the request is listed, oldest first

