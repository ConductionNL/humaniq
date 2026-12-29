# humaniq-integrations Specification

## Purpose
humaniq's `IntegrationAccounts` page (`/configuratie/integraties`) lists which outside systems are said to have access to HR data, but its own schema says it is "deliberately NOT an authorization mechanism" and configures nothing: no connection, no credential, no status. An HR department cannot see from humaniq whether its pension fund delivery, its occupational health service or its accounting link is set up and working, and cannot add one.

## Requirements

### Requirement: humaniq SHALL declare its outside connections with an honest status (REQ-HIN-001)

humaniq SHALL declare in `lib/Settings/connections.json` every outside system it exchanges data
with or hands work to, including those whose transport is not built yet, which SHALL be
declared not available with the reason. The status of each SHALL come from integriq's
connection registry.

Rows: `plt-integration-accounts` (humaniq matrix).

#### Scenario: HR sees which connections work
- **GIVEN** integriq installed and the RDW source linked
- **WHEN** an HR administrator opens `Integrations` in humaniq
- **THEN** the RDW vehicle register shows as configured, the pension fund UPA delivery as not
  available with the reason, and the BRP lookup as not configured

### Requirement: An administrator SHALL add an integration from humaniq (REQ-HIN-002)

The `Integrations` page SHALL offer "Add integration", opening integriq's link dialog filtered
to humaniq's declared connections, and SHALL link to integriq's catalogue of adapters and
source templates. Without integriq the page SHALL NOT be shown.

Rows: `plt-marketplace` (humaniq matrix).

#### Scenario: Linking a source from humaniq

@e2e tests/e2e/spec-coverage/integrations-catalogue.spec.ts; unit: tests/js/integrationsPage.test.mjs "Add integration leaves for integriq preset to humaniq with the link dialog open" (node test: the hand-off to integriq; the linking and probing happen in integriq)
- **GIVEN** a declared connection with no source
- **WHEN** the administrator chooses "Add integration" and picks a source template
- **THEN** integriq links the source, probes it, and humaniq's page shows the new status

#### Scenario: No integriq, no page

@e2e tests/e2e/spec-coverage/integrations-catalogue.spec.ts; unit: tests/js/integrationsPage.test.mjs "the Configuratie menu offers Integrations only with integriq, and Access grants always" (node test)
- **GIVEN** an instance without integriq
- **WHEN** a user opens the Configuratie menu
- **THEN** there is no Integrations entry, and "Access grants" is still there
