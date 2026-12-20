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
