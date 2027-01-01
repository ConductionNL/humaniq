# Design: payroll-audit-report

## Decision: a template on the report engine, not a GeneratedDocument type

Two routes were on the table (ConductionNL/humaniq#1833):

- (a) a docudesk `GeneratedDocument` of type `payroll-audit-report`, with `employeeId` no longer required and a new `payrollRunId`;
- (b) a report template on OpenRegister's generic report engine, with docudesk only rendering it.

**Decided: (b)** (Ruben, 27 Dec 2026). Every report runs on the engine (epic ConductionNL/.github#1208), so the report gets the engine's exports, schedules and read rights for free, and the four shipped employee documents keep their required `employeeId`. The chain check needed an engine section; that is the `audit-chain` section type (ConductionNL/openregister#19449, merged 28 Dec 2026).

## Template

`payroll-audit-report` reads `humaniq` / `Payslip` filtered on `payrollRunId = {$param payrollRunId}`. The engine always narrows a section to the render's period on a date property, `_created` by default. A run is one period and the report covers all of it, so the render service asks for a period from the run's creation to the day after the render, which holds every payslip of the run. The `runChain` section names its own schema (`PayrollRun`) and filters on the metadata column `_uuid`, so it does not take the template's payslip filter.

## The per-payslip fields

`engineVersion` and `calculatedAt` live on `PayrollRun`, `engineInputSnapshot` on `Payslip`. The engine cannot list rows yet, so the render service joins them per payslip after the engine render. This step is removed when the engine's row-list section ships (ConductionNL/openregister#17163).

## Without docudesk

The service checks that docudesk is enabled before it renders the document. Without it the request ends with status `skipped-no-docudesk`, the same degradation the employee documents use. It never throws for a missing docudesk.
