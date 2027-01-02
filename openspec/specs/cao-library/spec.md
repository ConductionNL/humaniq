---
capability: cao-library
status: done
built_by: openspec/changes/archive/2026-07-14-cao-library
---

# cao-library Specification

**Status**: done
**Scope**: humaniq (kind: config+code; `depends_on: [payroll-core-engine]`)
**OpenSpec changes**:
- [cao-library](../../changes/archive/2026-07-14-cao-library/) _(archived 2026-07-14)_ — the
  versioned CAO (collectieve arbeidsovereenkomst) corpus (`lib/Standards/cao/{cao-id}.json`,
  `{value, source, verified}` leaves) + `CaoRegistry` loader (mirroring `TaxTables` /
  `RuleCatalogue`), the contract→CAO reference (`EmploymentContract.cao` redefined + new
  `caoSchaal`), two machine-checkable below-CAO-minimum audit checks (`nl-cao-minimumloon-schaal`
  on salary, `nl-cao-verlof-minimum` on leave) enforced by the auto-discovered `NlCaoChecks`
  provider with placeholder-aware predicates, the `RuleAuditService` `cao.*` cross-object context
  enrichment, the idempotent seed of the read-only `Cao` display objects (via `SeedsObjects` +
  the new `UpsertsObjects` upsert-by-`caoId` capability), and the read-only `Caos` / `CaoDetail`
  reference pages — three MVP CAOs (`cao-generiek` verified anchor, `cao-metaal-techniek` /
  `cao-horeca` placeholder-marked).
