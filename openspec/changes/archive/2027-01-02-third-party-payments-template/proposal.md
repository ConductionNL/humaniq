# Proposal: third-party-payments-template

## Why

Humaniq assembles the yearly third-party payments report (uitbetalingen aan derden, the IB47 message) in its own code: `ThirdPartyReportService`, `ThirdPartyReportRun` and `ThirdPartyReportController` (836 lines). OpenRegister's report engine already computes, exports and schedules report templates with the caller's read rights. A second report path in the app means two places to fix, and no exports or schedules for this report.

## What changes

- Humaniq's register configuration ships a report template `third-party-payments`, owned by humaniq, as a seed object of OpenRegister's `report-templates` register in `lib/Settings/register.d/hr-report-templates.json`, next to `wpm-report`. It takes one parameter, `administrationId`, and is rendered over the calendar year on `paidOn`:
  - per payee: one grouped section over `ThirdPartyPayment` rows, grouped by `payeeId`, with the sum of `amount` and the sum of `expenseAllowance`.
  - payment dates: one rows section listing `payeeId` and `paidOn` of every payment, sorted by `paidOn`. The engine's grouped `min` and `max` are numeric (`ReportMetricGroups` casts each value to a number), so they would turn 2026-03-15 into 2026; the first and last payment date are taken from these rows instead.
- A small step (`ThirdPartyTemplateFigures`) reads those sections out of the engine's json render into the report's totals per payee (amount plus expense allowance, in whole euros after the old rounding), ordered by first payment date and then payee id, as `totalsPerPayee()` does today.
- The IB47 adapter stays and is named after the standard, `Ib47MessageAdapter` (was `ThirdPartyReportService`), with its state `Ib47MessageRun` (was `ThirdPartyReportRun`): it maps those rows, the payee records and the administration into the IB47 message and computes no figures. The checks for missing payee data, the administration's tax number and address, and the software relation number stay with the adapter, because they are about the message, not about the figures.
- The route that assembles the report keeps its contract, takes its figures from the engine's json render and keeps the result as the `ThirdPartyReport` object the screen shows. When the engine cannot render (OpenRegister without the engine, or the template not installed), the route answers 503 and leaves the stored report as it was.
- Exports and schedules are the engine's own: OpenRegister's report screen and `POST /apps/openregister/api/reports/generate` (with `parameters.administrationId` and the year) export the template as csv, xlsx, ods, html or pdf, and a schedule stores the administration as its parameter value. Humaniq adds no export or schedule code.
- A parity test runs the old code and the template over one fixture and compares every figure.
- The old figure code and its tests are removed once the parity test is green; gate-119's count for the app does not rise.

## Deliberate differences

Measured by `tests/Unit/Service/ThirdPartyReportTemplateParityTest.php`, whose fixture gives identical totals:

- The old code rounded each payment's amount and expense allowance to cents before adding them; `ThirdPartyTemplateFigures` rounds the engine's sums once per payee. Amounts are entered in cents, so the two agree; stored values with sub-cent fractions could differ by one cent before the cut to whole euros.
- When more than 50,000 payments of one administration fall in the year, the payment dates section is cut at its limit; `ThirdPartyTemplateFigures` then refuses rather than guess a date, and the route answers 503. The old code had no such limit.
- The engine groups a payment without `payeeId` under an empty key; `ThirdPartyTemplateFigures` drops that row, as the old code skipped the payment.

## Out of scope

The yearly statement to one payee (REQ-UBD-003, `ThirdPartyStatementService`) and the filing of the message with the Belastingdienst.

Story: ConductionNL/humaniq#1783
