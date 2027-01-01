---
capability: comp-cycles
status: done
built_by: openspec/changes/archive/2026-07-15-comp-cycles
---

# comp-cycles Specification

**Status**: done
**Scope**: humaniq (`kind: code` — reuses the existing declarative lifecycle/guard primitives and the
`Employee.grossMonthlySalary` field the payroll engine already reads; adds zero new payroll-engine
logic and zero external market-data integration)
**OpenSpec changes**:
- [comp-cycles](../../changes/archive/2026-07-15-comp-cycles/) _(archived 2026-07-15)_ —
- [matrix-rows-without-a-requirement](../../changes/archive/2026-11-21-matrix-rows-without-a-requirement/) _(archived 2026-11-21)_ — adds the requirements above that the HR matrix rows named without one
  compensation review cycles: a `SalaryBand` reference schema (integer-cents internal min/reference/max
  bands, `schema:MonetaryAmountDistribution`, `allowCreate:false`), a `CompReviewCycle` round container
  (`schema:Action`, plain `open → closed`), a per-employee `CompAdjustment` proposal
  (`schema:Action`) carrying a declarative `draft → proposed → approved → effective` lifecycle —
  separation of duties on `approve`/`reject` via the **reused** `OCA\Humaniq\Lifecycle\NoSelfApprovalGuard`,
  and a new read-only, fail-closed `OCA\Humaniq\Lifecycle\CompEffectiveDateGuard` gating `effectuate`
  on the adjustment's own `effectiveDate` — the imperative effective-dated write
  (`lib/Service/CompAdjustmentService.php`, the `PayrollRunService` idiom) that validates the
  within-band corpus rule (`comp-adjustment-within-band`, `lib/Standards/Checks/CompChecks.php`),
  converts the adjustment's integer-cents `proposedSalary` to the euro-denominated
  `Employee.grossMonthlySalary` field the payroll engine reads, and drives the `effectuate` transition,
  via one occ command (`humaniq:comp:effectuate --cycle [--date] [--dry-run]`) and ONE guarded endpoint
  (`POST /api/comp/effectuate`, `CompController::effectuate`, RBAC-resolve-first → 404), and the
  `EmployeeDetail` dossier detail surface (`emp-comp-adjustments`) plus `SalaryBands`/`SalaryBandDetail`
  and `CompReviewCycles`/`CompReviewCycleDetail` reference sub-pages under the existing `Personeel`
  menu (ADR-001 Rule 6, no new top-level menu). Market-data benchmarking, hourly-wage-onto-contract
  effective-dating, and bulk/matrix comp-planning UI are named Non-Goals/fast-follows.

## Purpose

humaniq owns the personnel dossier, the payroll engine that reads `Employee.grossMonthlySalary`, and a
maintained CAO corpus, but had no surface for the recurring management ritual every employer runs on
top of those numbers: a periodic compensation review where managers propose salary adjustments against
a band, a second actor approves them, and the approved figure lands on the employee's compensation on
a chosen effective date. Before this change a salary change was a bare hand-edit of
`Employee.grossMonthlySalary` — no band, no proposal trail, no separation of duties, no
effective-dating, no audit of "who proposed what against which scale". Per ADR-001 Rule 6 this is not
a tenth top-level module: compensation anchors on the personnel dossier as a `Medewerkers › Functie &
comp` detail surface, reusing the exact declarative primitives the app already runs
(`x-openregister-lifecycle` state machines, the read-only `NoSelfApprovalGuard`, and one guarded
imperative service for the effective-dated write — the `PayrollRunService`/`PayrollRunApprovedGuard`
pattern). External market-data benchmarking (positioning a band or proposal against P25/P50/P75
survey percentiles) needs a licensed external feed that does not exist in the fleet, so it is an
explicit Non-Goal, not implied scope.

## Requirements

### Requirement: A SalaryBand reference schema SHALL model pay bands in integer cents of gross monthly salary (REQ-COMP-001)

