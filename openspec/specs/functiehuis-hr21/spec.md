---
capability: functiehuis-hr21
status: done
built_by: openspec/changes/archive/2026-07-17-functiehuis-hr21
---

# functiehuis-hr21 Specification

**Status**: done
**Scope**: humaniq (`kind: config+code` — a new register-backed `Normfunctie` reference schema, one new
field on `EmploymentContract`, one new corpus rule + executable check, and two read-only manifest
pages; reuses `cao-gemeenten`'s existing schaal key space and `comp-cycles`'/`cao-library`'s existing
salary/CAO machinery without modification)
**OpenSpec changes**:
- [functiehuis-hr21](../../changes/archive/2026-07-17-functiehuis-hr21/) _(archived 2026-07-17)_ — a
  `Normfunctie` reference schema (`functiecode`/`naam`/`functiegroep`/`caoSchaal` +
  `caoSchaalVerified`/`caoSchaalSource` provenance, `allowCreate:false`, seeded illustrative subset),
  `EmploymentContract.normfunctieId` (nullable `$ref: Normfunctie`, HR-set), the corpus rule
  `nl-hr21-schaal-consistentie` (new `hr21` framework, `EmploymentContract`, mandatory,
  machine-checkable) enforced by `NlHr21Checks` (auto-discovered `CheckProvider` + `SeedsObjects`),
  and read-only `Normfuncties`/`NormfunctieDetail` pages as a sibling sub-page of `CAO's`/
  `Salarisschalen` in the existing `Personeel` menu (ADR-001 Rule 1, no new top-level menu).

## Purpose

HR21 is the VNG-owned functiewaarderingssysteem for the Dutch municipal sector (Cao Gemeenten / Cao
SGO name it as the applicable job-evaluation system unless an employer has chosen another
union-recognized one; roughly 80% of Dutch municipalities hold an HR21 license). It organizes municipal
work into a library of standard job functions ("normfuncties"), each of which maps to a salary scale
("schaal") under Cao Gemeenten. humaniq already ships everything HR21's compensation side needs —
`cao-library`/`cao-sector-datasets` carry `cao-gemeenten`'s schaal key space, `comp-cycles` owns the
employer's own internal `SalaryBand`/`CompAdjustment` lifecycle, and `EmploymentContract` already
carries `cao`/`caoSchaal` — so this change adds only the one thing none of those provide: a library
recording *which* schaal a given standard function maps to, so a contract's `caoSchaal` can be checked
for consistency against the function the employee actually performs. It does not invent a second
salary-band mechanism, does not build the functietoekenning approval workflow, maatwerkfunctie
governance, Awb bezwaarrecht procedure, decision-letter generation, OR instemmingsrecht notification,
loopbaanpaden, or automatic salary-consequence calculation on reclassification — all named fast-follows
blocked on case-management/multi-step-approval/cross-app objection-procedure capabilities humaniq does not
have. HR21's exact ~150-normfunctie count could not be independently verified from a primary VNG source
in this pass, so this change ships only a small illustrative seed subset, explicitly not a
claimed-complete library, with every seeded mapping `caoSchaalVerified: false` except one documented
proof-case exception used solely to demonstrate the consistency check.

## Requirements

### Requirement: A new Normfunctie reference schema SHALL map standard municipal job functions to a Cao Gemeenten schaal (REQ-HR21-001)

A new fragment `lib/Settings/register.d/hr-hr21.json` (`x-humaniq-fragment: hr-hr21`) SHALL declare
`Normfunctie` (`allowCreate: false`, `x-schema-org: schema:Occupation`) with `functiecode`, `naam`,
`functiegroep` (the HR21 hoofdproces), `caoSchaal` (string, in the same key space
`cao-gemeenten.payScales` uses), `caoSchaalVerified` (boolean, default `false`), and
`caoSchaalSource` (string, nullable, naming the authority to confirm the mapping against). The seed
of `Normfunctie` rows SHALL be an illustrative subset only; neither this requirement nor its seed
data SHALL assert or imply a claimed-complete function library.

