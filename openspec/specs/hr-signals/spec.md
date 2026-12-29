---
capability: hr-signals
status: done
built_by: openspec/changes/archive/2026-07-13-hr-signals
---

# hr-signals Specification

**Status**: done
**Scope**: humaniq
**OpenSpec changes**:
- [hr-signals](../../changes/archive/2026-07-13-hr-signals/) _(archived 2026-07-13)_ — corpus-first HR-moment signalling: `nl-signaal-contract-verloopt` (temporary contract ending ≤60 days, no successor — advisory) + `nl-aanzegtermijn-bewaking` (BW 7:668 lid 1, mandatory) with the new `aanzegdOn` field, `NlSignalChecks` + the `signals` audit context, the 'Aflopende contracten' dashboard widget, and one intended-violation seed (kind: config)
- [hrmq-dashboard-steering-indicators](../../changes/hrmq-dashboard-steering-indicators/) — **Status**: in-progress — modifies REQ-SIG-005: the 'Aflopende contracten' signal folds into the Dashboard's merged Obligations list instead of a dedicated widget; the rule, the 60-day window, and REQ-SIG-001–004/006 are unchanged
- [matrix-rows-without-a-requirement](../../changes/archive/2026-11-21-matrix-rows-without-a-requirement/) _(archived 2026-11-21)_ — adds the requirements above that the HR matrix rows named without one

## Purpose

