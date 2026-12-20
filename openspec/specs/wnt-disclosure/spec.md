---
capability: wnt-disclosure
status: done
built_by: openspec/changes/archive/2026-09-07-wnt-disclosure
---

# wnt-disclosure Specification

**Status**: done
**Scope**: humaniq
**OpenSpec changes**:
- [wnt-disclosure](../../changes/archive/2026-09-07-wnt-disclosure/) _(archived 2026-09-07)_ — WNT topfunctionaris marking and transitional-exemption ground on Employee, a WntDisclosure schema for the annual verantwoording, a norm-breach corpus rule and pages under the payroll group (kind: config)

## Purpose

Mark topfunctionarissen, record their yearly WNT disclosure, and flag pay above the norm. The
Wet normering topinkomens (WNT) caps the pay of topfunctionarissen at (semi-)public institutions
and requires a yearly public disclosure. humaniq records a valid transitional exemption when one
applies. Each topfunctionaris gets one disclosure record per year, and a year's records together
form that year's WNT-verantwoording. An audit rule flags total compensation above the WNT norm
without a valid exemption.

## Requirements

### Requirement: The Employee schema SHALL mark topfunctionarissen and record a transitional-exemption ground (REQ-WNT-001)

`lib/Settings/register.d/hr-objects.json`'s `Employee` schema SHALL gain `wntTopfunctionaris`
(boolean, default `false`) and `wntUitzonderingReden` (nullable enum `overgangsrecht` \|
`ontheffing-minister`, default null). `wntTopfunctionaris` SHALL mark that the employee is a
topfunctionaris under the Wet normering topinkomens (WNT). `wntUitzonderingReden` SHALL record which
valid transitional-exemption ground applies, when one does; it SHALL carry no meaning for an
employee whose `wntTopfunctionaris` is `false`. Neither field SHALL be derived or computed from any
other field.

#### Scenario: An employee is marked as topfunctionaris
@e2e tests/e2e/spec-coverage/wnt-disclosure-records.spec.ts

- **GIVEN** an `Employee` with `wntTopfunctionaris` unset (default `false`)
- **WHEN** HR sets `wntTopfunctionaris: true`
- **THEN** the field persists and `wntUitzonderingReden` remains null until explicitly set

#### Scenario: A transitional exemption is recorded
@e2e tests/e2e/spec-coverage/wnt-disclosure-records.spec.ts

- **GIVEN** a topfunctionaris `Employee` whose contract predates a norm reduction
- **WHEN** HR sets `wntUitzonderingReden: "overgangsrecht"`
- **THEN** the field persists distinctly from `ontheffing-minister` and from null

### Requirement: A new WntDisclosure schema SHALL record the annual WNT-verantwoording per topfunctionaris (REQ-WNT-002)

A new fragment `lib/Settings/register.d/hr-wnt.json` (`x-humaniq-fragment: hr-wnt`) SHALL declare
`WntDisclosure` (`x-schema-org: schema:Report`) with `employeeId` (`$ref: Employee`), `year` (string,
YYYY), `totalCompensation` (number), and `status` (enum `concept` \| `gepubliceerd`, default
`concept`), required `[employeeId, year, totalCompensation, status]`. Its
`configuration.x-openregister-lifecycle` SHALL declare `field: status`, `initial: concept`, and one
transition `publiceren` (concept → gepubliceerd), with no guard. The set of a given year's
`WntDisclosure` rows SHALL constitute that year's WNT-verantwoording; no separate aggregate report
schema SHALL be introduced.

#### Scenario: A disclosure is recorded and published
@e2e tests/e2e/spec-coverage/wnt-disclosure-records.spec.ts

- **GIVEN** a topfunctionaris `Employee` and a `WntDisclosure` for `year: "2026"` in status `concept`
- **WHEN** the `publiceren` transition is executed
- **THEN** the disclosure's `status` becomes `gepubliceerd`

#### Scenario: The annual report is the filtered set, not a separate object
@e2e tests/e2e/spec-coverage/wnt-disclosure-records.spec.ts (the filtered rows; the absence of an aggregate schema is not asserted)