The `hrmq` register SHALL gain a `SalaryBand` schema (`x-schema-org: schema:MonetaryAmountDistribution`)
with a `bandId` natural key, `title`, optional `grade`, `minSalary` / `referenceSalary` / `maxSalary`
expressed as **integer cents of gross monthly salary** (the same unit as `Employee.grossMonthlySalary`
and `Cao.payScales`), a `currency` defaulting to `EUR`, optional `cao` / `caoSchaal` links into the
maintained CAO corpus, `effectiveFrom` and `active`. A band SHALL represent only the employer's
internal min/reference/max structure — external market benchmarking is out of scope. Every SalaryBand
manifest surface SHALL keep `allowCreate: false` (bands are authored reference data, not hand-typed per
row).

#### Scenario: A band carries an ordered internal salary range in cents
@e2e exclude covered by CompCyclesDeclarationTest::testABandCarriesAnOrderedRangeInIntegerCents (phpunit)
- **GIVEN** a SalaryBand `A` with `minSalary` 300000, `referenceSalary` 360000, `maxSalary` 420000 and `currency` EUR
- **WHEN** the band is read
- **THEN** the three figures are integer cents of gross monthly salary, `min ≤ reference ≤ max`, and no market-benchmark field is present

#### Scenario: A band may reference a CAO scale

@e2e exclude covered by tests/Unit/Settings/SalaryBandCaoScaleTest.php::testASeededBandLinksTheCorpusScaleItIsAtOrAbove and ::testTheSchemaStoresTheAgreementAndTheScale (the schema stores cao and caoSchaal, and a seeded band resolves a corpus scale it is at or above) (phpunit)

- **GIVEN** a SalaryBand with `cao` = `cao-generiek` and `caoSchaal` = `A`
- **WHEN** the band is read
- **THEN** it links the CAO corpus entry whose `payScales.A` minimum maandloon the band's `minSalary` is at or above

### Requirement: A CompReviewCycle SHALL group a periodic review round (REQ-COMP-002)

The `hrmq` register SHALL gain a `CompReviewCycle` schema (`x-schema-org: schema:Action`) with `name`,
`period`, `effectiveDate` (the default date the round's approved adjustments take effect), a `status`
of `open` or `closed`, and `description`. The cycle SHALL be a grouping container only: it SHALL NOT
carry the approval lifecycle (approval happens per adjustment, REQ-COMP-003), so a cycle MAY close while
still holding adjustments in any state.

#### Scenario: An open cycle groups its adjustments
- **GIVEN** an `open` CompReviewCycle for `period` 2026 with `effectiveDate` 2026-07-01
- **WHEN** a CompAdjustment is created with that cycle's id
- **THEN** the adjustment belongs to the cycle and the cycle's own status stays `open` (it is not driven by the adjustment's state)

@e2e exclude covered by tests/Unit/Settings/CompCyclesDeclarationTest.php::testACycleGroupsAdjustmentsWithoutBeingDrivenByThem (phpunit): a register declaration asserted without a browser

### Requirement: CompAdjustment SHALL carry the declarative draft→proposed→approved→effective review-round lifecycle (REQ-COMP-003)

The `hrmq` register SHALL gain a `CompAdjustment` schema (`x-schema-org: schema:Action`) with `cycleId`,
`employeeId`, `contractId` (the active EmploymentContract term the change is bound to), `currentSalary`
and `proposedSalary` (integer cents gross monthly), `targetBandId`, `effectiveDate`, `status`,
`proposedBy`, `approvedBy`, `rationale` and `appliedAt`. Its `configuration.x-openregister-lifecycle`
SHALL declare `field: status`, `initial: draft`, `terminal: [effective]`, and transitions `propose`
(draft→proposed), `approve` (proposed→approved), `reject` (proposed→draft) and `effectuate`
(approved→effective) — mirroring the `x-openregister-lifecycle` shape already used by LeaveRequest. No
bespoke Vue view or PHP status-writing SHALL implement these state changes.

#### Scenario: A proposal advances through the review-round states
- **GIVEN** a CompAdjustment in status `draft`
- **WHEN** `propose` then `approve` then `effectuate` are executed in order
- **THEN** the status moves draft → proposed → approved → effective, and `effective` is terminal (no further transition is offered)

@e2e exclude covered by tests/Unit/Settings/CompCyclesDeclarationTest.php::testAProposalAdvancesThroughTheReviewRoundStates (phpunit): a register declaration asserted without a browser

