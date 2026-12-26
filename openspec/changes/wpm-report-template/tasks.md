# Tasks

- [x] 1. Write the OpenSpec change for this report (proposal, spec delta with the story's scenarios, tasks)
- [x] 2. Define the template `wpm-report` in humaniq's register configuration (business kilometres per mode and fuel and their totals; the headcount stays in the step, see the proposal)
- [x] 3. Parity test: the old WPM report code against the template on one fixture
- [x] 4. Point the screen, route, exports and schedules at the engine; keep only the commuting step, the headcount, the trips without a mode and the stored `WpmReport` save
- [ ] 5. Remove the old classes, routes and tests (done for the business kilometres: their aggregation is gone from `WpmReportService`; the service and `WpmReportRun` stay for the commuting step, the headcount and the trips without a mode until the engine can compute those, see the proposal)
