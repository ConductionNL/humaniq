# Tasks

- [x] 1. Write the OpenSpec change for this report (proposal, spec delta with the story's scenarios, tasks)
- [x] 2. Define the template `wpm-report` in humaniq's register configuration (business kilometres per mode and fuel and their totals; the headcount stays in the step, see the proposal)
- [x] 3. Parity test: the old WPM report code against the template on one fixture
- [x] 4. Point the screen, route, exports and schedules at the engine; keep only the commuting step, the headcount, the trips without a mode and the stored `WpmReport` save
- [ ] 5. Remove the old classes, routes and tests (done for the business kilometres: their aggregation is gone from `WpmReportService`; the service and `WpmReportRun` stay for the commuting step, the headcount and the trips without a mode until the engine can compute those, see the proposal)
  - [x] 5a. The engine now covers the remaining figures (openregister#17767, #17163): the register ships `wpm-commute-report` (sumexpr over the arrangements, the calculator's 214-day rule written as `distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 30`), `wpm-headcount-report` (people employed on a day of the year) and a rows section for trips without a mode
  - [ ] 5b. `WpmTemplateFigures` and `WpmTemplateRender` read the three templates; parity tests cover the commuting and headcount figures; the route stops calling `WpmReportService` for them
  - [ ] 5c. Remove `WpmReportService`, `WpmReportRun`, their contract binding and tests
