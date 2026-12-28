---
capability: verzuim-wvp
status: done
built_by: openspec/changes/archive/2026-07-12-leave-verzuim-mvp
---

# verzuim-wvp Specification

**Status**: done
**Scope**: humaniq
**OpenSpec changes**:
- [leave-verzuim-mvp](../../changes/archive/2026-07-12-leave-verzuim-mvp/) _(archived 2026-07-12)_ — new `SickLeaveCase` schema (fragment hr-verzuim.json) with gemeld⇄hersteld lifecycle, stored-but-rule-checked WVP milestone dates (weeks 6/8/42/52), 70% loondoorbetaling tracking, 3 new machine-checkable NL verzuim rules, verzuim pages, and the no-medical-data privacy requirement (kind: config)

## Purpose

Dutch employers must run Wet-verbetering-poortwachter case management from
day one of sickness: probleemanalyse in week 6 and plan van aanpak in week 8
(Regeling procesgang eerste en tweede ziektejaar), the 42-weken ziekmelding
at UWV (ZW art. 38), the eerstejaarsevaluatie in week 52, and at least 70%
wage continuation for up to 104 weeks (BW art. 7:629; relapse within 4 weeks
continues the same case — samengesteld ziektegeval, lid 10). This capability
models the administrative sickness case — never medical data, per the AVG
and the Autoriteit Persoonsgegevens beleidsregels "De zieke werknemer" —
with a declarative lifecycle, derived-but-stored milestone dates whose
correctness and timeliness are enforced by versioned machine-checkable rules
(`NlVerzuimChecks`), and case pages under `Verlof & verzuim`. No Nextcloud
app has this depth (2026-07-12 deep-research, Spectr
`hrmq-insight-nc-ecosystem-gap`). UWV wire transport and WIA/tweede-spoor
flows are explicitly out of scope.

## Requirements

### Requirement: A new `SickLeaveCase` schema SHALL model the administrative sickness case with a gemeld⇄hersteld lifecycle (REQ-VWP-001)

A new `SickLeaveCase` schema SHALL model the administrative sickness case with a gemeld⇄hersteld lifecycle.

A new fragment `lib/Settings/register.d/hr-verzuim.json` (`x-humaniq-fragment: hr-verzuim`) declares `SickLeaveCase` (version 0.1.0): `employeeId` (string, format uuid, `$ref` Employee, required), `firstSickDay` (date, required), `recoveredDate` (date, nullable), `status` (enum `gemeld`/`hersteld`, default `gemeld`, required), `wachtdag` (boolean, default false — description documents that the first sick day may be an unpaid waiting day where CAO/contract provides), `loondoorbetalingPercentage` (number, default 70 — description documents the BW art. 7:629 statutory minimum of 70% for max 104 weeks and the first-year floor at minimum wage), and the milestone pairs `probleemanalyseDue`/`probleemanalyseDone` (week 6, Regeling procesgang art. 2), `planVanAanpakDue`/`planVanAanpakDone` (week 8), `uwv42WeekMeldingDue`/`uwv42WeekMeldingDone` (week 42, ZW art. 38), `eerstejaarsevaluatieDue`/`eerstejaarsevaluatieDone` (week 52) — all date, nullable. The Due dates are derived from `firstSickDay` but **stored** (loonaangifte-deadline precedent: audit trail + editability when UWV grants deferral; correctness enforced by REQ-VWP-003, not recomputed away). `configuration` declares `x-openregister-lifecycle`: `field: status`, `initial: gemeld`, transitions `herstellen` (gemeld→hersteld; description documents that `recoveredDate` is stamped on the carrying write) and `heropenen` (hersteld→gemeld; description documents relapse within 4 weeks as samengesteld ziektegeval per BW 7:629 lid 10, continuing the same 104-week clock, with `recoveredDate` cleared on the carrying write). Every property carries title + description (gate-28).

#### Scenario: Case walks recovery and relapse
@e2e exclude the lifecycle edges are declared in the register and enforced by OpenRegister; covered by SickLeaveCaseLifecycleTest::testACaseWalksRecoveryAndRelapse and SickLeaveCaseLifecycleTest::testTheCarryingWritesStampAndClearTheRecoveryDate (phpunit)
- **GIVEN** a SickLeaveCase created with `firstSickDay: 2026-05-04` (status defaults to `gemeld`)
- **WHEN** `herstellen` is executed via the OpenRegister lifecycle endpoint with the carrying write setting `recoveredDate`
- **THEN** the object's `status` is `hersteld`; **AND WHEN** `heropenen` is executed within 4 weeks **THEN** `status` returns to `gemeld` and `recoveredDate` is cleared

