## ADDED Requirements

### Requirement: The page receives the effective feature toggles (REQ-FTS-001)

Humaniq's page SHALL provide initial state `features`: the toggles declared in
the register configuration, merged with an administrator's choices by
OpenRegister's `FeatureTogglesInterface`. When OpenRegister does not publish
that contract, or cannot answer, the page SHALL still open without `features`,
so the frontend uses each toggle's declared default.

#### Scenario: The page receives the toggle state
@e2e exclude Initial state handed to the frontend; no screen of its own. Verified by PageControllerTest and FeatureToggleStateTest.

- **GIVEN** the `wbso` toggle declared in humaniq's manifest and register configuration, default off
- **WHEN** an administrator has switched it on
- **THEN** humaniq's page receives initial state `features` with `wbso` true, and the WBSO menu entry shows

#### Scenario: Without a stored choice the default holds
@e2e exclude Initial state handed to the frontend; no screen of its own. Verified by FeatureToggleStateTest.

- **GIVEN** no administrator has changed the `wbso` toggle
- **WHEN** the page opens
- **THEN** `features` carries `wbso` false and the WBSO menu entry stays hidden

#### Scenario: An OpenRegister without the toggle service
@e2e exclude Degraded start without OpenRegister's contract; no screen of its own. Verified by PageControllerTest and FeatureToggleStateTest.

- **GIVEN** an OpenRegister that does not publish `FeatureTogglesInterface`
- **WHEN** the page opens
- **THEN** it still opens, without initial state `features`
