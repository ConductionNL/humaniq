# No example objects on install

## Why

Installing humaniq with "no demo data" still created 26 example employees, 7 administrations, payslips and payroll runs. The walkthrough answer only governed the mock register. `InitializeRegister` imports `humaniq_register.json` and every `register.d` fragment on install and upgrade, and those fragments carried about 310 hand-written objects.

## What changes

- The example records move from `lib/Settings/register.d` to `lib/Settings/demo.d`, file for file. `register.d` keeps the configuration: leave types, change approval rules, time activities, dossier requirements and the HR21 reference functions, plus the standard report templates.
- `DemoDataService` imports the `demo.d` records together with the mock dataset, only when an administrator picks the demo dataset.
- A unit test fails the build when a `register.d` fragment or the base register ships an object outside the configuration schemas, and names the fragment.
- Tests and the seed reference check read both directories.

## As built

The end-to-end seed script `tests/e2e/ci-seed.sh` reads the Bakker rejection reason from `demo.d`. The e2e instance still skips demo data, so specs that relied on the seeded people need the demo dataset installed first; that is a follow-up for the e2e setup.