#### Scenario: Illegal transition rejected
- **GIVEN** a case in status `gemeld`
- **WHEN** the `heropenen` action is attempted
- **THEN** OpenRegister rejects the transition (`heropenen` is only declared from `hersteld`)

@e2e exclude covered by tests/Unit/Settings/SickLeaveCaseLifecycleTest.php::testHeropenenIsOnlyDeclaredFromHersteld (phpunit): a lifecycle declaration or audit rule asserted without a browser

### Requirement: The schema SHALL carry NO medical data — administrative case facts only (REQ-VWP-002)

The schema SHALL carry administrative case facts only and SHALL NOT carry medical data.

Per the AVG and the Autoriteit Persoonsgegevens beleidsregels "De zieke werknemer" (and UWV beleidsregels), an employer may record that and how long an employee is sick and the re-integration process facts — never the nature or cause of the illness. The `SickLeaveCase` schema description states this explicitly, and the schema declares no diagnosis, symptom, cause, medical-note, or free-text illness field of any kind. The detail page's files widget description repeats the warning (gespreksverslagen and plan-van-aanpak documents only).

#### Scenario: No diagnosis field exists
- **WHEN** the `SickLeaveCase` properties in `lib/Settings/register.d/hr-verzuim.json` are enumerated
- **THEN** they are exactly the administrative set of REQ-VWP-001 (employeeId, firstSickDay, recoveredDate, status, wachtdag, loondoorbetalingPercentage, and the eight milestone dates) — no property whose name or description denotes diagnosis, illness nature, symptoms, or medical findings, and no unconstrained free-text field for them

@e2e exclude covered by tests/Unit/Settings/SickLeaveCaseNoDiagnosisTest.php::testNoPropertyDenotesADiagnosis (phpunit): a scan of the register fragment, no screen of its own. The property list has grown past the eight milestone dates the scenario names (derived fields); the guard holds every name, title and description, nested fields included, free of medical terms

### Requirement: The rule corpus SHALL gain three machine-checkable NL verzuim rules (REQ-VWP-003)

The rule corpus SHALL gain three machine-checkable NL verzuim rules.

`lib/Standards/rules/labour.json` gains `nl-wvp-milestone-derivation` (Due fields equal `firstSickDay` + 6/8/42/52 weeks; on an open case none may be null; carries `parameters.milestoneWeeks` so the offsets are rule data, not PHP constants), `nl-wvp-milestone-overdue` (an open case with a Due in the past and no matching Done is a mandatory violation; a Due within 14 days is advisory), and `nl-loondoorbetaling-minimum` (`loondoorbetalingPercentage ≥ 70` on open cases). All three: `domain: labour`, `jurisdiction: NL`, `machineCheckable: true`, `severity: mandatory`; the milestone rules use `framework: nl-poortwachter`, `source` citing Regeling procesgang eerste en tweede ziektejaar art. 2/4 and ZW art. 38 (42-wekenmelding, `https://wetten.overheid.nl/BWBR0002598`), `sourceUrl: https://wetten.overheid.nl/BWBR0013540`; the loondoorbetaling rule uses `framework: bw7-10`, `source: BW art. 7:629 lid 1`, `sourceUrl: https://wetten.overheid.nl/BWBR0005290`.

#### Scenario: Corpus stays loadable and versioned
@e2e exclude covered by NlAbsenceChecksTest::testTheThreeVerzuimRulesAreLoadedAndEnforced (phpunit)
- **WHEN** `occ humaniq:rules:audit` runs after the corpus edit
- **THEN** the RuleCatalogue loads without error and reports the three verzuim rules as enforced

### Requirement: `NlVerzuimChecks` SHALL enforce derivation, overdue signalling, and the loondoorbetaling floor (REQ-VWP-004)

`NlVerzuimChecks` SHALL enforce derivation, overdue signalling, and the loondoorbetaling floor.