- [cao-sector-datasets](../../changes/archive/2026-07-17-cao-sector-datasets/) _(archived
  2026-07-17)_ — six additional sector CAOs in the existing corpus leaf shape (`cao-rijk`,
  `cao-gemeenten`, `cao-onderwijs-po`, `cao-onderwijs-vo`, `cao-ziekenhuizen`, `cao-zorg-vvt`),
  exercising the data-only extension path `cao/SCHEMA.md` already documents: `CaoRegistry::VERSION`
  bumped, zero lines changed in `CaoRegistry`, `NlCaoChecks`, `RuleAuditService`, `RuleCatalogue`,
  `hr-objects.json`, `hr-cao.json` or `src/manifest.json`. `cao-rijk`'s IKB (16.50%/min
  €452/mo/64u) and 36u/week `workingTime` are the one directly-fetched, `verified: true` anchor in
  this batch (`caorijk.nl`, retrieved 2026-07-17); every other leaf across all six CAOs ships
  `verified: false` + `placeholder: true` + `checkAgainst`, per the `cao-metaal-techniek`/
  `cao-horeca` precedent. Named, explicitly out-of-scope gaps: IKB accrual/spend ledgers, an ORT
  (onregelmatigheidstoeslag) time-segmentation engine, FWG-3.0-score-to-schaal derivation,
  periodiek/trede auto-progression, and multi-version CAO history with retroactive
  recalculation — none built here (see the archived change's design.md "Named gaps").

## Purpose

Turns the payroll engine into a *compliance* engine by giving the audit something sector-specific
to check a contract against. A maintained CAO library is table-stakes in every NL payroll
competitor (AFAS 200+, Employes 35+, Nmbrs, Loket.nl); the 2026-07-12/13 market research ranked
"no CAO support" as a headline gap. A CAO ships the same way tax-year parameters do — as a
versioned, source-cited corpus in code — because a CAO is the same kind of fact (a sector ruleset,
identical for every tenant, changing only with the CAO-tekst). Placeholder figures are advisory
(never a false mandatory violation) until a maintainer confirms them against the official
CAO-tekst; the `cao-generiek` WML-derived anchor is verified and proves the check path end-to-end.

## Requirements

### Requirement: The CAO corpus SHALL be loadable, versioned code data with sourced leaves (REQ-CAO-001)

CAOs SHALL ship as versioned static data — one JSON file per CAO under `lib/Standards/cao/` — loaded
and merged by a read-only `lib/Standards/CaoRegistry.php` (pure PHP, zero Nextcloud dependencies,
memoised glob, no per-object IO), mirroring `TaxTables` / `RuleCatalogue`. Each CAO SHALL carry `id`,
`name`, `sector`, `version`, `effectiveDate` and the leaf groups `payScales` (schaal → minimum
maandloon), `allowances`, `leaveEntitlement` (statutory + bovenwettelijk vakantiedagen) and
`workingTime`. Every value SHALL be a `{value, source, verified}` leaf (the `nl-2026.json` discipline);
a figure not confirmed against the CAO-tekst SHALL carry `verified: false` + `placeholder: true` +
`checkAgainst`. `CaoRegistry` SHALL expose `availableCaos()`, `get(caoId)`, and the resolvers
`minMaandloonCents(caoId, schaal)` and `minLeaveHours(caoId, contractHoursPerWeek)` — both returning
`null` when the CAO/scale is unknown OR the underlying leaf is `verified:false`/`placeholder:true`.
`CaoRegistry::VERSION` SHALL be bumped on any corpus change (adding a further sector CAO — e.g. a
seventh CAO beyond the current nine — follows the identical data-only path: a new `cao/{id}.json`
file plus a `VERSION` bump, no other file changed). `schaal` (the `payScales.value` key) is an
opaque string never parsed by the loader, so it MAY use any sector-specific naming convention
(numeric BBRA/VNG schalen, onderwijs letter-schalen, FWG-functiegroep ids) without a loader change.
At least the MVP CAOs `cao-generiek` (statutory-floor baseline, verified), `cao-metaal-techniek`
and `cao-horeca` (concrete sectors, placeholder-marked where unverified), plus the six sector CAOs
`cao-rijk`, `cao-gemeenten`, `cao-onderwijs-po`, `cao-onderwijs-vo`, `cao-ziekenhuizen` and
`cao-zorg-vvt` (cao-sector-datasets, placeholder-marked except `cao-rijk`'s IKB/`workingTime`
leaves) SHALL ship.

#### Scenario: The corpus loads and resolves a verified minimum
@e2e exclude a registry lookup with no screen; covered by CaoRegistryTest::testMinMaandloonCentsResolvesVerifiedAnchor, CaoRegistryTest::testAvailableCaosListsAllNineCaosIncludingTheSixSectorCaos and CaoRegistryTest::testSourcedSectorCaosCarryVersionAndEffectiveDate (phpunit)
- **GIVEN** the `cao-generiek` corpus file with a `verified: true` `payScales` leaf
- **WHEN** `CaoRegistry::minMaandloonCents('cao-generiek', <scale>)` is called
- **THEN** it returns the scale's minimum maandloon in integer cents, and `availableCaos()` lists all
  nine CAOs (`cao-generiek`, `cao-metaal-techniek`, `cao-horeca`, `cao-rijk`, `cao-gemeenten`,
  `cao-onderwijs-po`, `cao-onderwijs-vo`, `cao-ziekenhuizen`, `cao-zorg-vvt`) with their
  `version`/`effectiveDate`

#### Scenario: A placeholder figure resolves to null (advisory)
@e2e exclude covered by CaoRegistryTest::testMinMaandloonCentsReturnsNullForPlaceholderScale and testEveryCorpusFileIsWellFormedAndSourced (checkAgainst on every unverified leaf) (phpunit)
- **GIVEN** the `cao-metaal-techniek` corpus with a `payScales` leaf marked `verified: false` /
  `placeholder: true`
- **WHEN** `CaoRegistry::minMaandloonCents('cao-metaal-techniek', <scale>)` is called
- **THEN** it returns `null` so the pay-scale check treats the scale as advisory, and the leaf still
  carries a `checkAgainst` naming the official loontabel to confirm

#### Scenario: A sector-specific scale identifier resolves like any other (cao-sector-datasets)
@e2e exclude covered by CaoRegistryTest::testFwgFunctiegroepScaleIdentifierResolvesLikeAnyOtherSchaal (phpunit)
- **GIVEN** `cao-ziekenhuizen.json` with a `payScales.value` keyed by FWG-functiegroep ids (e.g.
  `"FWG-40"`), placeholder-marked
- **WHEN** `CaoRegistry::minMaandloonCents('cao-ziekenhuizen', 'FWG-40')` is called
- **THEN** the lookup succeeds exactly as it would for a letter or numeric schaal key (no
  schaal-format validation) and returns `null` because the leaf is unverified/placeholder

### Requirement: An employment contract SHALL reference its CAO (REQ-CAO-002)

`EmploymentContract` (register.d `hr-objects.json`) SHALL carry a `cao` field referencing a CAO `id`
in the library (the existing free-text `cao` string redefined, description pointing at the corpus) and
a nullable `caoSchaal` field naming the pay scale within that CAO. A contract MAY name a CAO without a
scale; the reference SHALL be a plain scalar link (no new schema), resolvable through `CaoRegistry`.

#### Scenario: A contract links to a library CAO and scale
@e2e exclude covered by tests/Unit/Standards/CaoRegistryTest.php::testGetResolvesKnownCaoAndNullForUnknown and tests/Unit/Standards/Checks/NlCaoChecksTest.php::testSalaryBelowVerifiedMinimumRaisesMandatoryViolation (phpunit): the Then is decided server-side and the test asserts it on the service, guard or declaration result the page shows verbatim
@e2e exclude covered by NlCaoConfirmedLeafTest::testAConfirmedMinimumIsEnforcedWithNoCodeChange with data set 'cao-metaal-techniek B' and ::testTheContractScaleSelectsItsOwnMinimum (phpunit)
- **GIVEN** an `EmploymentContract` with `cao: "cao-metaal-techniek"` and `caoSchaal: "B"`
- **WHEN** the contract is read
- **THEN** `cao` resolves through `CaoRegistry::get()` to the CAO ruleset and `caoSchaal` selects the
  scale used by the pay-scale check

#### Scenario: A contract with no CAO is out of scope
@e2e exclude covered by NlCaoChecksTest::testNullCaoOrScaleIsVacuous and testLeaveVacuousWhenNoCaoOrPlaceholderCao (phpunit)
- **GIVEN** an `EmploymentContract` with a null `cao`
- **WHEN** the CAO checks run
- **THEN** neither below-CAO check reports a violation for it (vacuous pass)

### Requirement: Salary below the contract's CAO minimum scale SHALL be a violation (REQ-CAO-003)

The system SHALL enforce the corpus rule `nl-cao-minimumloon-schaal` (`lib/Standards/rules/payroll.json`,
EmploymentContract, `severity: mandatory`, `machineCheckable: true`) via `NlCaoChecks`. The predicate
SHALL be a vacuous pass when `cao` is null/unknown, `caoSchaal` is null, or
`CaoRegistry::minMaandloonCents` returns `null` (unverified/placeholder scale). Otherwise it SHALL
resolve the owning employee's `grossMonthlySalary` via the `cao.employeesById` audit context (enriched
in `RuleAuditService::audit()`, the `payroll.runsById` precedent) and require
`round(grossMonthlySalary × 100) ≥ minMaandloonCents`. A salary below the CAO minimum SHALL raise the
violation.

