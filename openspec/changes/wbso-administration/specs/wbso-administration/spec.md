## ADDED Requirements

### Requirement: An hours statement must be approved before it is closed (REQ-WBSO-001)

A `HoursStatement` SHALL start as `draft`. The `close` transition SHALL start only
from `approved`, and `closed` SHALL be terminal.

#### Scenario: An hours statement must be approved before it is closed
@e2e exclude Lifecycle declaration enforced by OpenRegister; no screen of its own. Verified by HoursStatementDeclarationTest.

- **GIVEN** an `HoursStatement` in state `draft`
- **WHEN** an operator attempts the `closed` transition
- **THEN** the transition is refused until the state is `approved`

### Requirement: The mededeling is sent through openconnector (REQ-WBSO-002)

When an operator asks to send the mededeling of an approved hours statement, a
declared flow SHALL send it through an openconnector source and SHALL record
RvO's response on the statement: `sent` with RvO's reference and amount, or
`failed` with the reason.

#### Scenario: The mededeling upload flows through openconnector
@e2e exclude Declared flow over an external source; no screen of its own. Verified by HoursStatementDeclarationTest.

- **GIVEN** a generated mededeling document on an approved statement
- **WHEN** the operator triggers the upload
- **THEN** it goes through an openconnector source and the RvO response is recorded

### Requirement: Projected and RvO amounts are compared (REQ-WBSO-003)

The hours statement detail view SHALL show the projected afdracht and the RvO
amount side by side, with a reconciliation warning when both are set and differ.

#### Scenario: Projected and RvO amounts appear side by side
- **GIVEN** a quarter with a projected afdracht and an RvO mededeling with another amount
- **WHEN** the hours statement detail view opens
- **THEN** both amounts show, with a reconciliation warning when they differ

### Requirement: The WBSO menu follows the feature toggle (REQ-WBSO-004)

The manifest SHALL declare the feature toggle `wbso`, default off, and the WBSO
menu entries SHALL be hidden while it is off.

#### Scenario: The WBSO menu toggles with the feature flag
- **GIVEN** the manifest declares the feature toggle `wbso`
- **WHEN** the toggle is off
- **THEN** the WBSO menu entries are hidden
