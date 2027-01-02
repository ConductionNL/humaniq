---
capability: first-time-setup
status: done
built_by: none (the setup wizard and demo data predate a humaniq spec; written after the fact on 2026-10-07)
---

# first-time-setup Specification

**Status**: done
**Scope**: humaniq

**OpenSpec changes**: [wizard-dataset-card-load](../../changes/wizard-dataset-card-load/)
_(merged in #642, not yet archived)_ adds two requirements to this capability when it is
archived: each example data card loads itself, and the setup status reports every manifest
step. They are not repeated here.

## Purpose

An administrator who installs humaniq gets a short guided first run: a welcome, a choice to load
example data or start empty, the administrations, working mode and templates it
starts with (board `humaniq/HuSetUp`), and a closing recap with a health check. The wizard shell is nextcloud-vue's
`CnSetupWizard` (ADR-042); humaniq owns the declaration in `src/manifest.json:7-36`, the three
setup endpoints in `lib/Controller/SetupController.php` and the example dataset served by
`lib/Service/DemoDataService.php`.

## Requirements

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
@e2e exclude manifest shape, covered by SetupControllerTest::testTheWizardDeclaresItsSixStepsInOrder, which reads both manifests and compares the step ids and their order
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

### Requirement: Declining example data SHALL be an answer the server records (REQ-FTS-002)

The server SHALL always offer a `none` dataset ("None, I will set this up myself") as the first
card. Choosing it, or calling `POST /api/setup/action/skip-demo-data`, SHALL import nothing and
SHALL record the step as decided in app config (`demo_data_decided`), so the question is not
asked again.

Rows: `plt-setup-wizard`, `plt-demo-data` (humaniq matrix).

#### Scenario: The administrator starts empty
@e2e exclude covered by SetupControllerTest::testChoosingNoneClosesTheStepWithoutImporting and ::testSkippingIsAnAnswerAndIsRecorded
- **GIVEN** the example data step
- **WHEN** the administrator picks None
- **THEN** no object is imported and the step reads done on the next status call

### Requirement: The example dataset SHALL be generated from the app's own schemas and imported through OpenRegister (REQ-FTS-003)

When `lib/Settings/humaniq_mock_register.json` ships, the server SHALL offer an "Example data"
card whose `objectCount` is counted from that file, and SHALL keep the count out of the
translatable description. Loading it SHALL import the file through OpenRegister's
`ConfigurationService::importFromApp` under its own configuration id (`humaniq.demo`), so the
demo import never shares a version gate with the app's real configuration import. Loading SHALL
be safe to repeat. The reply SHALL name how many objects were asked for. When the file is
missing or malformed, only the None card SHALL be offered.

Rows: `plt-demo-data` (humaniq matrix).

#### Scenario: Example data is loaded and counted
@e2e exclude the THEN is the JSON answer of /api/setup/status or /api/setup/action/*, an HTTP contract with no page of its own (API checks belong in Newman); the calls run in tests/e2e/spec-coverage/demo-data-setup-step.spec.ts
- **GIVEN** the shipped dataset
- **WHEN** an administrator loads it from the setup wizard
- **THEN** the reply reads `success: true` and names the number of imported objects

#### Scenario: Loading twice is safe
@e2e exclude the THEN is the JSON answer of /api/setup/status or /api/setup/action/*, an HTTP contract with no page of its own (API checks belong in Newman); the calls run in tests/e2e/spec-coverage/demo-data-setup-step.spec.ts
- **GIVEN** example data already loaded
- **WHEN** the administrator loads it again
- **THEN** the import succeeds again

### Requirement: A failed load SHALL be reported, never shown as success (REQ-FTS-004)

When the dataset cannot be read or OpenRegister is not installed, `DemoDataService::install()`
SHALL throw, naming the cause (the missing file, the invalid JSON, or the missing app), and the
setup action SHALL answer 500 with `success: false` and that message. It SHALL then record
nothing, so the step stays open for an administrator who asked for data and got none.

Rows: `plt-demo-data` (humaniq matrix).

#### Scenario: OpenRegister is missing
@e2e exclude needs an instance without OpenRegister; covered by DemoDataServiceTest::testInstallNamesTheMissingAppWhenOpenRegisterIsAbsent and SetupControllerTest::testAFailedInstallIsReportedAndLeavesTheStepUNDECIDED
- **GIVEN** an instance on which OpenRegister is not installed
- **WHEN** the administrator loads the example data
- **THEN** the reply carries `success: false` and says that OpenRegister is missing, and the
  step stays open

### Requirement: Only an administrator SHALL use the setup endpoints (REQ-FTS-005)

`status`, `saveConfig` and `runAction` on `SetupController` SHALL carry
`#[AuthorizedAdminSetting(HumaniqAdmin::class)]`. An unknown action id SHALL answer 404, and a
dataset id no card offers SHALL be refused with 400 before it is stored.

Rows: `plt-setup-wizard` (humaniq matrix).

#### Scenario: An unknown action is refused
- **GIVEN** an administrator
- **WHEN** they post to `/api/setup/action/format-disk`
- **THEN** the reply is 404 with `success: false`

@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testUnknownActionIs404 (phpunit): an endpoint or service rule asserted without a browser

#### Scenario: An unknown dataset is not stored
- **GIVEN** an administrator
- **WHEN** they post `demo_dataset: other` to `/api/setup/config`
- **THEN** the reply is 400 and the stored pick is unchanged

@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testAnUnknownDatasetIsRefusedRatherThanStored (phpunit): an endpoint or service rule asserted without a browser

### Requirement: Each example data card loads itself

The `demo-data` setup step MUST be a cards choice step with `loadAction: load-demo-data`. The setup wizard MUST NOT carry a separate run-action step that loads the picked dataset.

#### Scenario: The operator loads a dataset from its card

- GIVEN the setup wizard shows the example data cards
- WHEN the operator presses Load on a card
- THEN the wizard posts `{ "dataset": <card value> }` to `/api/setup/action/load-demo-data`
- AND the server loads that dataset
- AND the server records the dataset as the pick only after the load succeeds
- @e2e exclude the card and its spinner are CnSetupWizard UI, tested in nextcloud-vue; the posted body is covered by tests/Unit/Controller/SetupControllerTest.php

#### Scenario: An unknown dataset is refused
@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testAnUnknownPostedDatasetIsRefusedAndNothingLoads (phpunit): a posted dataset no card offers answers 400 with success false, install is never called and no config is written

- GIVEN a dataset id that no card offers
- WHEN it is posted to `/api/setup/action/load-demo-data`
- THEN the server answers 400 with `success: false`
- AND nothing is loaded or stored
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

#### Scenario: A call without a body keeps working
@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testLoadingAPickedDatasetImportsIt (phpunit): with a stored demo_dataset and no body, load-demo-data installs it once and answers success

- GIVEN a dataset was stored through `/api/setup/config`
- WHEN `/api/setup/action/load-demo-data` is called without a body
- THEN the stored dataset is loaded
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

#### Scenario: A failed load leaves the step open
@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testAFailedCardLoadStoresNothing (phpunit): an install that throws answers success false and stores no pick or decision

- GIVEN the load of the posted dataset fails
- WHEN the server answers
- THEN the answer carries `success: false`
- AND no pick or decision is stored

### Requirement: Setup status reports every manifest step

`GET /api/setup/status` MUST report a `done` state for every step id in `manifest.setup.steps`.

#### Scenario: The status ids match the manifest
@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testStatusReportsEveryStepTheManifestDeclares (phpunit): the status steps equal the manifest's setup step ids as sets, so no retired step is reported

- GIVEN the Humaniq manifest
- WHEN an administrator reads `/api/setup/status`
- THEN `steps` holds an entry for every manifest step id
- AND the retired load step is not reported
- @e2e tests/e2e/spec-coverage/demo-data-setup-step.spec.ts

### Requirement: The Store page SHALL install published configuration sets through OpenRegister (REQ-FTS-006)

The humaniq Marketplace page SHALL list the HR configuration sets published to the marketplace registries
the instance trusts, such as a leave policy or an onboarding flow, and SHALL install a chosen
set through OpenRegister's store. humaniq SHALL hold no store code of its own. With no registry
configured, the page SHALL list humaniq's own items only and make no network call.

Rows: `plt-template-store` (humaniq matrix). Board: `humaniq/HuSetUp`.

#### Scenario: An administrator installs a published leave policy
@e2e tests/e2e/spec-coverage/configuration-store.spec.ts
- **GIVEN** a trusted registry that publishes a leave policy set for humaniq
- **WHEN** an administrator opens the Marketplace page and installs it
- **THEN** OpenRegister records the set as installed and its leave types appear in humaniq

#### Scenario: No registry means no outside call
@e2e tests/e2e/spec-coverage/configuration-store.spec.ts
- **GIVEN** no marketplace registry configured
- **WHEN** an administrator opens the Marketplace page
- **THEN** the page lists humaniq's own items and the browser makes no request outside the instance

### Requirement: The setup wizard SHALL offer a Sjablonen step that installs chosen sets (REQ-FTS-007)

The setup wizard SHALL offer an optional Sjablonen step listing the same configuration sets as
the Marketplace page. Sets the administrator picks SHALL be installed through OpenRegister's store,
and the closing step SHALL name them. Skipping the step SHALL be recorded as an answer, and the
step SHALL never block access to the app.

Rows: `plt-template-store` (humaniq matrix). Board: `humaniq/HuSetUp`, step Sjablonen.

#### Scenario: Picked templates show in the summary
@e2e tests/e2e/spec-coverage/configuration-store.spec.ts
- **GIVEN** an administrator in the setup wizard
- **WHEN** they pick a leave policy and a review cycle on the Sjablonen step and continue
- **THEN** both sets are installed and the closing step names them

#### Scenario: A skipped step stays closed
@e2e tests/e2e/spec-coverage/configuration-store.spec.ts
- **GIVEN** an administrator who skipped the Sjablonen step
- **WHEN** the wizard reads the setup status again
- **THEN** the step reads done and the wizard does not reopen over the app


### Requirement: The page carries the setup status for an administrator (REQ-FTS-012)

The app page SHALL carry, for an administrator, the same document `GET /api/setup/status` answers,
as initial state `setup_status`, so the shell reads its setup status without a request of its own
before it loads the page's data (hydra ADR-124 page budget). For anyone else the page SHALL carry
no setup status; the shell then asks the endpoint, whose own access check answers. When the status
cannot be built (OpenRegister missing or broken), the page SHALL carry nothing and still render
(ADR-083 rule 3).

#### Scenario: An administrator's page carries the setup status
- **GIVEN** an administrator
- **WHEN** they open any humaniq page
- **THEN** the page carries `setup_status`, equal to what `GET /api/setup/status` answers them
- @e2e exclude initial state of the page render; covered by tests/Unit/Controller/PageControllerTest.php

#### Scenario: Nobody else gets the setup status in the page
@e2e exclude covered by tests/Unit/Listener/SetupStatusInitialStateListenerTest.php::testANonAdministratorsPageCarriesNothing (phpunit): a non-administrator's page event provides no setup_status initial state
- **GIVEN** a signed-in user who is not an administrator
- **WHEN** they open any humaniq page
- **THEN** the page carries no `setup_status` and the setup endpoint answers them as before

#### Scenario: A status that cannot be built carries nothing
@e2e exclude covered by tests/Unit/Listener/SetupStatusInitialStateListenerTest.php::testAFailingStatusCarriesNothing (phpunit): a status() that throws leaves the page event handled and no setup_status initial state provided
- **GIVEN** an administrator on an instance where the setup status cannot be built
- **WHEN** they open a humaniq page
- **THEN** the page renders and carries no `setup_status`

### Requirement: humaniq SHALL serve and carry the reader's stored preferences (REQ-FTS-013)

humaniq SHALL serve `GET` and `PUT /api/preferences/{key}` for the signed-in user, answering
`{value: string|null}`, through OpenRegister's preferences controller under humaniq's app id, so a
column layout, the saved-view menu or a dashboard layout is stored and read as JSON rather than
answered with the app page. The app page SHALL carry every preference the reader stored as initial
state `user_preferences`, shaped `{values: {<key>: <value>}}` with `values` always a JSON object
and a key never set absent, so the shell reads them without a request before it loads the page's
data (hydra ADR-124 page budget). When two stored keys reduce to one lookup key, when the values
together exceed 32 KB, or when they cannot be read, the page SHALL carry nothing and still render;
the shell then asks the endpoint.

#### Scenario: A preference is stored and read as JSON
@e2e exclude route and controller wiring; covered by tests/Unit/AppInfo/PreferencesControllerFactoryTest.php and OpenRegister's GenericPreferencesControllerTest
- **GIVEN** a signed-in user
- **WHEN** nextcloud-vue reads `GET /api/preferences/columns.Employees`
- **THEN** humaniq answers `{value: null}` as JSON, not the app page

#### Scenario: Stored preferences travel with the page
@e2e exclude initial state of the page render; covered by tests/Unit/Support/CarriedUserPreferencesTest.php and tests/Unit/Controller/PageControllerTest.php
- **GIVEN** a signed-in user with a stored saved-view menu and list columns
- **WHEN** a humaniq page renders
- **THEN** `user_preferences.values` holds both under their keys
- **AND** nextcloud-vue answers those reads without `GET /api/preferences/{key}`

#### Scenario: Preferences that cannot all be carried are not carried
@e2e exclude covered by tests/Unit/Support/CarriedUserPreferencesTest.php
- **GIVEN** a signed-in user whose stored preferences exceed 32 KB together
- **WHEN** a humaniq page renders
- **THEN** the page carries no `user_preferences` and the shell asks the endpoint for each one

### Requirement: The Administraties step SHALL create the administrations humaniq starts with (REQ-FTS-008)

The `administrations` step SHALL let the administrator enter one or more administrations, each
with a name, a loonheffingennummer and an optional KvK number. On continue, the wizard SHALL post
the list to `POST /api/setup/action/create-administrations`. The server SHALL create one
`hrAdministration` per entry through OpenRegister (REQ-MULTI-002) and an `AdministrationAccess`
row of role `hr` for the posting administrator, and SHALL make the first one the administrator's
active administration (REQ-MULTI-003). An entry whose loonheffingennummer matches an existing
`hrAdministration` SHALL be reused, never duplicated. An entry without a name or
loonheffingennummer SHALL be refused with 400 before anything is created. Skipping the step
SHALL be recorded as an answer and SHALL create nothing.

Rows: `plt-setup-wizard`, `plt-multi-administration` (humaniq matrix). Board: `humaniq/HuSetUp`,
step Administraties.

#### Scenario: Two administrations are created side by side
@e2e exclude object creation through OpenRegister; covered by SetupControllerTest
- **GIVEN** an administrator on the Administraties step
- **WHEN** they enter Gemeente Zuiddrecht and Werkbedrijf Drechtsteden BV, each with its own
  loonheffingennummer, and continue
- **THEN** two `hrAdministration` objects exist, the administrator has access to both, and the
  first is their active administration

#### Scenario: Running the step twice creates no duplicates

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/Setup/SetupAdministrationsTest.php (testRunningTheStepTwiceCreatesNoDuplicates) (phpunit)
- **GIVEN** an administration with loonheffingennummer 123456789L01 created by the wizard
- **WHEN** the administrator reopens the wizard and posts the same entry again
- **THEN** no second `hrAdministration` with that number is created

#### Scenario: An entry without a loonheffingennummer is refused
- **GIVEN** an administrator on the Administraties step
- **WHEN** they post an entry with a name and no loonheffingennummer
- **THEN** the reply is 400 with `success: false` and no object is created

@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testARefusedAdministrationListCreatesNothing and tests/Unit/Service/Setup/SetupAdministrationsTest.php::testABadEntryRefusesTheList (phpunit): an endpoint or service rule asserted without a browser

### Requirement: The Werkwijze step SHALL set the mode of the wizard's administrations (REQ-FTS-009)

The `working-mode` step SHALL offer three cards: Organisatie met personeel, Eenmanszaak and
Directeur-grootaandeelhouder zonder HR-structuur. The server SHALL store the pick as
`working_mode` and SHALL write it as `hrAdministration.mode` (`standard`,
`eenmanszaak_no_payroll` and `dga_single_person` respectively, REQ-SPM-001) on every
administration the Administraties step created or reused. An unknown value SHALL be refused with
400 before it is stored. Skipping the step SHALL leave every mode at `standard`.

Rows: `plt-setup-wizard` (humaniq matrix). Board: `humaniq/HuSetUp`, step Werkwijze.

#### Scenario: A DGA sets up humaniq for themselves
- **GIVEN** one administration created on the Administraties step
- **WHEN** the administrator picks Directeur-grootaandeelhouder zonder HR-structuur
- **THEN** that administration's `mode` reads `dga_single_person` and the team-only menu
  surfaces hide (REQ-SPM-003)

@e2e exclude covered by tests/Unit/Service/Setup/SetupAdministrationsTest.php::testTheModeIsWrittenOnTheWizardsAdministrations, tests/Unit/Controller/SetupControllerTest.php::testAKnownModeIsStoredAndWrittenOnTheAdministrations and tests/Unit/Manifest/MenuModeVisibilityTest.php::testSinglePersonModeHidesOrgChartAndTeamApprovalMenus (phpunit): an endpoint or service rule asserted without a browser

#### Scenario: An unknown mode is not stored
- **GIVEN** an administrator
- **WHEN** they post `working_mode: franchise` to `/api/setup/config`
- **THEN** the reply is 400 and no administration's mode changes

@e2e exclude covered by tests/Unit/Controller/SetupControllerTest.php::testAnUnknownModeIsNotStoredAndChangesNoAdministration (phpunit): an endpoint or service rule asserted without a browser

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

### Requirement: The Klaar step SHALL recap every answer with a way back to change it (REQ-FTS-011)

The `done` step SHALL show one row per earlier step with the step's label, the answer, one line
of explanation and a Wijzigen link that opens that step. Below the rows it SHALL show the health
check result, naming the imported schema count, whether background jobs run and the loaded
payroll tables year. It SHALL say that every choice can be changed later and that the setup can
be reopened from the app menu. Inrichting afronden SHALL store `setup_completed_version`; Terug
SHALL open the previous step and Annuleren SHALL close the wizard without storing it.

Rows: `plt-setup-wizard` (humaniq matrix). Board: `humaniq/HuSetUp`, step Klaar.

#### Scenario: The administrator changes the working mode from the recap
@e2e tests/e2e/spec-coverage/setup-wizard-six-steps.spec.ts
- **GIVEN** the Klaar step after the administrator picked Organisation with staff on the Werkwijze step
- **WHEN** they press Wijzigen on the Werkwijze row, pick Sole proprietorship and return to Klaar
- **THEN** the Werkwijze row reads Sole proprietorship

#### Scenario: A failed health check is shown as failed
@e2e exclude needs an instance with a broken import; covered by SetupControllerTest
- **GIVEN** a register import that failed
- **WHEN** the administrator reaches the Klaar step
- **THEN** the health check line names the failure and does not say the check passed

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