#### Scenario: Below the verified CAO minimum raises a mandatory violation
@e2e exclude covered by NlCaoChecksTest::testSalaryBelowVerifiedMinimumRaisesMandatoryViolation, the rule engine the audit runs (phpunit)
- **GIVEN** a contract `cao: "cao-generiek"`, `caoSchaal` set, whose employee's `grossMonthlySalary`
  is below the CAO's verified minimum maandloon for that scale
- **WHEN** `occ humaniq:rules:audit` runs
- **THEN** a mandatory `nl-cao-minimumloon-schaal` violation is reported for that contract

#### Scenario: At or above the minimum passes; a placeholder scale is advisory
@e2e exclude covered by NlCaoChecksTest::testSalaryAtOrAboveMinimumPasses and testPlaceholderScaleIsAdvisory (phpunit)
- **GIVEN** one contract at/above its `cao-generiek` verified minimum and one contract on a
  `placeholder`-marked `cao-metaal-techniek` scale
- **WHEN** the audit runs
- **THEN** neither contract reports a `nl-cao-minimumloon-schaal` violation (the first meets the
  minimum; the second is advisory because the scale figure is unverified)

#### Scenario: A verified minimum on any new sector CAO is enforced without a code change (cao-sector-datasets)
@e2e exclude covered by NlCaoConfirmedLeafTest::testAConfirmedMinimumIsEnforcedWithNoCodeChange, which flips the real corpus leaf to verified in memory and drives the unchanged RuleEngine, with the shipped placeholder corpus as control (phpunit)
- **GIVEN** a maintainer confirms `cao-rijk`'s `payScales` leaf against the official BBRA loontabel
  and flips it to `verified: true`, and a contract `cao: "cao-rijk"`, `caoSchaal` set, whose
  employee's `grossMonthlySalary` is below that confirmed minimum
