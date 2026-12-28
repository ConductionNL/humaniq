# Proposal: payroll-audit-report

## Why

An auditor asks a payroll administrator to show how every payslip of a run was calculated and that the record was not changed afterwards. REQ-AUDP-004 asked for that report, but it was deferred: it was written as a docudesk `GeneratedDocument`, and `GeneratedDocument.employeeId` is required while a payroll run has no single employee. Ruben decided on 27 Dec 2026 (ConductionNL/humaniq#1833) that every report runs on OpenRegister's report engine (epic ConductionNL/.github#1208). Docudesk only renders it.

## What changes

- Humaniq ships a second report template, `payroll-audit-report`, as a seed object of OpenRegister's `report-templates` register, next to `wpm-report` in `lib/Settings/register.d/hr-report-templates.json`. It takes one parameter, `payrollRunId`, and reads the `Payslip` objects of that run:
  - `payslips`: the number of payslips in the run.
  - `engineVersions`: the payslips counted per engine version they were calculated with.
  - `payslipChain`: an `audit-chain` section, OpenRegister's check of the audit-trail hash chain over the run's payslips.
  - `runChain`: an `audit-chain` section over the `PayrollRun` object itself.
- A humaniq service renders the template through the engine for one run, and adds what the engine cannot list yet: each payslip's `engineVersion` and `calculatedAt` (from its run) and its `engineInputSnapshot`. The result is the report's `auditReport` data.
- The report is rendered through docudesk when docudesk is installed. Without docudesk the request ends `skipped-no-docudesk` and nothing throws.
- `occ humaniq:payroll:audit-report <runId>` requests the report and prints its status, the number of payslips and the chain verdict.
- `GeneratedDocument.employeeId` stays required; this route does not need the four employee letters to change.

## Gaps the engine has today

The engine groups and counts rows; it does not list them. A per-payslip table (engine version, calculation time, input snapshot) needs a row-list section, which the engine story for conditions and row lists (ConductionNL/openregister#17163) adds. Until then the humaniq service reads those three fields per payslip itself. When row lists ship, the template gains that section and the service step goes.

## Out of scope

- A new document type or a change to `GeneratedDocument`.
- Any hashing or chain code in humaniq: the chain check is the engine's `audit-chain` section.
