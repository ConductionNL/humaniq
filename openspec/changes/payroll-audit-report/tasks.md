# Tasks: payroll-audit-report

- [x] Decide the route (DECIDED by Ruben, 27 Dec 2026: a template on OpenRegister's generic report engine, epic ConductionNL/.github#1208; docudesk only renders it)
- [x] Open the OpenSpec change and rewrite REQ-AUDP-004 for the template route
- [x] A `payroll-audit-report` engine template over a run's payslips (engine version, calculation time, input snapshot), its audit-trail entries, and an `audit-chain` section for the chain check
- [x] Render it through docudesk, ending `skipped-no-docudesk` when docudesk is absent
- [x] Link both scenarios in `openspec/specs/audit-trail-payroll/spec.md` to their tests