- **WHEN** `occ humaniq:rules:audit` runs
- **THEN** a mandatory `nl-cao-minimumloon-schaal` violation is reported, with zero lines of
  `NlCaoChecks`/`RuleAuditService`/rule-catalogue code changed to make this happen

### Requirement: Leave entitlement below the contract's CAO minimum SHALL be a violation (REQ-CAO-004)

The system SHALL enforce the corpus rule `nl-cao-verlof-minimum` (`lib/Standards/rules/labour.json`,
LeaveBalance, `severity: mandatory`, `machineCheckable: true`) via `NlCaoChecks`. The predicate
SHALL be a vacuous pass when `leaveType` is not the statutory annual type (`holiday` on the
LeaveBalance schema — the Dutch `vakantie`), when no CAO resolves for the employee
(`cao.caoByEmployeeId` audit context), or when `CaoRegistry::minLeaveHours` returns `null`
(unverified). Otherwise it SHALL require
`entitledHours + bovenwettelijkHours ≥ minLeaveHours(cao, contractHoursPerWeek)`. Entitlement below
the CAO minimum SHALL raise the violation.

#### Scenario: Leave below the verified CAO minimum raises a violation
@e2e exclude covered by NlCaoChecksTest::testLeaveBelowVerifiedMinimumRaisesMandatoryViolation, with testLeaveAtOrAboveMinimumPasses as the control (phpunit)
- **GIVEN** a `LeaveBalance` (`leaveType: "holiday"`) whose employee's active contract is
  `cao: "cao-generiek"`, and whose `entitledHours + bovenwettelijkHours` is below the CAO's verified
  minimum for the contract's `contractHoursPerWeek`
- **WHEN** the audit runs
- **THEN** a mandatory `nl-cao-verlof-minimum` violation is reported for that balance

#### Scenario: A non-annual balance is out of scope
@e2e exclude covered by NlCaoChecksTest::testNonHolidayLeaveTypeIsVacuous (phpunit)
- **GIVEN** a `LeaveBalance` with `leaveType` other than `holiday` (e.g. a special-leave type)
- **WHEN** the audit runs
- **THEN** no `nl-cao-verlof-minimum` violation is reported (vacuous pass)

#### Scenario: A placeholder leave minimum on any new sector CAO never raises a violation (cao-sector-datasets)
@e2e exclude covered by NlCaoChecksTest::testEachNewSectorCaoLeaveBalanceIsVacuous (phpunit)
- **GIVEN** a `LeaveBalance` (`leaveType: "holiday"`) whose employee's active contract is
  `cao: "cao-zorg-vvt"`, whose `leaveEntitlement` leaf is `verified: false` / `placeholder: true`
- **WHEN** the audit runs regardless of `entitledHours + bovenwettelijkHours`
- **THEN** no `nl-cao-verlof-minimum` violation is reported for that balance

### Requirement: A read-only CAO reference page SHALL list available CAOs and the contract SHALL show its CAO (REQ-CAO-005)

`src/manifest.json` SHALL add a read-only `Caos` index page and a `CaoDetail` detail page bound to the
register.d `Cao` schema (`lib/Settings/register.d/hr-cao.json`), both `allowCreate: false` (reference
only), plus a menu entry. `CaoDetail` SHALL surface the CAO's scales, allowances, leave entitlement and
working-time norms. The selected CAO (`cao` + `caoSchaal`) SHALL render on `EmploymentContractDetail`
(the `ct-data` widget excludes only `employeeId`, so both fields appear), with its `_note` updated.
`npm run check:manifest` MUST pass.

#### Scenario: The CAO reference page lists the seeded CAOs read-only
@e2e tests/e2e/cao-reference-pages.spec.ts
- **GIVEN** the seeded `Cao` display objects
- **WHEN** a user opens the `Caos` page
- **THEN** it lists all nine CAOs (`cao-generiek`, `cao-metaal-techniek`, `cao-horeca`, `cao-rijk`,
  `cao-gemeenten`, `cao-onderwijs-po`, `cao-onderwijs-vo`, `cao-ziekenhuizen`, `cao-zorg-vvt`) with
  their sector/version, offers no create affordance (`allowCreate: false`), and `CaoDetail` shows a
  CAO's scales, allowances, leave and working-time