Stop temporary contracts from lapsing unnoticed (Spectr `hrmq-canon-hr-signals`,
3/9 competitor coverage): the rule corpus signals a temporary contract ending
within 60 days that has no successor, and enforces the statutory aanzegplicht
(written notice one month before the end of a ≥6-month fixed term, BW 7:668 —
missed notice costs up to a month's wage). Investigated-at-HEAD boundaries:
proeftijd and WML signals were deliberately NOT added — `nl-onboarding-
proeftijd-bewaking` and `nl-minimumloon-2026`/`nl-minimumuurloon-wet` already
machine-check them. Push notifications (`x-openregister-notifications`),
ketenregeling chain counting, and aanzegbrief generation are explicitly out of
scope.

## Requirements

### Requirement: The corpus signals expiring temporary contracts (REQ-SIG-001)

`lib/Standards/rules/labour.json` SHALL gain `nl-signaal-contract-verloopt` (domain `labour`, jurisdiction `NL`, new framework slug `hr-signals` — added to SCHEMA.md's framework examples —, severity `recommended`, `machineCheckable: true`, `parameters: {"windowDays": 60}`): a temporary `EmploymentContract` whose `endDate` falls within the next 60 days and that has no successor contract for the same employee SHALL be reported as an advisory violation. A successor is another contract for the same `employeeId` with a later `startDate` and an `endDate` that is empty or later than this contract's. Contracts outside the window (permanent/agency/minijob, open-ended, further out than 60 days, or already expired) SHALL pass vacuously. This change SHALL NOT add proeftijd or minimum-wage rules: `nl-onboarding-proeftijd-bewaking` and `nl-minimumloon-2026`/`nl-minimumuurloon-wet` already machine-check those concerns (investigated at HEAD; recorded in the proposal).

#### Scenario: Expiring contract without successor is flagged

- GIVEN a temporary contract ending 19 days from today with no other contract for the same employee
- WHEN `occ humaniq:rules:audit` runs
- THEN the contract is reported with an `nl-signaal-contract-verloopt` violation at severity `recommended`

@e2e exclude covered by tests/Unit/Standards/Checks/NlSignalChecksTest.php::testContractVerloeptViolatedWhenNoSuccessorExists and tests/Unit/Settings/SignalRuleSeverityTest.php::testTheSignalRulesCarryTheDocumentedSeverity (phpunit): an audit rule or declaration asserted without a browser

#### Scenario: A successor clears the signal

- GIVEN the same expiring contract plus a second contract for the same employee starting after it (endDate empty)
- WHEN the audit runs
- THEN no `nl-signaal-contract-verloopt` violation is reported for either contract

@e2e exclude covered by tests/Unit/Standards/Checks/NlSignalChecksTest.php::testContractVerloeptSatisfiedWhenOpenEndedSuccessorExists (phpunit): an audit rule or declaration asserted without a browser

#### Scenario: Expired and far-future contracts stay silent
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlSignalChecksTest.php (testContractVerloeptSatisfiedAtDaySixtyOneOutsideWindow, testContractVerloeptSatisfiedWhenAlreadyExpired) (phpunit)

- GIVEN a temporary contract that ended last month and another ending 120 days from today
- WHEN the audit runs
- THEN neither is reported by `nl-signaal-contract-verloopt`

### Requirement: The corpus enforces the statutory aanzegtermijn (REQ-SIG-002)

`labour.json` SHALL gain `nl-aanzegtermijn-bewaking` (domain `labour`, jurisdiction `NL`, framework `bw7-10`, source BW art. 7:668 lid 1, `sourceUrl: https://wetten.overheid.nl/BWBR0005290`, severity `mandatory`, `machineCheckable: true`, `effectiveDate: "2015-01-01"`, `parameters: {"minContractMonths": 6, "noticeMonths": 1}`): a live (not yet expired) temporary contract with a fixed term of six months or longer whose aanzeg deadline (`endDate` minus one month) has passed SHALL violate unless `aanzegdOn` is recorded on or before that deadline. Contracts shorter than six months, non-temporary contracts, contracts whose deadline has not yet passed, and contracts already past their `endDate` SHALL pass vacuously — the rule statement SHALL state this monitoring-window scope explicitly. `RuleCatalogue::VERSION` SHALL bump for the corpus change (bumped `2026-07.8` → `2026-07.9` — round-3 fleet activity had already advanced the version past the design's assumed starting point).

#### Scenario: Missed aanzegging on a live contract

- GIVEN a temporary contract 2025-09-01 → 2026-08-01 with `aanzegdOn: null` audited on 2026-07-13
- WHEN the audit runs
- THEN an `nl-aanzegtermijn-bewaking` violation at severity `mandatory` is reported (deadline 2026-07-01 passed without aanzegging)

@e2e exclude covered by tests/Unit/Standards/Checks/NlSignalChecksTest.php::testAanzegtermijnViolatedWhenDeadlineMissedAndNotRecorded and tests/Unit/Settings/SignalRuleSeverityTest.php::testTheSignalRulesCarryTheDocumentedSeverity (phpunit): an audit rule or declaration asserted without a browser

#### Scenario: Timely aanzegging passes
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlSignalChecksTest.php (testAanzegtermijnSatisfiedWhenAanzegdOnIsTimely) (phpunit)

- GIVEN the same contract with `aanzegdOn: "2026-06-25"`
- WHEN the audit runs
- THEN no `nl-aanzegtermijn-bewaking` violation is reported

#### Scenario: Short fixed terms are out of scope
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlSignalChecksTest.php (testAanzegtermijnSatisfiedForShortFixedTermUnderSixMonths) (phpunit)

- GIVEN a temporary contract of five months whose deadline would have passed
- WHEN the audit runs
- THEN the contract passes `nl-aanzegtermijn-bewaking` vacuously (the aanzegplicht applies from six months)

### Requirement: EmploymentContract records the aanzegging date (REQ-SIG-003)

`EmploymentContract` (`lib/Settings/register.d/hr-objects.json`) SHALL gain the nullable property `aanzegdOn` (string, format date, title and description present per the gate-28 discipline; the description SHALL name BW 7:668 lid 1 and the one-month deadline). The schema version SHALL bump 0.1.0 → 0.2.0 and the register `info.version` (`lib/Settings/humaniq_register.json`) SHALL bump (bumped `0.6.0` → `0.7.0` — recent merges had already advanced the register past the design's assumed `0.5.0` start). No lifecycle, boolean flag, or workflow SHALL accompany the field — it records the fact needed by REQ-SIG-002, nothing more.

#### Scenario: Field validates after re-import
@e2e exclude covered by DocumentSchemasDeclarationTest::testTheAanzegdOnFieldIsAnOptionalNullableDate (phpunit)

- GIVEN the register import runs on the bumped fragment
- WHEN an `EmploymentContract` is written with `aanzegdOn: "2026-06-25"`
- THEN it validates, and a contract without the field remains valid (nullable, not required)

### Requirement: NlSignalChecks enforces both rules through a signals audit context (REQ-SIG-004)

A NEW provider `lib/Standards/Checks/NlSignalChecks.php` SHALL register both predicates under object type `EmploymentContract` (RuleEngine merges providers per type additively, so the existing `NlPayrollChecks`/`NlDocumentChecks` contract checks are unaffected). The successor check SHALL be cross-object via a new `RuleAuditService::buildSignalsContext()` wired into `audit()`: `$context['signals']['contractsByEmployeeId']` maps each `employeeId` to the FULL list of its contracts (`{id, type, startDate, endDate}`) — a new index, because the existing `related.EmploymentContract.byEmployeeId` keeps only the last-loaded contract and cannot see siblings. The index SHALL degrade to empty when the schema is absent, and the predicates SHALL stay pure `fn(array $o, array $context): bool` using the `new \DateTimeImmutable('today')` time convention.

#### Scenario: Provider is auto-discovered and coverage rises
@e2e exclude covered by tests/Unit/Service/RuleAuditServiceTest.php::testTheSignalProviderIsDiscoveredAndCountedInTheAuditHeader (phpunit): the audit header reads RuleCatalogue::VERSION and counts the enforceable rules, which include nl-signaal-contract-verloopt and nl-aanzegtermijn-bewaking

- GIVEN the new provider and corpus rows
- WHEN `occ humaniq:rules:audit` prints its coverage header
- THEN `enforceableRules` includes both new rule ids and the catalogue version reads the bumped `RuleCatalogue::VERSION`

#### Scenario: Sibling awareness comes from the context, not re-querying
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlSignalChecksTest.php (testContractVerloeptSatisfiedWhenOpenEndedSuccessorExists) (phpunit)

- GIVEN two contracts for one employee evaluated by the successor predicate
- WHEN the predicate runs
- THEN it resolves the sibling exclusively from `$context['signals']['contractsByEmployeeId']` (unit-testable with a hand-built context, no register access)

### Requirement: The dashboard shows 'Aflopende contracten' (REQ-SIG-005)

The existing `Dashboard` page in `src/manifest.json` SHALL surface the expiring-temporary-contract
signal as rows in the Obligations `object-table` widget (`humaniq-dashboard-steering-indicators`
REQ-DSI-008), not as a dedicated full-width `object-table` widget. The underlying filter SHALL be
unchanged: `EmploymentContract` records with `type: "temporary"` and `endDate` within the next 60
days, columns `employeeId`/`endDate`/`aanzegdOn` equivalent data, `rowRoute: EmploymentContractDetail`.
The 60-day window SHALL stay in sync with `nl-signaal-contract-verloopt`'s
`parameters.windowDays` (`lib/Standards/rules/labour.json`) exactly as before — a window change
still touches both. `npm run check:manifest` SHALL stay green.

#### Scenario: Widget lists the expiring seed contract
@e2e exclude covered by tests/Unit/Service/ObligationsServiceTest.php::testTheSeededExpiringContractIsAnObligationOpeningItsDetailPage (phpunit): the Obligations rows come from one endpoint, asserted on the seeded contract, no browser needed

- GIVEN the seeded data on a day inside the seed window
- WHEN the Dashboard renders
- THEN the Obligations list includes a row for `contract-devries-tijdelijk` with its `endDate`, and activating the row opens `EmploymentContractDetail` — no separate "Aflopende contracten" widget exists on the page

#### Scenario: Manifest stays valid
@e2e exclude Validated by `npm run check:manifest` in CI (ci.yml frontend-checks), a Node validator, not a browser journey

- WHEN `npm run check:manifest` runs
- THEN it exits 0 with the Dashboard's six-widget layout present and no `dash-expiring-contracts` widget id remaining

### Requirement: One seed exercises both signals at the seed anchor (REQ-SIG-006)

`lib/Settings/register.d/hr-seed.json` SHALL gain exactly one `EmploymentContract` seed `contract-devries-tijdelijk` (`employeeId: "employee-devries"`, `type: "temporary"`, `startDate: "2025-09-01"`, `endDate: "2026-08-01"`, `aanzegdOn: null`, `awfTariff: "high"`, `hourlyWage: 21.00`, `hoursPerWeek: 32`, `writtenContract: true`, plus the jurisdiction-neutral booleans the existing contract seeds carry). At the seed-corpus reference date (≈ 2026-07-13, the 2026-07/08 anchor) the seeded audit SHALL report exactly one `nl-signaal-contract-verloopt` and one `nl-aanzegtermijn-bewaking` violation, both on this contract, and SHALL NOT regress any pre-existing rule (verified in design: Awf tariff matches expected `high`, wage above WML, temporary passes `nl-contract-schriftelijk` vacuously, no `Onboarding` seed references `employee-devries`).

#### Scenario: Seeded audit shows the intended violations

- GIVEN a fresh register import on 2026-07-13
- WHEN `occ humaniq:rules:audit` runs
- THEN `contract-devries-tijdelijk` carries exactly the two new violations and every other seeded object reports the same results as before this change

@e2e exclude covered by tests/Unit/Service/RuleAuditServiceTest.php::testSeededSignalsDataFlagsExactlyTheIntendedTwoViolations (phpunit): the seeded fixture shapes run through the real audit, no screen involved

### Requirement: HR SHALL be signalled before a probation period ends (REQ-SIG-007)

A contract with a `proeftijdEndDate` SHALL raise an advisory signal from 14 days before that
date until it passes. The signal SHALL name the employee, the contract and the end date. It
SHALL show on the Dashboard obligations list beside expiring contracts.

Rows: `ppl-contract-expiry-signal` (humaniq matrix).

#### Scenario: A probation period ends next week
@e2e exclude covered by tests/Unit/Standards/Checks/NlSignalChecksTest.php::testProeftijdEindigtIsRaisedOnlyWithinFourteenDays and tests/Unit/Service/ObligationsServiceTest.php::testAProbationPeriodEndingWithinFourteenDaysIsAnObligation (phpunit): the check raises the signal 10 days out, and the obligations list carries it with the date

- **GIVEN** a contract whose `proeftijdEndDate` is 10 days from today
- **WHEN** `occ humaniq:rules:audit` runs
- **THEN** the contract carries an advisory probation-end signal with that date
- **AND** the Dashboard obligations list shows it

#### Scenario: A probation period that ended raises nothing

@e2e exclude Audit rule with no journey of its own; verified by NlSignalChecksTest (ended probation raises nothing).
- **GIVEN** a contract whose `proeftijdEndDate` was yesterday
- **WHEN** the audit runs
- **THEN** no probation-end signal is reported for that contract