#### Scenario: A rejected proposal returns to draft for revision
@e2e tests/e2e/comp-adjustment-and-job-framework.spec.ts
- **GIVEN** a CompAdjustment in status `proposed`
- **WHEN** `reject` is executed
- **THEN** the status returns to `draft` and the proposal may be corrected and re-proposed


### Requirement: The approve transition SHALL enforce separation of duties and the salary rule's approver role (REQ-COMP-004)

The `approve` transition SHALL declare `requires: "OCA\\Humaniq\\Lifecycle\\CompApproverRoleGuard"`. The
guard SHALL first apply the reused NoSelfApprovalGuard, so the approver may not be the proposer or the
employee the adjustment is for. An approved CompAdjustment counts as the approval of the salary change
(decision 29 Nov 2026, option c), so when a ChangeApprovalRule with an approver covers
`grossMonthlySalary` in the employee's administration (the `salaris` kind on a stock install), the
guard SHALL allow `approve` only for a user holding that rule's approver role in that administration
(the employee's manager for a `manager` rule; a Nextcloud administrator always), reusing
ChangeApproverRoleGuard's role check. Without such a rule any second person approves. When the
employee or the rules cannot be read, the approval SHALL be refused. This change SHALL NOT add
duplicate approver-not-equal-proposer logic.

#### Scenario: The proposer cannot approve their own adjustment
@e2e tests/e2e/comp-adjustment-and-job-framework.spec.ts
- **GIVEN** a CompAdjustment `proposed` by uid `alice`
- **WHEN** `alice` attempts the `approve` transition
- **THEN** the guard denies it and the status stays `proposed`

#### Scenario: A different manager may approve when no rule guards the salary
- **GIVEN** a CompAdjustment `proposed` by uid `alice` and no ChangeApprovalRule with an approver covering `grossMonthlySalary`
- **WHEN** uid `bob` executes `approve`
- **THEN** the guard allows it and the status becomes `approved`

@e2e exclude enforced server-side in the lifecycle guard; covered by CompApproverRoleGuardTest

#### Scenario: Only the salary rule's approver role approves
- **GIVEN** the rule for `salaris` names approver `accountant` and a CompAdjustment `proposed` by uid `alice`
- **WHEN** an HR adviser without the accountant role executes `approve`
- **THEN** the guard denies it with a message naming `salaris` and the role `accountant`, and the status stays `proposed`
- **AND WHEN** the administration's accountant executes `approve`, the status becomes `approved`

@e2e exclude enforced server-side in the lifecycle guard; covered by CompApproverRoleGuardTest

### Requirement: The effectuate transition SHALL be gated by a read-only, fail-closed effective-date guard (REQ-COMP-005)

`lib/Lifecycle/CompEffectiveDateGuard.php` SHALL implement `LifecycleGuardInterface` in the
`PayrollRunApprovedGuard` shape and SHALL deny the `approved → effective` transition unless the
adjustment's `effectiveDate` is present and is on or before today. It SHALL be **read-only** (it never
writes the salary — the write is imperative, REQ-COMP-006) and fail-closed (an empty or malformed
`effectiveDate` denies). It SHALL be bound via `transitions.effectuate.requires`.

#### Scenario: A future-dated adjustment cannot be effectuated yet
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Lifecycle/CompEffectiveDateGuardTest.php (testFutureEffectiveDateDenies) (phpunit)
- **GIVEN** an `approved` CompAdjustment whose `effectiveDate` is tomorrow
- **WHEN** the `effectuate` transition is attempted
- **THEN** CompEffectiveDateGuard denies it with a clear message and the status stays `approved`

#### Scenario: A due adjustment passes the date gate
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Lifecycle/CompEffectiveDateGuardTest.php (testTodayEffectiveDateAllows, testPastEffectiveDateAllows) (phpunit)
- **GIVEN** an `approved` CompAdjustment whose `effectiveDate` is today or earlier
- **WHEN** the `effectuate` transition is attempted
- **THEN** the date guard allows the transition to `effective`

### Requirement: The effective-dated write SHALL be an imperative service landing on the employee's compensation, via occ command and ONE guarded endpoint (REQ-COMP-006)

