## 1. Data

- [x] 1.1 Add `BenefitEntitlement` with its lifecycle, the `political-office` contract fields
      and the payslip fields. Verify: `occ app:update` imports the register and
      `npm run check:schema-l10n` exits 0.
      (`register.d/hr-special-regimes.json`, `political-office` in `EmploymentContract.type`,
      `BenefitEntitlement` on the register; check:schema-l10n and the l10n parity check exit 0;
      `SpecialRegimesDeclarationTest`. The live `occ app:update` import was not run here.)
- [x] 1.2 Add the `specialRegimes` group to the tables with sources and `checkAgainst` on every
      unverified leaf. Verify: `TaxTables::load('nl-2026')` loads and a unit test reads each
      regime.
      (`specialRegimes` in `nl-2026.json` with `rvu`, `wachtgeld`, `politiek-ambt`; every leaf
      `verified: false` with `checkAgainst` until a maintainer confirms the figures;
      `TaxTables::specialRegime()`; `TaxTablesSpecialRegimesTest`.)

## 2. Engine

- [x] 2.1 Add the `zvwMode` input, the gated `zvwInhouding` step and golden vectors, and report
      the mode from `PayrollCalculator`. Verify: the nine fixtures pass unchanged and the
      withholding vector passes gate 5.
      (Pack input `zvwMode`, binding `zvwMode`, `zvw` gated on the levy, `zvwInhouding`
      reduces net; `InsuranceTariffs.zvwMode`, `CalculationResult.zvwMode` from the pack; the
      ten existing fixtures pass unchanged, `zvw-inhouding.json` is a pack vector.)
- [x] 2.2 Add the `rvuThreshold` input and the `rvuEindheffing` step. Verify: a golden vector for
      a benefit above the threshold gives the levy on the excess only.
      (Inputs `rvuThreshold` and `rvuFinalLevyRate`, the rate passed by the run from the regime
      leaf so the pack resolves no unverified leaf; `rvuEindheffing` employer cost;
      `CalculationResult.rvuFinalLevyCents`; `rvu-final-levy.json` vector; the new snapshot keys
      appear only on a benefit so ordinary snapshots stay byte-identical.)

## 3. Run

- [x] 3.1 Add the benefit pass and the extended payslip key. Verify: unit tests that a leaver
      with an active entitlement gets a benefit payslip and a person with salary and benefit
      gets two payslips.
      (`PayrollRunService::payBenefits()` after the employee loop; benefit payslips keyed by
      `benefitEntitlementId`, salary payslips by employee as before; `BenefitEntitlementPay`
      for the period amount; `PayrollRunServiceSpecialRegimesTest`, `BenefitEntitlementPayTest`.)
- [x] 3.2 Pass regime values for entitlements and office contracts, refusing unverified leaves.
      Verify: unit tests that an alderman's payslip has zero employee insurance and an
      unverified regime lists `regime-unverified`.
      (Entitlement kind and `political-office` contracts read `TaxTables::specialRegime()`;
      table colour, insurances, Zvw mode and the RVU threshold and rate become inputs; the
      payslip carries `specialRegime` and `rvuEindheffing`.)
- [x] 3.3 Pay a lump-sum RVU through the special-rate path. Verify: unit test that the levy
      threshold is multiplied by the months covered.
      (A lump sum is the run's special payment, never a monthly wage: `benefitSlip()` passes it
      as `SpecialPayment` with the annual wage the reservation payouts' rule gives (last year's
      twelve payslips, else the person's monthly wage times twelve plus holiday allowance), and
      `benefitInput()` multiplies the RVU threshold by `BenefitEntitlementPay::monthsCovered()`.
      The pack's `rvuEindheffing` reads `grossWithSpecial`, which is `tvl` without a special
      payment, so a periodic RVU is unchanged. A lump sum without an end date is listed
      `lump-sum-no-term`, one without an annual wage `lump-sum-no-annual-wage`.
      `PayrollRunServiceSpecialRegimesTest::testALumpSumAtTheSpecialRate`,
      `::testALumpSumWithoutAnAnnualWageIsNotPaid`, `BenefitEntitlementPayTest::testTheMonthsALumpSumCovers`.)

## 4. Pages and seed

- [x] 4.1 Add entitlement pages and office fields on the contract page. Verify:
      `npm run check:manifest` exits 0.
      (`src/manifest.d/payroll-special-regimes.json`: index and detail with the activate/end
      lifecycle actions, a Payroll menu entry; the contract page shows the office fields in its
      data widget and lists the person's benefit entitlements; check:manifest, parity
      (`--update`), l10n parity and test:js pass.)
- [x] 4.2 Seed the RVU entitlement and the alderman. Verify: `npm run check:seed-refs` exits 0.
      (`benefit-degroot-rvu`, monthly 2000.00 from 2026-07; `employee-wethouder` with
      `contract-wethouder-ambt` as wethouder; `BenefitEntitlement.administrationId` is now the
      plain administration key like every other schema; check:seed-refs passes.)

## 5. Verification

- [x] 5.1 e2e test or a reason-bearing `@e2e exclude` per scenario (gate 19), and `@spec` tags
      on every new method (gate 16).
      (A reason-bearing `@e2e exclude` on all eight scenarios, naming the unit test that covers
      each; every new method carries `@spec openspec/changes/payroll-special-regimes`.)
- [x] 5.2 One live check on a dev instance: calculate a run with the seeded RVU benefit and
      alderman and read both payslips; record screenshots in the PR.
      (Live PASS 2026-11-30 on a sandbox Nextcloud 34.0.6 + PostgreSQL 16, OpenRegister main,
      humaniq development with the wageKind change: `tests/e2e/spec-coverage/payroll-special-regimes.spec.ts`
      2 passed. The seeded de Groot and Hoekstra carry no BSN and a BSN change needs an approved
      change request, so the spec makes copies of both, BSN-verified, in a run-scoped
      administration, with the seeded entitlement (activated through its lifecycle) and the seeded
      political-office contract, and calculates their 2026-07 run. RVU benefit payslip of its own:
      gross 2000.00, loonheffing 454.67, no employee insurance, net 1448.33 (the 4.85% Zvw
      contribution withheld, Handboek par. 8.2.2). Alderman: gross 8250.00, loonheffing 3059.75,
      werknemersverzekeringen 0, net 5190.25. Screenshots:
      `docs/static/img/screenshots/payroll-special-regimes-rvu-2026-07.png` and
      `docs/static/img/screenshots/payroll-special-regimes-wethouder-2026-07.png`. Verified against
      the Handboek Loonheffingen 2026 (oktober): the political-office leaves, the RVU threshold and
      final levy, and the RVU treatment per `BenefitEntitlement.wageKind` (former employment, par.
      9.3.3 and 8.2.2); the current-employment employee insurance leaf and the wachtgeld leaves stay
      unverified and are not part of this check.)
