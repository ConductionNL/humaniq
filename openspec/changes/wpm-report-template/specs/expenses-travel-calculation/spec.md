## ADDED Requirements

### Requirement: The WPM report is a report template on OpenRegister's engine

Humaniq SHALL ship a report template `wpm-report` in its register configuration. For one administration and year it gives the business kilometres per transport mode and fuel type from approved and reimbursed travel claims, the number of people employed in the year against the threshold of 100, and the totals. The route that compiles the report, the screen, the exports and the schedules SHALL read the engine's render of that template, so the user's read rights limit what is counted. Whatever the engine cannot yet compute (the per-row commuting kilometres under the 214-day rule) SHALL stay in one small named step, and the change names it.

#### Scenario: The template gives the same figures
- **GIVEN** a fixture of expense claims, commuting arrangements and employees, and the figures the current WPM report code produces for it
- **WHEN** the template `wpm-report` renders through the engine for the same administration and year
- **THEN** every figure equals the old output, or this change names each deliberate difference
- @e2e exclude covered in part by `tests/Unit/Service/WpmReportTemplateParityTest.php::testTheTemplateGivesTheSameBusinessKilometresAsTheOldReport` (phpunit); the business kilometres equal the old service's figures for one fixture, with the engine replaced by a fake that mimics it; the other figures and a real engine run are not asserted

#### Scenario: The screen and the route read the engine
- **GIVEN** the WPM report in humaniq
- **WHEN** a user opens it, or a caller asks for its figures or an export
- **THEN** the figures come from the engine (its json output, or its csv, xlsx, ods, html and pdf writers), exports and schedules are the engine's, and the user's read rights limit what is counted
- @e2e exclude covered in part by `tests/Unit/Service/WpmReportReadsEngineTest.php::testCompileAsksTheEngineForTheTemplateAndReportsItsFigures` and `::testWithoutTheInstalledTemplateTheReportIsRefusedWhateverTheClaimsSay` (phpunit); the service renders the installed template once as json for the year and reports what the engine gave, and has no aggregation of its own to fall back on; the screen, the exports and schedules and the read-rights limit are not asserted

#### Scenario: The app's own report code is gone
- **GIVEN** humaniq main after this change
- **WHEN** the tree is searched for the classes `WpmReportService` and `WpmReportRun`
- **THEN** the aggregation code no longer exists, the route answers from the engine render, and gate-119's count for the app is not higher
- @e2e exclude not covered, spec ahead of code: task 5 of the change is open, `WpmReportService` and `WpmReportRun` still exist for the commuting step, the headcount and the trips without a mode until the engine can compute those, so a search for them would find them
