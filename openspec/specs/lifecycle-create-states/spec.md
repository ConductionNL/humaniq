# lifecycle-create-states Specification

## Purpose
humaniq creates some objects in a later lifecycle state on purpose: a proposed pay adjustment,
and a training record a learniq certificate completes. OpenRegister refuses a create outside the
schema's `initial` state unless the schema lists that state in `createStates`. This capability
keeps every such state declared on its schema.

## Requirements

### Requirement: The register declares the states humaniq creates objects in

Every lifecycle state humaniq's own code creates an object in SHALL be the
schema's `initial` state or listed in `x-openregister-lifecycle.createStates`.

#### Scenario: a collective cycle proposes adjustments
@e2e exclude covered by tests/Unit/Service/CompCollectiveServiceTest.php::testATwoPercentRaiseProposesOnePerEmployeeInScope and tests/Unit/Settings/LifecycleCreateStatesTest.php::testTheStateACreateStartsInIsDeclared (phpunit): asserted from the declaration or the service, no browser needed

- **WHEN** a collective cycle proposes an adjustment for an employee
- **THEN** the `CompAdjustment` is created in `proposed`, which the schema lists in `createStates`

#### Scenario: a learniq certificate becomes a training record
@e2e exclude covered by tests/Unit/Listener/LearniqCredentialListenerTest.php::testACompletedCourseLandsOnThePersonnelFileOnce and tests/Unit/Settings/LifecycleCreateStatesTest.php::testTheStateACreateStartsInIsDeclared (phpunit): asserted from the declaration or the service, no browser needed

- **WHEN** learniq issues a certificate to an employee
- **THEN** the `TrainingRecord` is created as `gevolgd`, which the schema lists in `createStates`