Because lifecycle guards are read-only, `lib/Service/CompAdjustmentService.php` SHALL perform the
effective-dated write: for an `approved` adjustment whose `effectiveDate` has arrived it SHALL validate
`proposedSalary` is within the target band (REQ-COMP-007), write `grossMonthlySalary = proposedSalary`
onto the **Employee** (verified: the field the payroll engine reads — `EmploymentContract` carries only
`hourlyWage`), stamp `appliedAt`, and drive the `effectuate` transition (re-running the date guard). It
SHALL write the salary as humaniq's own apply step (InternalWriteMarker::runInternal), since the
approval of REQ-COMP-004 is the salary approval, so the guarded-field check of REQ-ECR-002 lets it
through. It SHALL refuse non-approved, not-yet-due or out-of-band adjustments and SHALL be idempotent per
adjustment (an already-`effective` adjustment is a no-op). `occ humaniq:comp:effectuate --cycle CYCLE
[--date YYYY-MM-DD] [--dry-run]` SHALL batch-effectuate a cycle's due adjustments with a per-employee
outcome, registered in `appinfo/info.xml`. `POST /api/comp/effectuate` (`CompController::effectuate`,
`#[NoAdminRequired]`) SHALL resolve the posted `adjustmentId` through ObjectService under the caller's
ambient RBAC before any work (unknown/unauthorized collapse to 404, the DocumentController
no-admin-idor pattern), refuse non-approved/not-due adjustments (400), and delegate to the service —
ONE endpoint, no CRUD (ADR-022). The `contractId` binds the change to the active contract term; writing
onto `EmploymentContract.hourlyWage` for hourly employees is a named fast-follow. Verified against HEAD:
`Employee.grossMonthlySalary` is stored as a plain euro-denominated float (e.g. seeded as `3800.00`),
NOT integer cents, so the write converts `proposedSalary` cents to euros (`cents / 100`) — the same
boundary `PayrollRunService::euros()` and `NlCaoChecks::minimumloonSchaalSatisfied()` already cross.

#### Scenario: A due approved adjustment writes the new salary and becomes effective
- **GIVEN** an `approved` CompAdjustment with `proposedSalary` 360000 within its target band and `effectiveDate` today for an employee whose `grossMonthlySalary` is 330000
- **WHEN** `occ humaniq:comp:effectuate --cycle <id>` (or the endpoint) runs
- **THEN** the employee's `grossMonthlySalary` becomes 360000, the adjustment's `appliedAt` is stamped, and its status is `effective`

@e2e exclude covered by tests/Unit/Service/CompAdjustmentServiceTest.php::testApprovedDueWithinBandWritesSalaryAndBecomesEffective (phpunit): a service with no screen of its own

#### Scenario: An unauthorized adjustment id never reaches the write
@e2e exclude covered by CompControllerTest::testAnAdjustmentThatCannotBeReadIsNotFound (404 for a refused and for a missing adjustment, effectuateOne never called) (phpunit)
- **GIVEN** a caller whose RBAC cannot see adjustment X (or X does not exist)
- **WHEN** they POST `/api/comp/effectuate` with `adjustmentId: X`
- **THEN** the response is 404 and no salary is written and no transition occurs

#### Scenario: Re-running effectuation is a no-op
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/CompAdjustmentServiceTest.php (testAlreadyEffectiveAdjustmentIsIdempotentNoOp) (phpunit)
- **GIVEN** an adjustment already in status `effective`
- **WHEN** `occ humaniq:comp:effectuate --cycle <id>` runs again
- **THEN** the outcome skips it with a reason and the employee's `grossMonthlySalary` is unchanged

### Requirement: A within-band CheckProvider SHALL flag out-of-band proposals (REQ-COMP-007)

`lib/Standards/Checks/CompChecks.php` SHALL register the `comp-adjustment-within-band` predicate: for a
CompAdjustment in `proposed` / `approved` / `effective`, `proposedSalary` MUST be within the target
`SalaryBand`'s `[minSalary, maxSalary]`. The rule SHALL be **vacuous** when `targetBandId` is null (a
band-less proposal raises no mandatory violation, the `payScalesVerified` advisory-until-confirmed
precedent), and SHALL load the band via the audit context rather than per-object IO (the
`payroll.runsById` enrichment precedent).

#### Scenario: A proposal above the band maximum violates
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/CompChecksTest.php (testAboveMaxRaisesMandatoryViolation) (phpunit)
- **GIVEN** a `proposed` CompAdjustment with `proposedSalary` 500000 and a target band whose `maxSalary` is 420000
- **WHEN** the audit runs
- **THEN** a `comp-adjustment-within-band` violation is reported for that adjustment

