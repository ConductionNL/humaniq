# Tasks

- [x] 1. Write the OpenSpec change for this report (proposal, spec delta with the story's scenarios, tasks)
- [x] 2. Define the template `wpm-report` in humaniq's register configuration (business kilometres per mode and fuel and their totals; the headcount stays in the step, see the proposal)
- [x] 3. Parity test: the old WPM report code against the template on one fixture
- [x] 4. Point the screen, route, exports and schedules at the engine; keep only the commuting step, the headcount, the trips without a mode and the stored `WpmReport` save
- [ ] 5. Remove the old classes, routes and tests (done for the business kilometres: their aggregation is gone from `WpmReportService`; the service and `WpmReportRun` stay for the commuting step, the headcount and the trips without a mode until the engine can compute those, see the proposal)
  - [x] 5a. The engine now covers the remaining figures (openregister#17767, #17163): the register ships `wpm-commute-report` (sumexpr over the arrangements, the calculator's 214-day rule written as `distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 30`), `wpm-headcount-report` (people employed on a day of the year) and a rows section for trips without a mode
  - [x] 5b-i. `WpmTemplateFigures` and `WpmTemplateRender` read the commuting template, the headcount template and the listed trips without a mode (unit tests on the json shapes)
  - [x] 5b-ii. `WpmReportService.compile` takes every figure from the engine (one render per template); the golden file for the old service's fixtures is unchanged but for the listed commuting arrangement's kilometres (see the proposal)
  - [ ] 5c. `WpmReportRun` and the aggregation code are gone; `WpmReportService` stays as the save of the `WpmReport` object (the story's "stored `WpmReport` save"). Remaining: remove the now unused `TravelAllowanceCalculator` wiring if nothing else needs it
