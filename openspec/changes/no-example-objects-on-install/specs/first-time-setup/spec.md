## ADDED Requirements

### Requirement: An install or upgrade SHALL create configuration and no example records

Installing or upgrading humaniq SHALL import leave types, change approval rules, time activities, dossier requirements, the HR21 reference functions and the standard report templates, and SHALL NOT import a record of a person or an organisation. Example records are imported only when an administrator picks the demo dataset in the setup walkthrough.

#### Scenario: Fresh install, demo data declined

- **WHEN** humaniq is installed and the walkthrough is answered with "no demo data"
- **THEN** the register holds no Employee, EmploymentContract, Payslip or hrAdministration object
- **AND** the leave types, change approval rules, time activities, dossier requirements and HR21 reference functions are present

#### Scenario: Upgrade of an install that removed the examples

- **WHEN** humaniq is upgraded on an install whose example objects were deleted
- **THEN** none of the example objects come back, because no `register.d` fragment carries one

#### Scenario: Demo data asked for

- **WHEN** the administrator picks the demo dataset
- **THEN** the example people and their records from `lib/Settings/demo.d` are imported with the mock dataset

#### Scenario: A fragment that ships a person again

- **WHEN** a `register.d` fragment carries an Employee under `components.objects`
- **THEN** `RegisterFragmentsShipNoExamplesTest` fails and names the fragment