#### Scenario: Re-seeding after adding sector CAOs surfaces them with no manifest edit (cao-sector-datasets)
@e2e exclude covered by tests/Unit/Service/RuleTestDataSeederCaoTest.php::testSeedSurfacesTheSectorCaosWithNoManifestEdit (phpunit: every CAO the spec names is seeded and src/manifest.json names none of them)
- **GIVEN** the six `cao-sector-datasets` corpus files exist and `occ humaniq:rules:seed-test-data` has
  been run
- **WHEN** a user opens the `Caos` page
- **THEN** all six appear alongside the original three, with zero lines changed in
  `src/manifest.json`, `lib/Settings/register.d/hr-cao.json` or the menu entry

#### Scenario: A contract detail shows its CAO
@e2e tests/e2e/cao-reference-pages.spec.ts
- **GIVEN** an `EmploymentContract` with `cao` and `caoSchaal` set
- **WHEN** its `EmploymentContractDetail` page is opened
- **THEN** the CAO reference and scale are displayed in the contract data widget

### Requirement: The read-only Cao display objects SHALL be seeded idempotently from the corpus (REQ-CAO-006)

`NlCaoChecks` SHALL implement `SeedsObjects` and project one `Cao` object per
`CaoRegistry::availableCaos()` entry, keyed on cao id, reading all values from the corpus. The seed
SHALL be idempotent: re-seeding SHALL NOT create duplicate `Cao` objects (upsert on `id` — realised
via the `UpsertsObjects` capability declaring the natural `caoId` key, honoured by
`RuleTestDataSeeder`) and SHALL converge object values to the corpus (the corpus is authoritative;
the objects are a derived projection). Seeded `Cao` objects SHALL satisfy `NlCaoChecks`' own checks
vacuously.

#### Scenario: Re-seeding creates no duplicates and converges values
@e2e exclude covered by RuleTestDataSeederCaoTest::testSeedUpsertsCaoObjectsWithoutDuplicating (phpunit)
- **GIVEN** the `Cao` display objects already seeded from the corpus
- **WHEN** the seed runs again after a corpus figure changed
- **THEN** no duplicate `Cao` object exists for any cao id and each object reflects the current corpus
  value

#### Scenario: Seeding covers all nine CAOs with no duplicates (cao-sector-datasets)
@e2e exclude covered by tests/Unit/Standards/Checks/NlCaoChecksTest.php::testSeedObjectsCoversAllNineCaosWithNoDuplicates (phpunit): the Then is decided server-side and the test asserts it on the service, guard or declaration result the page shows verbatim
- **GIVEN** the three original CAOs plus the six `cao-sector-datasets` sector CAOs in the corpus
- **WHEN** `NlCaoChecks::seedObjects()` runs
- **THEN** it projects exactly nine `Cao` rows, one per corpus id, with no duplicate `caoId`

### Requirement: Six sector CAOs ship as corpus data in the leaf shape (REQ-CAOS-001)

The corpus SHALL carry `cao-rijk`, `cao-gemeenten`, `cao-onderwijs-po`, `cao-onderwijs-vo`,
`cao-ziekenhuizen` and `cao-zorg-vvt`, each as one `lib/Standards/cao/{cao-id}.json` file with the
top-level shape and the four `{value, source, verified}` leaf groups (`payScales`, `allowances`,
`leaveEntitlement`, `workingTime`) of `cao/SCHEMA.md`, loaded by `CaoRegistry` like every other
CAO. A `schaal` key is an opaque string, so sector names such as numeric schalen (`1`), onderwijs
schalen (`LB`, `L10`) and FWG groups (`FWG-40`) resolve the same way.

#### Scenario: An FWG scale resolves like any other
@e2e exclude covered by CaoRegistryTest::testFwgFunctiegroepScaleIdentifierResolvesLikeAnyOtherSchaal (phpunit)

- GIVEN `cao-ziekenhuizen.json` keys its pay scales by FWG group
- WHEN `CaoRegistry::get('cao-ziekenhuizen')` is called
- THEN the ruleset resolves and its `payScales` value is keyed `FWG-15`, `FWG-20`, ...

### Requirement: Unconfirmed sector-CAO leaves are advisory (REQ-CAOS-002)

Every leaf of the six sector CAOs that is not confirmed against its primary source SHALL carry
`verified: false`, `placeholder: true` and a `checkAgainst` pointer to a real sector source, and
`CaoRegistry` SHALL resolve such a leaf to `null`, so it never raises a mandatory violation. On
`cao-rijk` the `allowances` (IKB) and `workingTime` leaves are confirmed (`verified: true`); its pay
scales and leave are placeholders, as are all leaves of the other five apart from the
`workingTime` of `cao-onderwijs-po`.