- **GIVEN** three `WntDisclosure` rows for `year: "2026"` across three topfunctionarissen
- **WHEN** the `WntDisclosures` index page is filtered on `year: "2026"`
- **THEN** all three rows appear and no separate aggregate "annual report" object exists anywhere in
  the register

### Requirement: A corpus rule SHALL flag total compensation above the WNT norm without a valid transitional exemption (REQ-WNT-003)

`lib/Standards/rules/payroll.json` SHALL gain `nl-wnt-norm-overschrijding` under a new framework
slug `wnt-2013` (added to `lib/Standards/rules/SCHEMA.md`'s framework-examples list), anchored on
`WntDisclosure`, `severity: mandatory`, `machineCheckable: true`, sourced to WNT art. 2.3
(BWBR0032249). The predicate SHALL read the WNT-norm figure via the `TaxTables` accessor
`30-procent-regeling` adds for `parameters.dertigProcentRegeling.aftoppingsgrens` — it SHALL NOT
re-declare that figure in a second corpus file. The rule SHALL be a vacuous pass when the norm
accessor or leaf does not yet exist (the `30-procent-regeling` dependency has not landed), when the
referenced `Employee.wntTopfunctionaris` is not `true`, or when that employee's
`wntUitzonderingReden` is non-null. Otherwise it SHALL violate when `totalCompensation` exceeds the
norm's annual (`jaar`) figure. `RuleAuditService::buildRelatedContext()`'s existing `Employee.byId`
map SHALL gain `wntUitzonderingReden`. `RuleCatalogue::VERSION` SHALL be bumped.

#### Scenario: Compensation above norm without exemption is flagged
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/NlWntChecksTest.php (testOverNormTopfunctionarisWithoutExemptionIsFlagged, testRealRuleEngineFiresTheViolationForAnOverNormTopfunctionaris) (phpunit)

@e2e exclude covered by tests/Unit/Standards/NlWntChecksTest.php::testOverNormTopfunctionarisWithoutExemptionIsFlagged and tests/Unit/Standards/NlWntChecksTest.php::testRealRuleEngineFiresTheViolationForAnOverNormTopfunctionaris (phpunit): the audit rule runs through the real RuleEngine, no screen of its own

- **GIVEN** a topfunctionaris `Employee` with `wntUitzonderingReden: null` and a `WntDisclosure`
  whose `totalCompensation` exceeds the WNT norm's annual figure
- **WHEN** `occ humaniq:rules:audit` runs
- **THEN** an `nl-wnt-norm-overschrijding` violation is reported for that disclosure

#### Scenario: A valid transitional exemption clears the flag
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/NlWntChecksTest.php (testOverNormWithRecordedExemptionPasses) (phpunit)

@e2e exclude covered by tests/Unit/Standards/NlWntChecksTest.php::testOverNormWithRecordedExemptionPasses (phpunit): the audit rule runs through the real RuleEngine, no screen of its own

- **GIVEN** a topfunctionaris `Employee` with `wntUitzonderingReden: "overgangsrecht"` and a
  `WntDisclosure` whose `totalCompensation` exceeds the WNT norm's annual figure
- **WHEN** the audit runs
- **THEN** no `nl-wnt-norm-overschrijding` violation is reported for that disclosure

#### Scenario: Compensation at or below norm passes
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/NlWntChecksTest.php (testNormBoundaryIsTheRealTaxTablesAnnualLeaf) (phpunit)

@e2e exclude covered by tests/Unit/Standards/NlWntChecksTest.php::testNormBoundaryIsTheRealTaxTablesAnnualLeaf (phpunit): the audit rule runs through the real RuleEngine, no screen of its own

- **GIVEN** a topfunctionaris `Employee` with `wntUitzonderingReden: null` and a `WntDisclosure`
  whose `totalCompensation` is at or below the WNT norm's annual figure
- **WHEN** the audit runs
- **THEN** no `nl-wnt-norm-overschrijding` violation is reported for that disclosure

#### Scenario: A non-topfunctionaris employee's disclosure never violates

@e2e exclude covered by tests/Unit/Standards/NlWntChecksTest.php::testNonTopfunctionarisIsVacuousRegardlessOfCompensation (phpunit): the audit rule runs through the real RuleEngine, no screen of its own

- **GIVEN** a `WntDisclosure` whose referenced `Employee` has `wntTopfunctionaris: false`
- **WHEN** the audit runs
- **THEN** no `nl-wnt-norm-overschrijding` violation is reported for that disclosure, regardless of
  `totalCompensation`

#### Scenario: An unavailable norm degrades to a vacuous pass, never a fabricated figure
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlWntChecksNormSourceTest.php (testNoAvailableTableMakesTheCheckVacuous, testTheLegacyOracleIsVacuousWithoutATable) (phpunit)

@e2e exclude covered by tests/Unit/Standards/Checks/NlWntChecksNormSourceTest.php::testNoAvailableTableMakesTheCheckVacuous (phpunit): the audit rule runs through the real RuleEngine, no screen of its own

- **GIVEN** the `30-procent-regeling` `TaxTables` accessor for `dertigProcentRegeling` does not yet
  exist (that change has not landed)
- **WHEN** the audit runs
- **THEN** `nl-wnt-norm-overschrijding` reports no violations for any `WntDisclosure` — it SHALL NOT
  substitute a hardcoded or estimated norm figure

### Requirement: The WntDisclosures pages SHALL land as a sibling in the existing payroll menu group, with no new top-level menu (REQ-WNT-004)

`src/manifest.json` SHALL gain a `WntDisclosures` index page (columns `year`, `employeeId`,
`totalCompensation`, `status`) and a `WntDisclosureDetail` detail page with a `lifecycleActions`
widget exposing "Publiceren", both landing as sibling entries inside the existing `PayrollGroup`
menu alongside `PensionFilings` and `LoonaangifteFilings` — not a new top-level menu. `npm run
check:manifest` MUST pass.

#### Scenario: No new top-level menu is added

- **WHEN** the manifest menu is read after this change
- **THEN** the top-level menu count is unchanged and `WntDisclosures` appears as a sibling entry in
  the existing `PayrollGroup` menu

#### Scenario: The manifest stays valid

@e2e exclude covered by tests/validate-manifest.js (node): the npm run check:manifest gate validates the effective manifest against the app-manifest-v2 schema and exits 0

- **WHEN** `npm run check:manifest` runs
- **THEN** it exits 0

### Requirement: Seed data SHALL prove the exemption gate and the violation branch (REQ-WNT-005)

`lib/Settings/register.d/hr-seed.json` SHALL gain three topfunctionaris `Employee` seeds with
corresponding `WntDisclosure` rows for `year: "2026"`: one at or under the WNT norm with no
exemption (clean pass), one over the norm with `wntUitzonderingReden: "overgangsrecht"` (clean pass
via the exemption gate), and one over the norm with `wntUitzonderingReden: null` (the violation
branch). Every pre-existing seeded `Employee` SHALL keep `wntTopfunctionaris: false`.

#### Scenario: Idempotent seed
@e2e exclude covered by SeedIdempotencyTest::testEverySeedObjectCarriesASchemaAndASlug and ::testNoSlugIsSeededTwiceForOneSchema (OpenRegister's seed import finds each seed by schema + slug, so a second run updates instead of creating) (phpunit)
- **WHEN** the register Repair import runs twice
- **THEN** all three new `Employee` and `WntDisclosure` seed pairs exist exactly once

#### Scenario: The seed reproduces exactly one violation

- **GIVEN** the three seeded topfunctionarissen and their disclosures
- **WHEN** `occ humaniq:rules:audit` runs
- **THEN** exactly one `nl-wnt-norm-overschrijding` violation is reported

#### Scenario: The pre-existing seed population stays silent

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/NlWntChecksTest.php (testPreExistingSeedPopulationStaysSilent) (phpunit)

- **GIVEN** every pre-existing seeded `Employee` (all `wntTopfunctionaris: false`)
- **WHEN** the audit runs
- **THEN** no `nl-wnt-norm-overschrijding` violation is reported for any of them