#### Scenario: A band-less proposal is out of scope
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/CompChecksTest.php (testNullTargetBandIsVacuous) (phpunit)
- **GIVEN** a CompAdjustment with `targetBandId` null
- **WHEN** the audit runs
- **THEN** the within-band rule reports no violation for it

### Requirement: The comp surfaces SHALL land on the personnel dossier and a Personeel sub-page, with NO new top-level menu (REQ-COMP-008)

Per ADR-001 Rule 6, `src/manifest.json` SHALL surface compensation without adding a tenth top-level
menu: `EmployeeDetail` SHALL gain an `emp-comp-adjustments` object-list widget
(`filter: {employeeId: "@objectId"}`, `rowRoute: CompAdjustmentDetail`) — the `Medewerkers › Functie &
comp` detail surface; `CompAdjustmentDetail` SHALL gain a `lifecycleActions` widget (legitimate because
CompAdjustment carries an `x-openregister-lifecycle`) plus an "Effectueren" `api-call` action
(`POST /api/comp/effectuate`, `params: {adjustmentId: "@objectId"}`, confirm, Dutch success/error
messages); and `SalaryBands`/`SalaryBandDetail` + `CompReviewCycles`/`CompReviewCycleDetail` SHALL be
added as sub-pages under the existing `Personeel` menu (siblings of `CAO's`), with SalaryBand pages
kept `allowCreate: false`. `npm run check:manifest` MUST pass.

#### Scenario: Compensation adds no tenth top-level menu
- **WHEN** the manifest menu is read after this change
- **THEN** the top-level menu count is unchanged and the comp surfaces appear as an EmployeeDetail widget and as sub-pages under the existing `Personeel` menu

@e2e exclude covered by tests/Unit/Manifest/CompSurfacesManifestTest.php::testCompensationAddsNoTopLevelMenu and tests/Unit/Manifest/CompSurfacesManifestTest.php::testTheDossierListsTheEmployeesAdjustments (phpunit): menu placement read from the effective manifest, no screen needed

#### Scenario: The dossier lists an employee's adjustments and effectuates a due one
- **GIVEN** an EmployeeDetail page for an employee with an approved, due CompAdjustment
- **WHEN** the user opens the comp-adjustments surface and executes "Effectueren" with confirm
- **THEN** the endpoint effectuates the adjustment and the refreshed page shows it as `effective` with the new salary

@e2e exclude the write is the endpoint's and the page only renders the adjustment's refreshed fields; covered by CompAdjustmentServiceTest::testApprovedDueWithinBandWritesSalaryAndBecomesEffective (an approved, due adjustment writes the new gross salary on the employee and becomes effective), CompControllerTest::testAnApprovedAdjustmentIsEffectuated and CompControllerTest::testOnlyAnApprovedAdjustmentIsEffectuated (the endpoint). The listing half and the confirm dialog are the page's, left to the live round

### Requirement: A review cycle SHALL carry a raise budget and show what is left of it (REQ-COMP-009)

`CompReviewCycle` SHALL carry an optional `budgetAmount` in integer cents. The cycle page SHALL
show the sum of the proposed and approved raises in the cycle against that budget, and what is
left. A proposal that takes the cycle over budget SHALL be flagged on the cycle page, not
refused.

Rows: `tal-comp-cycle` (humaniq matrix).

#### Scenario: The budget is partly used

@e2e exclude Budget arithmetic read by four stat tiles on CompReviewCycleDetail; verified by CompCycleBudgetTest and CompCycleControllerTest.
- **GIVEN** a cycle with a budget of 10,000 euros and two proposals adding 2,500 and 3,000 euros
- **WHEN** HR opens the cycle page
- **THEN** it shows 5,500 euros used and 4,500 euros left

#### Scenario: A proposal goes over budget

@e2e exclude Over-budget arithmetic, flagged and never refused; verified by CompCycleBudgetTest.
- **GIVEN** a cycle with 1,000 euros left
- **WHEN** a manager proposes a raise costing 1,500 euros
- **THEN** the proposal is saved and the cycle page flags the cycle as 500 euros over budget