#### Scenario: A normfunctie is defined with its schaal mapping
@e2e exclude covered by tests/Unit/Settings/NormfunctieDeclarationTest.php::testANormfunctieKeepsItsSchaalAndUnverifiedProvenance (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** the `hr-hr21` fragment is imported
- **WHEN** a `Normfunctie` row with `functiecode: "HR21-001"`, `caoSchaal: "8"`,
  `caoSchaalVerified: false` is read
- **THEN** it resolves with its `functiegroep`, `caoSchaal`, and unverified provenance intact

#### Scenario: The reference page carries no create affordance

@e2e exclude covered by tests/js/menuAndReferencePages.test.mjs 'the normfuncties page adds and edits but never deletes' (node --test over the effective manifest); the page is not driven in a browser
- **GIVEN** the `Normfuncties` index page
- **WHEN** it is rendered
- **THEN** HR can add and edit a function (`allowCreate: true`, `showAdd` and `showEditAction` on) but no delete action is offered, so a function is retired instead

This replaces the original read-only reference page (`allowCreate: false`): since
people-job-framework-maintenance HR maintains its own functions beside the HR21 set.

### Requirement: EmploymentContract SHALL link to its assigned normfunctie (REQ-HR21-002)

`lib/Settings/register.d/hr-objects.json`'s `EmploymentContract` schema SHALL gain `normfunctieId`
(nullable, `$ref: Normfunctie`), mirroring the existing `cao`/`caoSchaal` link fields. A contract MAY
carry no `normfunctieId`; the value SHALL NOT be derived or computed from any other field — HR sets
it directly.

#### Scenario: A contract is linked to a normfunctie
@e2e exclude covered by tests/Unit/Settings/NormfunctieDeclarationTest.php::testAContractLinksANormfunctieThroughAnOptionalReference (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** an `EmploymentContract` with `normfunctieId` unset
- **WHEN** HR sets `normfunctieId` to a `Normfunctie` id
- **THEN** the reference persists and resolves through the register the same way `cao` does

#### Scenario: An unlinked contract is unaffected
@e2e exclude covered by tests/Unit/Standards/NlHr21ChecksTest.php::testNullNormfunctieIdIsVacuous (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** an `EmploymentContract` with `normfunctieId` null
- **WHEN** the record is read
- **THEN** `nl-hr21-schaal-consistentie` (REQ-HR21-003) stays vacuous for it

### Requirement: A corpus rule SHALL flag a contract's schaal that disagrees with its assigned normfunctie's mapped schaal (REQ-HR21-003)

`lib/Standards/rules/payroll.json` SHALL gain `nl-hr21-schaal-consistentie` under a new framework
slug `hr21` (added to `lib/Standards/rules/SCHEMA.md`'s framework-examples list), anchored on
`EmploymentContract`, `severity: mandatory`, `machineCheckable: true`, sourced to VNG HR21 / Cao
Gemeenten. The predicate SHALL be a vacuous pass when `normfunctieId` is null, when it does not
resolve to a `Normfunctie`, or when the resolved `Normfunctie.caoSchaalVerified` is `false`.
Otherwise it SHALL violate when the contract's own `caoSchaal` does not equal the resolved
`Normfunctie.caoSchaal`. `RuleCatalogue::VERSION` SHALL be bumped.

#### Scenario: A mismatched schaal is flagged
@e2e exclude covered by tests/Unit/Standards/NlHr21ChecksTest.php::testMismatchedSchaalRaisesMandatoryViolation (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** an `EmploymentContract` with `caoSchaal: "6"`, `normfunctieId` resolving to a
  `Normfunctie` with `caoSchaal: "8"` and `caoSchaalVerified: true`
- **WHEN** `occ humaniq:rules:audit` runs
- **THEN** an `nl-hr21-schaal-consistentie` violation is reported for that contract

#### Scenario: A matching schaal passes

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/NlHr21ChecksTest.php (testMatchingSchaalPasses) (phpunit)

- **GIVEN** an `EmploymentContract` with `caoSchaal: "8"`, `normfunctieId` resolving to a
  `Normfunctie` with `caoSchaal: "8"` and `caoSchaalVerified: true`
- **WHEN** the audit runs
- **THEN** no `nl-hr21-schaal-consistentie` violation is reported for that contract

#### Scenario: An unlinked contract never violates
@e2e exclude covered by tests/Unit/Standards/NlHr21ChecksTest.php::testNullNormfunctieIdIsVacuous (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** an `EmploymentContract` with `normfunctieId` null
- **WHEN** the audit runs
- **THEN** no `nl-hr21-schaal-consistentie` violation is reported for it, regardless of its
  `caoSchaal`

#### Scenario: A placeholder mapping is advisory, not enforced
@e2e exclude covered by tests/Unit/Standards/NlHr21ChecksTest.php::testUnverifiedMappingIsVacuousEvenOnMismatch (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** an `EmploymentContract` whose `normfunctieId` resolves to a `Normfunctie` with
  `caoSchaalVerified: false` and a `caoSchaal` that disagrees with the contract's own `caoSchaal`
- **WHEN** the audit runs
- **THEN** no `nl-hr21-schaal-consistentie` violation is reported (the mapping is unverified,
  therefore advisory)

### Requirement: The Normfuncties pages SHALL land as a sub-page of the existing Personeel menu, with no new top-level menu (REQ-HR21-004)

`src/manifest.json` SHALL gain a read-only `Normfuncties` index page (`allowCreate: false`) and a
`NormfunctieDetail` detail page, landing as a sibling sub-page of the existing `Caos`/`SalaryBands`
entries in the `Personeel` menu. `EmploymentContractDetail` SHALL surface the assigned
`normfunctieId`. `npm run check:manifest` MUST pass.

#### Scenario: No new top-level menu is added
@e2e exclude covered by tests/Unit/Standards/NlHr21SeedAuditTest.php::testNormfunctiesSitUnderPeople (phpunit): asserted from the declaration or the service, no browser needed

- **WHEN** the manifest menu is read after this change
- **THEN** the top-level menu count is unchanged and `Normfuncties` appears as a sibling sub-page in
  the existing `Personeel` menu

#### Scenario: A contract detail shows its assigned normfunctie
@e2e tests/e2e/comp-adjustment-and-job-framework.spec.ts (a contract with normfunctieId set shows that normfunctie's name in its Related widget)

- **GIVEN** an `EmploymentContract` with `normfunctieId` set
- **WHEN** its `EmploymentContractDetail` page is opened
- **THEN** the assigned normfunctie is displayed

### Requirement: Seed data SHALL prove the mapping, the clean pass, and the violation branch (REQ-HR21-005)

`lib/Settings/register.d/hr-seed.json` SHALL gain 4-6 illustrative `Normfunctie` rows spanning 2-3
hoofdprocessen (each `caoSchaalVerified: false` with a `caoSchaalSource`), one `EmploymentContract`
with `normfunctieId` set and a matching `caoSchaal` against a `caoSchaalVerified: true` normfunctie
(clean pass), and one `EmploymentContract` with `normfunctieId` set and a mismatched `caoSchaal`
against a `caoSchaalVerified: true` normfunctie (the violation branch). Every pre-existing seeded
`EmploymentContract` SHALL keep `normfunctieId` unset (null).

#### Scenario: Idempotent seed
@e2e exclude covered by SeedIdempotencyTest::testEverySeedObjectCarriesASchemaAndASlug and ::testNoSlugIsSeededTwiceForOneSchema (OpenRegister's seed import finds each seed by schema + slug, so a second run updates instead of creating) (phpunit)
- **WHEN** the register Repair import runs twice
- **THEN** the `Normfunctie` rows and both new `EmploymentContract` seeds exist exactly once

#### Scenario: The seed reproduces exactly one violation
@e2e exclude covered by tests/Unit/Standards/NlHr21SeedAuditTest.php::testTheSeedReproducesExactlyOneViolation (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** the seeded normfuncties and the two seeded contracts
- **WHEN** `occ humaniq:rules:audit` runs
- **THEN** exactly one `nl-hr21-schaal-consistentie` violation is reported

#### Scenario: The pre-existing contract population stays silent
@e2e exclude covered by tests/Unit/Standards/NlHr21SeedAuditTest.php::testThePreExistingContractPopulationStaysSilent (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** every pre-existing seeded `EmploymentContract` (all `normfunctieId` null)
- **WHEN** the audit runs
- **THEN** no `nl-hr21-schaal-consistentie` violation is reported for any of them

### Requirement: HR SHALL maintain the function catalogue in the app (REQ-JFM-001)

HR SHALL be able to add, edit and retire `Normfunctie` rows on `Normfuncties`, including the
employer's own functions beside the HR21 reference functions, and to load many at once with
mass import. Each function SHALL record its source (`hr21` or `eigen`), its family and
optionally its salary band. A function SHALL be retired rather than deleted.

Rows: `ppl-job-framework` (humaniq matrix).

#### Scenario: HR adds an employer function
- **GIVEN** an HR adviser on `Normfuncties`
- **WHEN** they add "Adviseur informatiebeheer" with source `eigen`, schaal 10 and a salary
  band
- **THEN** the function is listed beside the HR21 functions and can be chosen on an
  employment contract

@e2e exclude create, edit and mass import are the library's index and detail actions switched on in the manifest; covered by npm run check:manifest and the live check in the PR

#### Scenario: A retired function keeps its contracts readable
- **GIVEN** a function linked from two live contracts
- **WHEN** HR retires it
- **THEN** it disappears from the default list, both contracts still show it, and it cannot
  be deleted

@e2e exclude the default filter and the missing delete are manifest toggles, and contracts keep their normfunctieId; covered by npm run check:manifest and the live check in the PR

### Requirement: A contract on a retired function SHALL be flagged (REQ-JFM-002)

The rules audit SHALL flag a live employment contract whose function is retired, so HR
assigns a current one.

Rows: `ppl-job-framework` (humaniq matrix).

#### Scenario: The audit points at the contract
- **GIVEN** a live contract on a retired function
- **WHEN** `occ humaniq:rules:audit` runs
- **THEN** the contract is flagged under `nl-hr21-vervallen-functie`

@e2e exclude the flag is a rule predicate; covered by NlHr21ChecksTest::testALiveContractOnARetiredFunctionIsFlagged and RuleAuditServiceTest::testAContractOnARetiredFunctionIsFlaggedThroughTheAudit

### Requirement: A flow step can name a job function (REQ-JFM-003)

humaniq SHALL offer OpenRegister's flow engine the `function` principal type. A step that
names `{type: 'function', id}` is answerable by the people who hold that job function
today: a `Normfunctie` named by its object id, its `functiecode` or its `naam` (code and
name without regard to case), held through an employment contract on it that has started
and not yet ended. The holder is the contract's `userId`, else its employee's
`nextcloudUserId`. Nothing is cached. Without OpenRegister the type is simply not offered.

Rows: openregister `flow-typed-principals` 8.1.

#### Scenario: Today's holders answer
- **GIVEN** "Senior Beleidsmedewerker" held by Sanne on a running contract and by Pieter on
  a contract that ended yesterday
- **WHEN** a flow step names `function:Senior Beleidsmedewerker`
- **THEN** Sanne may answer it and Pieter may not

@e2e exclude a server-side resolver with no screen; covered by FunctionPrincipalResolverTest::testOnlyTodaysHoldersAnswer

#### Scenario: Code and name are one function
- **GIVEN** the function with code `HR21-014`
- **WHEN** a step names `function:hr21-014` or the function's name in lower case
- **THEN** both resolve to the same people

@e2e exclude a server-side resolver with no screen; covered by FunctionPrincipalResolverTest::testCodeAndNameMatchWithoutCase
