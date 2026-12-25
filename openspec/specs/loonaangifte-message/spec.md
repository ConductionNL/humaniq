# loonaangifte-message Specification

## Purpose
humaniq takes a monthly wage tax return (loonaangifte) through its lifecycle: concept, ready, confirmed, sent, with the tijdvakcode and the statutory deadline checked by corpus rules. What it does not do is produce the return itself. The message the Belastingdienst receives, the collective part and one nominative line per income relationship, laid down in the yearly Gegevensspecificaties, has to be made somewhere else and uploaded by hand, which for an employer running payroll in humaniq means retyping what humaniq just calculated.

## Requirements

### Requirement: A filing made ready SHALL carry its wage tax return message (REQ-LAM-001)

When the payroll officer makes the message of a `LoonaangifteFiling`, humaniq SHALL render the
loonaangifte message for its administration and period from the approved payroll run's
payslips, validate it against the year's XML schema, and attach it to the filing with its
collective totals. The message SHALL NOT be rendered from a draft run, and a Dutch loonaangifte
filing SHALL NOT be made ready without a validated message.

Rows: `fil-wage-tax-return` (humaniq matrix).

#### Scenario: A payroll officer downloads the June return
- **GIVEN** an approved payroll run for 2026-06
- **WHEN** the payroll officer makes the message and then makes the June filing ready on
  `LoonaangifteFilingDetail`
- **THEN** the filing carries a message file that validates against the 2026 schema, with
  collective totals equal to the run's totals cut to whole euros, ready to upload

@e2e exclude the message is rendered and validated server-side; covered by LoonaangifteMessageServiceTest::testAnApprovedRunRendersAValidMessage, ::testTheMessageMatchesTheGoldenFile and LoonaangifteMessageGuardTest::testAMissingBsnKeepsTheFilingInConcept

#### Scenario: A draft run is not filed
@e2e exclude covered by tests/Unit/Service/LoonaangifteMessageServiceTest.php::testADraftRunIsNotFiled (phpunit): no message, a run-not-approved finding on the filing, and LoonaangifteMessageGuard refuses klaarzetten with that reason
- **GIVEN** only a draft run for the period
- **WHEN** the payroll officer makes the message and then makes the filing ready
- **THEN** no message is made, the filing lists that the run is not approved, and the transition
  is refused with that reason


### Requirement: Missing data SHALL stop the filing with a named finding (REQ-LAM-002)

When the data cannot produce a valid message, making the filing ready SHALL be refused and the
filing SHALL list, per employee, the element that is missing or invalid.

Rows: `fil-wage-tax-return` (humaniq matrix).

#### Scenario: An employee without a BSN
@e2e exclude covered by tests/Unit/Lifecycle/LoonaangifteMessageGuardTest.php::testAMissingBsnKeepsTheFilingInConcept and tests/Unit/Service/LoonaangifteMessageServiceTest.php::testAnEmployeeWithoutABsnIsANamedFinding and tests/Unit/Service/RegisterPrefillServiceTest.php::testAnEmployeeWithoutABsnOrUnknownIsRefused (phpunit): the Then is decided server-side and the test asserts it on the service/controller result the page shows verbatim
@e2e exclude covered by LoonaangifteMessageServiceTest::testAnEmployeeWithoutABsnIsANamedFinding (blocked, the employee named on a SofiNr finding, no message made) (phpunit)
- **GIVEN** an approved run containing an employee with no BSN, paid without the anonymous rate
- **WHEN** the payroll officer makes the message and then makes the filing ready
- **THEN** it stays in concept and lists that employee with the missing citizen service number

