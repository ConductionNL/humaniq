---
capability: payroll-special-regimes
status: done
built_by: openspec/changes/archive/2026-11-30-payroll-special-regimes
---

# payroll-special-regimes Specification

## Purpose
Pay people outside a normal employment: early-retirement (RVU) benefits as their own payslip, whether or not the person is still employed, and political office holders under their own regime without employee insurance, each computed from sourced table data or not at all. Built by the change payroll-special-regimes, archived 2026-11-30.

## Requirements

### Requirement: An active benefit entitlement SHALL produce its own payslip (REQ-PSR-001)

humaniq SHALL record benefit entitlements (early retirement and post-office allowance) per
person, activated by someone other than the person who drafted them. For every period an active
entitlement covers, the run SHALL compute one benefit payslip marked as a separate income
relationship, whether or not the person is still employed, and SHALL keep any salary payslip of
the same person in the same run.

Rows: `dm-rvu`, `td-political-office-holders` (humaniq matrix), tender
https://www.tenderned.nl/aankondigingen/overzicht/415227.

#### Scenario: A former employee receives the monthly RVU

@e2e exclude Payroll-run behaviour with no screen of its own, and every regime leaf in nl-2026 is still unverified, so a live run lists the person as regime-unverified and no e2e journey can reach a paid benefit payslip until a maintainer confirms the figures; verified by PayrollRunServiceSpecialRegimesTest::testAFormerEmployeeReceivesTheMonthlyBenefit
- **GIVEN** an employee who left on 30 June 2026 with an active monthly RVU entitlement of
  2000.00 from July
- **WHEN** a payroll officer calculates the 2026-07 run
- **THEN** a benefit payslip of 2000.00 gross exists for that person, marked as a separate
  income relationship

#### Scenario: Salary and benefit in one month

@e2e exclude Payroll-run behaviour with no screen of its own, and every regime leaf in nl-2026 is still unverified, so a live run lists the person as regime-unverified and no e2e journey can reach a paid benefit payslip until a maintainer confirms the figures; verified by PayrollRunServiceSpecialRegimesTest::testSalaryAndBenefitInOneMonth
- **GIVEN** a person with a covering contract and an active wachtgeld entitlement in 2026-07
- **WHEN** the run is calculated
- **THEN** the person has one salary payslip and one benefit payslip in that run

### Requirement: Each regime SHALL be computed from sourced table data or not at all (REQ-PSR-002)

The tax table colour, whether employee insurances apply, the Zvw mode and, for early retirement,
the monthly threshold and final-levy rate SHALL come from the regime's leaves in the tables
corpus. When a leaf the regime needs is unverified or a placeholder, the run SHALL NOT compute
that payslip and SHALL list the person with the reason. Where the treatment depends on how the
benefit qualifies (an RVU benefit as wage from a former or a current employment, Handboek
Loonheffingen 2026 par. 8.2.1, 8.2.2, 9.3.2 and 9.3.3), the entitlement SHALL record its
`wageKind` and the run SHALL read the leaves of that wage kind; an entitlement without one reads
`former-employment`.

Rows: `dm-rvu`, `td-political-office-holders` (humaniq matrix).

#### Scenario: An unverified regime pays nothing

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/PayrollRunServiceSpecialRegimesTest.php (testAnUnverifiedRegimePaysNothing) (phpunit)

- **GIVEN** the wachtgeld regime's Zvw leaf marked as a placeholder
- **WHEN** the run reaches an active wachtgeld entitlement
- **THEN** no payslip is written for it and the run lists the person as `regime-unverified`

#### Scenario: The wage kind picks the RVU treatment

@e2e exclude Payroll-run outcome with no screen of its own; verified by PayrollRunServiceSpecialRegimesTest::testTheWageKindPicksTheEarlyRetirementTreatment and TaxTablesSpecialRegimesTest::testTheEarlyRetirementTreatmentFollowsTheWageKind
- **GIVEN** an active RVU entitlement with `wageKind` `former-employment` (the default), and one
  with `wageKind` `current-employment`
- **WHEN** the run reaches them
- **THEN** the first is paid on the green table with the withheld Zvw contribution and no
  employee insurance premiums, read from `specialRegimes.rvu.wageKinds.former-employment`
- **AND** the second reads `specialRegimes.rvu.wageKinds.current-employment` (white table,
  werkgeversheffing) and, while a leaf of that set is unverified, is listed as
  `regime-unverified` naming that leaf