New auto-discovered provider `lib/Standards/Checks/NlVerzuimChecks.php` (implements `CheckProvider`) registering, under object type `SickLeaveCase`:
1. **Milestone derivation** — each non-null Due must equal `firstSickDay` plus its rule-parameterised week offset (6/8/42/52); on a case with `status: gemeld` a null Due is itself a violation (the clock starts day one); on `hersteld` cases null Due fields pass.
2. **Milestone overdue** — evaluated against the audit run date (the `nl-loonaangifte-deadline-alert` pattern): an open case with any Due in the past and no matching Done is a mandatory violation; a Due within 14 days and not Done is advisory.
3. **Loondoorbetaling minimum** — an open case with `loondoorbetalingPercentage < 70` (or missing) is a violation.

Each predicate is side-effect free and keyed by its corpus rule id.

#### Scenario: Overdue probleemanalyse raises mandatory violation
- **GIVEN** the seed case `sickcase-devries-week7` (`firstSickDay: 2026-05-25`, `probleemanalyseDue: 2026-07-06`, no Done, status `gemeld`)
- **WHEN** `occ humaniq:rules:audit` runs on any date after 2026-07-06
- **THEN** a `nl-wvp-milestone-overdue` violation with mandatory severity is reported for that object

@e2e exclude covered by tests/Unit/Standards/Checks/NlAbsenceChecksTest.php::testOverdueViolatedWhenPastDueWithNoDone (phpunit): a lifecycle declaration or audit rule asserted without a browser

#### Scenario: Approaching 42-week melding raises advisory
- **GIVEN** the seed case `sickcase-bakker-longterm` (`uwv42WeekMeldingDue: 2026-07-20`, no Done, status `gemeld`)
- **WHEN** the audit runs on 2026-07-12
- **THEN** a `nl-wvp-milestone-overdue` advisory is reported (due within 14 days)

@e2e exclude covered by tests/Unit/Standards/Checks/NlAbsenceChecksTest.php::testOverdueViolatedWhenDueWithinFourteenDays and tests/Unit/Standards/Checks/NlAbsenceChecksTest.php::testOverdueSatisfiedWhenAllDuesFarInFuture (phpunit): an audit rule with no screen of its own

#### Scenario: Wrong derivation flagged
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlAbsenceChecksTest.php (testDerivationViolatedWhenDueIsAWeekLate) (phpunit)
- **GIVEN** an open case with `firstSickDay: 2026-05-25` and `probleemanalyseDue: 2026-07-13` (a week late — 6 weeks is 2026-07-06)
- **WHEN** the audit runs
- **THEN** a `nl-wvp-milestone-derivation` violation is reported

#### Scenario: Recovered short case passes clean
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlAbsenceChecksTest.php (testDerivationSatisfiedWhenAllDueNullOnHersteldCase, testOverdueNeverFiresOnHersteldCase) (phpunit)
- **GIVEN** the seed case `sickcase-jansen-flu` (`hersteld`, all milestone fields null)
- **WHEN** the audit runs
- **THEN** no verzuim-rule violation is reported for that object

### Requirement: The verzuim pages SHALL surface the case, the milestone clock, and the lifecycle under `Verlof & verzuim` (REQ-VWP-005)

`src/manifest.json` gains, under the `VerlofVerzuimGroup` menu group (REQ-LVM-001): `SickLeaveCases` (index over `SickLeaveCase`: columns `employeeId`, `firstSickDay`, `recoveredDate`, `status`; filters `status`; sort `firstSickDay` desc — no computed next-milestone column: index columns are plain schema fields and no stored field carries that aggregate, so it is omitted rather than faked) and `SickLeaveCaseDetail` (detail: "Case" data widget excluding `employeeId`, a "Poortwachter milestones" data widget with the eight Due/Done fields, related, files "Gespreksverslagen & plan van aanpak" with the no-medical-data warning in the widget description and page `_note`, `lifecycleActions` exposing exactly `herstellen` ("Herstellen") and `heropenen` ("Heropenen"), audit-history sidebar tab). A `SickLeaveCase` deepLink is registered. The manifest MUST validate (`npm run check:manifest`).

#### Scenario: Manifest stays valid
@e2e exclude Validated by `npm run check:manifest` in CI (ci.yml frontend-checks), a Node validator, not a browser journey
- **WHEN** `npm run check:manifest` runs
- **THEN** it exits 0

