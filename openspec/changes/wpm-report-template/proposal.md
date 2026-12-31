# Proposal: wpm-report-template

## Why

Humaniq compiles the yearly werkgebonden personenmobiliteit (WPM) report in its own code: `WpmReportService` and `WpmReportRun` (442 lines), reached through the travel controller. OpenRegister's report engine already computes, exports and schedules report templates with the caller's read rights. A second report path in the app means two places to fix, and no exports or schedules for this report.

## What changes

- Humaniq's register configuration ships a report template `wpm-report`, owned by humaniq, as a seed object of OpenRegister's `report-templates` register (`lib/Settings/register.d/hr-report-templates.json`, the way pipelinq ships `pos-staff-sales`). It takes one parameter, `administrationId`, and is rendered over the calendar year on `expenseDate`:
  - business kilometres: one pivot section, the sum of `distanceKm` over `Expense` rows (category travel, travel type business, status approved or reimbursed), grouped by `transportMode` with a column per `fuelType`; the pivot's row and column totals are the totals.
- `WpmTemplateFigures` reads that section out of the engine's json render into the report's own rows (transport mode, fuel type or null, kilometres) and the total business kilometres, leaving out the row without a transport mode.
- The route that compiles the report (`POST /api/travel/wpm-report`) takes the business kilometres from the engine's json render of that template (`WpmTemplateRender`), and keeps the result as the `WpmReport` object the screen shows. When the engine cannot render (OpenRegister without the engine, or the template not installed) the route answers 503 and keeps the stored report as it was.
- Exports and schedules are the engine's own: the template is an object in OpenRegister's report-templates register, so OpenRegister's report screen and `POST /apps/openregister/api/reports/generate` (with `parameters.administrationId` and `year`) export it as csv, xlsx, ods, html or pdf, and a schedule stores the administration as its parameter value. Humaniq adds no export or schedule code.
- A parity test runs the old service and the template over one fixture and compares every figure.
- The old service, its run object, the contract binding and their tests are removed once the parity test is green.

## Gaps the engine has today (measured against the service)

The service does three things a plain grouped sum cannot:

1. **Commuting kilometres are computed per row.** Each approved or ended `CommuteArrangement` gives `distance one way x days per week x months active` under the 214-day rule, where the months active are counted from the start and end date inside the year. A grouped sum over a stored field cannot do that: it needs arithmetic inside the row (and a month count over a date range).
2. **Trips without a transport mode are listed, not counted.** The report names each such trip with its kilometres. The engine groups rows; it does not list the rows a group would drop.
3. **The result is kept** as one `WpmReport` object per administration and year, updated on every compile.

This change takes these ways forward, in order:

- Business kilometres and their totals move to the template now.
- The headcount stays in the same small step for now. "Employed at any moment of the year" is an overlap of the employment's start and end date with the year; a template period narrows one date property, and a filter cannot say "end date empty or on or after 1 January". The headcount moves when the engine can filter a period overlap.
- The commuting kilometres stay in a small humaniq step (the `TravelAllowanceCalculator` call and the month count) until the engine gains per-row arithmetic. That story is opened under the report-engine epic; when it ships, the step goes and the template carries the commuting section.
- The list of trips without a mode becomes an engine section filtered on an empty `transportMode`, if the engine can list rows; otherwise it stays in the same small step.
- Keeping the `WpmReport` object stays a save of the engine's render by the route.

## Deliberate differences

- The old code rounds the running sum to one decimal after every trip; the template sums exactly and `WpmTemplateFigures` rounds each mode and fuel cell once. On the parity fixture the figures are the same; a long list of trips with hundredths can differ by 0.1 km in a cell.
- The old code skips a trip with a distance of zero or below; the engine's sum adds a negative distance. A travel claim's `distanceKm` is not negative in practice, and a zero adds nothing.
- The engine's pivot total also counts the trips without a transport mode; the report's `totalBusinessKm` keeps the old meaning (only trips with a mode), and those trips stay listed by the small step.

- A commuting arrangement without a transport mode is listed with its id and title but with 0 kilometres. The engine lists the rows of a section, and cannot work out the per-row commuting kilometres in a list; the old code listed the kilometres the arrangement would have counted. The golden file records this one change (`tests/fixtures/golden/wpm-report.json`).
- The list of trips without a mode now reads the engine's `rows` sections of `wpm-report` and `wpm-commute-report`, so each entry's id and title come from the engine; the kilometres of a business trip are its own `distanceKm`, as before.
- The headcount and the commuting kilometres now come from `wpm-headcount-report` and `wpm-commute-report`. The expression writes the calculator's rule as `distance one way x days per week x months active x 214 / 30`, which equals the old `distance x 2 x 214 x (days / 5) x (months / 12)`; the 214 / 60 of the engine's own example leaves out the return trip.

## Out of scope

The travel claim and commuting calculators themselves (`TravelAllowanceCalculator`), and the filing of the figures with RVO.

Story: ConductionNL/humaniq#1779