### Requirement: The engine SHALL withhold Zvw when the regime says so and SHALL compute the RVU final levy (REQ-PSR-003)

The payroll pack SHALL compute the Zvw either as the employer's levy or as a contribution
withheld from net pay at the tables' withholding rate, per the input mode, and a payslip SHALL
record the mode used. For an early-retirement benefit the pack SHALL compute the employer's
final levy on the part of the benefit above the monthly threshold as an employer cost. With the
default mode and no threshold every figure SHALL equal the pack's result before this change.

Rows: `dm-rvu` (humaniq matrix), changelog
https://community.visma.com/t5/Releases-YouServe/tkb-p/nl_ys_vismayouserve_releases/page/3.

#### Scenario: A benefit with withheld Zvw
@e2e exclude covered by tests/Unit/Payroll/SpecialRegimeCalculationTest.php::testWithheldZvwLowersNetAndIsNoEmployerCost and tests/Unit/Service/PayrollRunServiceSpecialRegimesTest.php::testAFormerEmployeeReceivesTheMonthlyBenefit (phpunit): asserted from the declaration or the service, no browser needed

- **GIVEN** a benefit payslip under a regime whose Zvw mode is withholding
- **WHEN** it is calculated
- **THEN** the payslip shows Zvw withheld at 4.85% of the capped base, net pay lower by that
  amount, and `zvwMode` `inhouding`

#### Scenario: The final levy on the excess
@e2e exclude covered by tests/Unit/Service/PayrollRunServiceSpecialRegimesTest.php::testTheFinalLevyAndWhatIsNotPaid (phpunit): the Then is decided server-side and the test asserts it on the service/controller result the page shows verbatim
@e2e exclude covered by SpecialRegimeCalculationTest::testTheFinalLevyFallsOnTheExcessOnly (levy on the excess only, added to employer charges, net pay unchanged) and PayrollRunServiceSpecialRegimesTest::testTheFinalLevyAndWhatIsNotPaid (phpunit)

- **GIVEN** a monthly RVU benefit above the regime's monthly threshold
- **WHEN** it is calculated
- **THEN** the payslip shows a final levy equal to the rate times the excess, as an employer
  cost that does not change net pay

#### Scenario: A lump sum at the special rate

@e2e exclude A lump sum needs an engine-calculated run on a live instance to reach a payslip; the run is covered by PayrollRunServiceSpecialRegimesTest::testALumpSumAtTheSpecialRate and ::testALumpSumWithoutAnAnnualWageIsNotPaid, the term by BenefitEntitlementPayTest::testTheMonthsALumpSumCovers
- **GIVEN** an RVU entitlement paid as one sum covering 24 months, settling in 2026-09
- **WHEN** the 2026-09 run is calculated
- **THEN** the sum is taxed at the special rate and the final levy uses 24 times the monthly
  threshold

### Requirement: Political office holders SHALL be paid under their own regime (REQ-PSR-004)

A contract SHALL be able to be a political office with its role and term. The run SHALL pay it
under the political-office regime, without employee insurance premiums, and the contract page
SHALL link to the post-office allowance entitlement recorded when the term ends.

Rows: `td-political-office-holders` (humaniq matrix), tender
https://www.tenderned.nl/aankondigingen/overzicht/415227.

#### Scenario: An alderman's payslip
@e2e exclude covered by PayrollRunServiceSpecialRegimesTest::testAnAldermansPayslip (werknemersverzekeringen 0, not verzekeringsplichtig, specialRegime politiek-ambt) (phpunit)

- **GIVEN** a contract of type political office with role alderman, covering 2026-05
- **WHEN** a payroll officer calculates the 2026-05 run
- **THEN** the alderman's payslip shows no unemployment, disability or sickness insurance
  premiums and names the political-office regime

#### Scenario: Wachtgeld after the term

@e2e exclude The activation guard is the register's lifecycle (NoSelfApprovalGuard) and every regime leaf in nl-2026 is still unverified, so a live run lists the person as regime-unverified and no e2e journey can reach a paid benefit payslip until a maintainer confirms the figures; the benefit payslip is verified by PayrollRunServiceSpecialRegimesTest::testSalaryAndBenefitInOneMonth
- **GIVEN** an alderman whose term ended on 31 March 2026
- **WHEN** an HR adviser records the wachtgeld entitlement from the Appa decision and another
  HR adviser activates it
- **THEN** the April run produces a benefit payslip for the former alderman
