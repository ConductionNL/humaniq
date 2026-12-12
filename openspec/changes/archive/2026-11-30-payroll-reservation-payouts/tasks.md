## 1. Engine

- [x] 1.1 Add the `bijzondereBeloningen` group to `lib/Standards/tables/nl-2026.json` with
      sources and `checkAgainst` on any unverified leaf, and document it in `SCHEMA.md`. Verify:
      `TaxTables::load('nl-2026')` loads and a unit test reads one band.
- [x] 1.2 Add the `band` op to the registry, the vocabulary and validator gate 2. Verify: unit
      tests for the first, a middle and the open top band, and a validator test that an unknown
      op is still refused.
- [x] 1.3 Extend the pack with the two inputs, the special-rate binding and step, the
      end-of-year reserve and new golden vectors; bump `packVersion`. Verify: the nine existing
      fixtures pass unchanged and the new vectors pass through `PackValidator` gate 5.
- [x] 1.4 Carry the new inputs and outputs through `CalculationInput`, the mapper, the result
      and the payslip payload. Verify: unit test that a payslip with no special payment is
      byte-identical to before.

## 2. Payouts

- [x] 2.1 Add `ReservationPayoutService` with the annual wage rule (D3) and open-balance
      arithmetic (D4). Verify: unit tests for a full prior year, a starter, and a reserve
      partly paid.
- [x] 2.2 Add the schedule fields and the due-payout step in the run, including leavers (D5,
      D6). Verify: unit test that May pays June to May and a leaver's final period pays both
      reserves.
- [x] 2.3 Mark payouts paid and tick the offboarding checkbox on run approval. Verify: unit
      test that a replayed approval writes nothing twice.

## 3. IKB

- [x] 3.1 Add `IkbBudget`, `IkbSpendRequest` with its lifecycle and balance guard, and the
      contract rates. Verify: `occ app:update` imports them and a guard test refuses a request
      above the balance.
- [x] 3.2 Add accrual on approval and the three settlements (D8). Verify: unit tests that a
      payout is a special payment, a leave spend adds hours without money, and an exempt goal
      writes one WKR row.

## 4. Pages and seed

- [x] 4.1 Add payout and IKB pages, a self-service IKB page, and the new payslip fields.
      Verify: `npm run check:manifest` exits 0.
- [x] 4.2 Seed the IKB rate, one request and the schedule. Verify: `npm run check:seed-refs`
      exits 0.

## 5. Verification

- [x] 5.1 e2e test or a reason-bearing `@e2e exclude` per scenario (gate 19), and `@spec` tags
      on every new method (gate 16).
- [x] 5.2 One live check on a dev instance: calculate a May run with a holiday allowance payout
      and read the special-rate line; record screenshots in the PR.
      Done 2026-11-30 on a sandbox instance (Nextcloud 34, MariaDB, OpenRegister main, humaniq with
      the transcribed 2026 special-rate table): `tests/e2e/spec-coverage/payroll-reservation-payouts.spec.ts`
      passes. Its own employee (3,800.00 a month, wit, BSN and verified identity) in a run-scoped
      administration gets a 2026-05 payslip with Special payment 304.00, Special rate 50.47 (annual
      wage 49,248), Wage tax on the special payment 153.43, gross 4,104.00 and net 3,231.74 (3,081.17 +
      304.00 - 153.43), the special-rate figures of
      `PayrollRunServiceTest::testReservePayoutsArePaidAtTheSpecialRate`. Screenshots:
      `docs/static/img/screenshots/payroll-reservation-payouts-may-payslip.png` and
      `payroll-reservation-payouts-special-rate-line.png`.
