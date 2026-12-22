## ADDED Requirements

### Requirement: A created record lands in the active administratie (REQ-MULTI-021)

A record a user creates in humaniq's register, in a schema that declares
`administrationId`, and that arrives without one, SHALL be stored with the
creating user's active administratie. A value the record carries, or one an
earlier listener derived, SHALL be kept. Nothing SHALL be stamped when the
user has no active selection, when no user is signed in, on internal writes
and shipped imports, on another app's register, on a schema without the field,
or on an update.

#### Scenario: an employee created from the dialog appears in the scoped list
@e2e exclude a pre-save listener with no screen of its own; asserted by PHPUnit (ActiveAdministrationStampListenerTest)

- **GIVEN** an HR adviser whose active administratie is `ADM-001`
- **WHEN** they create an employee without an `administrationId`
- **THEN** the employee is stored with `administrationId` `ADM-001`

#### Scenario: a record that names its administratie keeps it
@e2e exclude a pre-save listener with no screen of its own; asserted by PHPUnit (ActiveAdministrationStampListenerTest)

- **GIVEN** an HR adviser whose active administratie is `ADM-001`
- **WHEN** they create a record with `administrationId` `ADM-002`
- **THEN** it is stored with `ADM-002`

#### Scenario: no selection, no stamp
@e2e exclude a pre-save listener with no screen of its own; asserted by PHPUnit (ActiveAdministrationStampListenerTest)

- **GIVEN** a user with no active administratie
- **WHEN** they create an employee without an `administrationId`
- **THEN** it is stored without one