#### Scenario: A placeholder pay scale raises no violation
@e2e exclude covered by NlCaoChecksTest::testEachNewSectorCaoPlaceholderScaleIsVacuous, cao-onderwijs-vo LB at a EUR 1.00 salary (phpunit)

- GIVEN a contract with `cao` `cao-onderwijs-vo` and `caoSchaal` `LB`, whose `payScales` leaf is a placeholder
- WHEN `occ humaniq:rules:audit` runs, whatever the salary
- THEN no `nl-cao-minimumloon-schaal` violation is reported for that contract

### Requirement: The below-CAO checks cover the sector CAOs (REQ-CAOS-003)

`nl-cao-minimumloon-schaal` and `nl-cao-verlof-minimum` SHALL resolve a contract's `cao` and
`caoSchaal` through `CaoRegistry` with no CAO-specific branch, so a sector-CAO leaf is enforced as
soon as it is confirmed (`verified: true`).

#### Scenario: A confirmed minimum is enforced
@e2e exclude covered by NlCaoConfirmedLeafTest::testAConfirmedMinimumIsEnforcedWithNoCodeChange, which flips the real corpus leaf to verified in memory and drives the unchanged RuleEngine, with the shipped placeholder corpus as control (phpunit)

- GIVEN `cao-rijk`'s `payScales` leaf confirmed and a contract on `cao-rijk` paid below its scale's minimum
- WHEN `occ humaniq:rules:audit` runs
- THEN a mandatory `nl-cao-minimumloon-schaal` violation is reported for that contract

### Requirement: A contract names a sector CAO through its scalar fields (REQ-CAOS-004)

`EmploymentContract.cao` and `EmploymentContract.caoSchaal` SHALL name any of the six sector CAOs
and one of its scales the same way they name the other CAOs.

#### Scenario: A contract on a hospital scale
@e2e exclude covered by tests/Unit/Standards/CaoRegistryTest.php::testFwgFunctiegroepScaleIdentifierResolvesLikeAnyOtherSchaal (phpunit): the Then is decided server-side and the test asserts it on the service, guard or declaration result the page shows verbatim
@e2e exclude covered by NlCaoConfirmedLeafTest::testTheContractScaleSelectsItsOwnMinimum (FWG-40 fails, FWG-35 passes for the same salary) (phpunit)

- GIVEN a contract with `cao` `cao-ziekenhuizen` and `caoSchaal` `FWG-40`
- WHEN the pay-scale check reads it
- THEN `cao` resolves to the `cao-ziekenhuizen` ruleset and `caoSchaal` selects the `FWG-40` scale

### Requirement: The CAO reference pages list the sector CAOs (REQ-CAOS-005)

The read-only `Caos` and `CaoDetail` pages SHALL show the sector CAOs once the `Cao` display
objects are seeded from `CaoRegistry::availableCaos()` (REQ-CAO-006).

#### Scenario: Seeded sector CAOs appear on the reference page

@e2e tests/e2e/cao-reference-pages.spec.ts
- GIVEN the corpus with the six sector CAOs, seeded
- WHEN a user opens the Collective agreements page
- THEN the sector CAOs are listed with their sector and version, and creating a CAO is not offered

### Requirement: CAO maintenance is a dataset change plus a version bump (REQ-CAOS-006)

Confirming a placeholder leaf, moving a CAO to a new CAO-akkoord year or adding another sector CAO
SHALL take only an edit of the `lib/Standards/cao/` file(s) and a bump of `CaoRegistry::VERSION`,
per `cao/SCHEMA.md`; the checks, the rule catalogue, register.d and the manifest stay as they are.

#### Scenario: Confirming a leaf is a data-only edit
@e2e exclude covered by NlCaoConfirmedLeafTest::testAConfirmedMinimumIsEnforcedWithNoCodeChange, which flips the real corpus leaf to verified in memory and drives the unchanged RuleEngine, with the shipped placeholder corpus as control (phpunit)

- GIVEN a maintainer has confirmed `cao-gemeenten`'s pay scales against the VNG salary table
- WHEN they set `verified: true` on that leaf and bump `CaoRegistry::VERSION`
- THEN `nl-cao-minimumloon-schaal` enforces those scales on the next audit run
