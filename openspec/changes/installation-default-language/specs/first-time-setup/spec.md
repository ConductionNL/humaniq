## MODIFIED Requirements

### Requirement: humaniq SHALL declare a six-step setup wizard that never gates the app (REQ-FTS-001)

`src/manifest.json` SHALL declare a `setup` block, version 1, with exactly these steps in this
order: `welcome` (orientation), `demo-data` (Voorbeelddata, a cards choice, options from the
server's `datasets`), `administrations` (Administraties), `working-mode` (Werkwijze),
`templates` (Sjablonen, REQ-FTS-007) and `done` (Klaar, summary with a health
check). The steps of board `humaniq/HuSetUp` follow the first two in the board's order;
`welcome` and `demo-data` lead because hydra ADR-111 rule 4 (gate 100) requires every fleet
setup wizard to open with `welcome` and then the example-data offer. No
step SHALL be required, so `GET /api/setup/status` (`appinfo/routes.php:17`) SHALL report
`completed: true` and the wizard SHALL never block access to the app. Each step SHALL read done
once the administrator has answered or skipped it, and the status SHALL report exactly the ids of
the manifest's steps.

Rows: `plt-setup-wizard` (humaniq matrix). Board: `humaniq/HuSetUp`.

#### Scenario: The wizard declares its six steps
@e2e exclude manifest shape, covered by SetupControllerTest::testTheWizardDeclaresItsSevenStepsInOrder, which reads both manifests and compares the step ids and their order
- **GIVEN** `src/manifest.json`
- **WHEN** its `setup.steps` are read
- **THEN** the ids are `welcome`, `demo-data`, `administrations`, `working-mode`,
  `templates` and `done`, in that order, and no step carries `required: true`

#### Scenario: The status names every step
@e2e exclude endpoint shape, covered by SetupControllerTest
- **GIVEN** a fresh install on which no step was answered
- **WHEN** an administrator reads `/api/setup/status`
- **THEN** the response carries `completed: true`, all six step ids, each step except `done`
  reads not done, and `datasets` lists the cards to offer

#### Scenario: The wizard offers the example data step
@e2e exclude the THEN is the JSON answer of /api/setup/status or /api/setup/action/*, an HTTP contract with no page of its own (API checks belong in Newman); the calls run in tests/e2e/spec-coverage/demo-data-setup-step.spec.ts
- **GIVEN** a fresh install on which the example data question was never answered
- **WHEN** an administrator reads `/api/setup/status`
- **THEN** the `demo-data` step reads not done and `datasets` lists the cards to offer

#### Scenario: An answered step stays closed
@e2e exclude app-config state across requests; covered by SetupControllerTest
- **GIVEN** an administrator who answered or skipped a step earlier
- **WHEN** the wizard reads the status again
- **THEN** that step reads done and the wizard does not reopen over the app

## REMOVED Requirements

### Requirement: The Taal step SHALL set humaniq's fallback language (REQ-FTS-010)

The wizard no longer has a Taal step.

## ADDED Requirements

### Requirement: An employee without a language SHALL get the installation default (REQ-FTS-010)

The setup wizard SHALL have no Taal step. humaniq SHALL write the documents and notifications
for an employee who chose no language in Nextcloud in the installation's `default_language`
(system config), and in Nextcloud's own language resolution when the installation sets none. An
employee's own Nextcloud language SHALL always win. The app config `default_language` an
earlier Taal step stored SHALL NOT be read, and a repair step SHALL delete it.

Rows: `plt-setup-wizard`, `plt-multilingual` (humaniq matrix).

#### Scenario: An employee without a language gets the installation default
@e2e exclude language resolution in PHP; covered by LanguageResolverTest::testAnEmployeeWithoutALanguageGetsTheInstallationDefault (phpunit)
- **GIVEN** the instance's `default_language` is `en` and an employee who chose no language
- **WHEN** humaniq writes a document or notification for that employee
- **THEN** it is in English

#### Scenario: The employee's own language still wins
@e2e exclude covered by LanguageResolverTest::testTheEmployeesOwnLanguageWins (phpunit)
- **GIVEN** the instance default is `nl` and an employee chose `en` in their personal settings
- **WHEN** humaniq writes to them
- **THEN** it is in English

#### Scenario: No installation default set
@e2e exclude covered by LanguageResolverTest::testWithoutAnInstallationDefaultNextcloudResolvesTheLanguage (phpunit)
- **GIVEN** the instance has no `default_language` and the employee chose none
- **WHEN** humaniq writes to them
- **THEN** it uses Nextcloud's own language resolution (IFactory), as every other app does

#### Scenario: An install that answered the old Taal step
@e2e exclude covered by RemoveDefaultLanguageKeyTest (phpunit)
- **GIVEN** an install where humaniq's app config `default_language` was set by the old Taal step
- **WHEN** the app is upgraded
- **THEN** the stored value is no longer read, and a repair step removes it

#### Scenario: The setup wizard has no Taal step
@e2e exclude manifest shape, covered by SetupControllerTest::testTheWizardDeclaresItsSixStepsInOrder
- **GIVEN** an administrator opens "Humaniq instellen"
- **WHEN** they go through the wizard
- **THEN** the steps are Welkom, Voorbeeldgegevens laden?, Administraties, Werkwijze, Sjablonen, Je bent klaar
- **AND** the Klaar summary has no Taal row
