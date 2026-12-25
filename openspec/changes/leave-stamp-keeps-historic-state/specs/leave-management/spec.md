## ADDED Requirements

### Requirement: A historic import keeps a leave request's own state (REQ-LVM-H01)

A leave request created while OpenRegister runs a historic import (its
`LifecycleStatesQueryInterface::isKeepingStates()` answers true) SHALL keep the
status and process fields it carries; humaniq SHALL NOT stamp it `draft`. Every
other create SHALL still start as a draft with empty process fields. When
OpenRegister cannot answer (the contract is missing or the lookup fails), the
create SHALL be treated as an ordinary one.

#### Scenario: an imported approved leave stays approved
@e2e exclude a pre-save listener inside a historic import with no screen of its own; asserted by PHPUnit (LeaveRequestProcessStampListenerTest)

- **GIVEN** OpenRegister runs a historic import
- **WHEN** a leave request with status `approved` and an `approvedBy` is created
- **THEN** it is stored with status `approved` and that `approvedBy`

#### Scenario: a filed request still starts as a draft
@e2e exclude a pre-save listener with no screen of its own; asserted by PHPUnit (LeaveRequestProcessStampListenerTest)

- **GIVEN** no historic import is running
- **WHEN** a leave request with status `approved` is created
- **THEN** it is stored as `draft` with empty process fields

#### Scenario: an OpenRegister that cannot answer
@e2e exclude a PHP support class with no screen of its own; asserted by PHPUnit (HistoricImportScopeTest)

- **GIVEN** OpenRegister does not publish `LifecycleStatesQueryInterface`
- **WHEN** a leave request is created
- **THEN** it is stamped as a draft, as before

### Requirement: A historic import never invents an approval (REQ-LVM-H02)

An update written inside OpenRegister's keeping-states scope (a `lifecycle: import` write) MUST move the request's state as carried and MUST keep the stored process fields: it MUST NOT stamp `approvedBy` or `approvedAt` with the acting user or the current time, and MUST NOT append a decision for the acting user. Historic leave must never read as "the importing account approved it today". No decision record is added for an import; the audit trail records the import itself.

#### Scenario: an imported update to approved invents no approver
@e2e exclude a pre-save listener inside a historic import with no screen of its own; asserted by PHPUnit (LeaveRequestProcessStampListenerTest::testAHistoricImportUpdateMovesTheStateWithoutInventingAnApproval)

- GIVEN a stored draft leave request and an active historic-import scope
- WHEN the import writes `status: approved`
- THEN the state is approved, `approvedBy` and `approvedAt` stay as stored (null), and no decision is added

#### Scenario: a UI approval still stamps
@e2e exclude a pre-save listener with no screen of its own; asserted by PHPUnit (LeaveRequestProcessStampListenerTest::testOutsideAHistoricImportAnApprovalIsStillStamped)

- GIVEN a submitted request and no historic-import scope
- WHEN a manager approves it
- THEN `approvedBy` is the manager, `approvedAt` is now, and one decision is appended

#### Scenario: the import stamps already written are cleared, real approvals are not
@e2e exclude an occ repair command with no screen of its own; asserted by PHPUnit (LeaveImportApprovalRepairTest::testOnlyEverySignTogetherCountsAsAnImportStamp, testApplyWritesOnlyCandidatesInsideTheRepairScope, testTheCommandIsADryRunUnlessApplied)

- GIVEN a request that was never submitted, approved by `admin`, with an approved decision by `admin` at exactly its `approvedAt`, and a request approved by a manager after it was submitted
- WHEN `occ humaniq:leave:clear-import-approvals --apply` runs
- THEN only the first loses `approvedBy`, `approvedAt` and that one decision, its state stays approved, and without `--apply` nothing is written

#### Scenario: the decision time matches approvedAt as an instant, not as a string
@e2e exclude an occ repair comparison with no screen of its own; asserted by PHPUnit (LeaveImportApprovalRepairTest::testTheDecisionTimeMatchesApprovedAtWhateverItsFormat, testSameSecondComparesInstantsNotStrings)

- GIVEN an import stamp whose `approvedAt` is `2026-12-22T14:31:46Z` and whose decision `at` is `2026-12-22T14:31:46+00:00`
- WHEN the repair looks for candidates
- THEN the request is found, because the two name the same second; times a second or more apart, or unreadable, never match