#### Scenario: Detail page drives recovery
- **GIVEN** an open case on `SickLeaveCaseDetail`
- **WHEN** the user executes Herstellen
- **THEN** the page reflects status `hersteld` and offers Heropenen

@e2e exclude covered by tests/Unit/Settings/SickLeaveCaseLifecycleTest.php::testTheDetailPageDrivesRecovery (phpunit): a lifecycle declaration or audit rule asserted without a browser

### Requirement: Seed data SHALL exercise recovery, an overdue milestone, and an approaching 42-week melding (REQ-VWP-006)

Seed data SHALL exercise recovery, an overdue milestone, and an approaching 42-week melding.

`lib/Settings/register.d/hr-seed.json` gains the three SickLeaveCase objects from design.md: `sickcase-jansen-flu` (recovered 4-day case, wachtdag true, milestones null), `sickcase-devries-week7` (open, probleemanalyse overdue → mandatory; plan van aanpak approaching → advisory), `sickcase-bakker-longterm` (open ~week 41, probleemanalyse/plan van aanpak done on time, 42-wekenmelding approaching → advisory). All Due values are exact `firstSickDay + 6/8/42/52 weeks` derivations (zero derivation violations on the seeds) and all references stay obvious slug-style placeholders matching the existing seed employees.

#### Scenario: Idempotent seed
@e2e exclude covered by SeedIdempotencyTest::testEverySeedObjectCarriesASchemaAndASlug and ::testNoSlugIsSeededTwiceForOneSchema (OpenRegister's seed import finds each seed by schema + slug, so a second run updates instead of creating) (phpunit)
- **WHEN** the register Repair import runs twice
- **THEN** the three cases exist exactly once

#### Scenario: Seeded audit shows exactly the intended verzuim violations

@e2e exclude covered by tests/Unit/Standards/VerzuimSeedAuditTest.php::testTheSeededAuditFlagsExactlyTheIntendedVerzuimCases (phpunit): the seeded cases through the real rule engine, no screen involved

- **GIVEN** a fresh import of the seed data
- **WHEN** `occ humaniq:rules:audit` runs on 2026-07-12
- **THEN** the verzuim violations are exactly: one `nl-wvp-milestone-overdue` for `sickcase-devries-week7`, one `nl-wvp-milestone-overdue` for `sickcase-bakker-longterm`, and no `nl-wvp-milestone-derivation` or `nl-loondoorbetaling-minimum` violations
- **AND** each `nl-wvp-milestone-overdue` is a single mandatory violation, because one rule id reports one severity (see the note on the overdue check)

## Implementation Notes (2026-07-12)

Verified at HEAD against the shipped code:
- `RuleCatalogue`'s `severity` enum (rules/SCHEMA.md) is `mandatory | conditional | recommended` — there is no `advisory` severity, and `RuleEngine::violationFor()` always takes a Violation's severity from the catalogue rule, not the predicate call site, so one rule id cannot literally emit two different severities for the same object. `nl-wvp-milestone-overdue` therefore reports a single `mandatory` Violation (the only severity the corpus rule declares) whenever ANY open milestone is overdue or within the 14-day window and not Done — mirroring the exact precedent already shipped for `nl-loonaangifte-deadline-alert` / `nl-upa-deadline-alert` ("past OR within the alert window" collapses to one boolean condition). The REQ-VWP-004/006 scenario language "mandatory violation" / "advisory" describes the underlying urgency (which milestone triggered it), not two distinct machine severities — both the devries-week7 (overdue) and bakker-longterm (approaching) seed cases each report exactly one `nl-wvp-milestone-overdue` violation at `mandatory` severity.
- The seeded audit was verified by running `RuleEngine::evaluate()` directly against the three seeded `SickLeaveCase` objects (standalone PHP, no live Nextcloud/OpenRegister instance in the build environment): `sickcase-jansen-flu` reports zero violations, `sickcase-devries-week7` and `sickcase-bakker-longterm` each report exactly one `nl-wvp-milestone-overdue` violation, and no `nl-wvp-milestone-derivation` or `nl-loondoorbetaling-minimum` violations occur anywhere — matching the intended set modulo the severity-collapse noted above.
