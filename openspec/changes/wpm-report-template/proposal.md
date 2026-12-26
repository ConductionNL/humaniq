# Proposal: wpm-report-template

## Why

Humaniq compiles the yearly werkgebonden personenmobiliteit (WPM) report in its own code: `WpmReportService` and `WpmReportRun` (442 lines), reached through the travel controller. OpenRegister's report engine already computes, exports and schedules report templates with the caller's read rights. A second report path in the app means two places to fix, and no exports or schedules for this report.

## What changes

- Humaniq's register configuration ships a report template `wpm-report`, owned by humaniq, over the schemas the service reads today:
  - business kilometres: a sum of `distanceKm` over `Expense` rows (category travel, travel type business, status approved or reimbursed, `expenseDate` in the year), grouped by `transportMode` and `fuelType`;
  - the employee count: a count of `Employee` rows employed at any moment of the year, compared with the threshold of 100;
  - total business kilometres, as a section without grouping.
- The route that compiles the report, the screen and every export and schedule read the engine's render of that template.
- A parity test runs the old service and the template over one fixture and compares every figure.
- The old service, its run object, the contract binding and their tests are removed once the parity test is green.

## Gaps the engine has today (measured against the service)

The service does three things a plain grouped sum cannot:

1. **Commuting kilometres are computed per row.** Each approved or ended `CommuteArrangement` gives `distance one way x days per week x months active` under the 214-day rule, where the months active are counted from the start and end date inside the year. A grouped sum over a stored field cannot do that: it needs arithmetic inside the row (and a month count over a date range).
2. **Trips without a transport mode are listed, not counted.** The report names each such trip with its kilometres. The engine groups rows; it does not list the rows a group would drop.
3. **The result is kept** as one `WpmReport` object per administration and year, updated on every compile.

This change takes these ways forward, in order:

- Business kilometres, the headcount and the totals move to the template now.
- The commuting kilometres stay in a small humaniq step (the `TravelAllowanceCalculator` call and the month count) until the engine gains per-row arithmetic. That story is opened under the report-engine epic; when it ships, the step goes and the template carries the commuting section.
- The list of trips without a mode becomes an engine section filtered on an empty `transportMode`, if the engine can list rows; otherwise it stays in the same small step.
- Keeping the `WpmReport` object stays a save of the engine's render by the route.

## Out of scope

The travel claim and commuting calculators themselves (`TravelAllowanceCalculator`), and the filing of the figures with RVO.

Story: ConductionNL/humaniq#1779
