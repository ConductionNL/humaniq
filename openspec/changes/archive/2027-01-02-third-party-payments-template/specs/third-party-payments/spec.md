## ADDED Requirements

### Requirement: The yearly third-party payments report SHALL take its figures from a report template (REQ-UBD-004)

The yearly third-party payments report SHALL take its figures from the report template `third-party-payments`, rendered by OpenRegister's report engine for one administration over one calendar year. The IB47 message SHALL be written by an adapter that maps the template's rows into the IB47 format and computes no figures itself. Exports and schedules of the report SHALL be the engine's own, and the reader's read rights SHALL limit what is counted. The engine counts only the payments the caller can read, so only a user who reads every payment of the administration SHALL assemble the report. A template without its per-payee section ("Payments per payee") SHALL make assembling answer `engine-unavailable` (503) and store nothing.

#### Scenario: The template gives the same figures
- GIVEN a fixture of third-party payments and the totals per payee the current report code produces for it
- WHEN the template `third-party-payments` renders through the engine for the same administration and year
- THEN every total equals the old output, or this change names each deliberate difference

#### Scenario: A missing per-payee section takes the 503 path
- GIVEN the `third-party-payments` template without a section titled "Payments per payee"
- WHEN the report is assembled
- THEN assembling answers `engine-unavailable` (503) and stores nothing, instead of `nothing-to-report`

#### Scenario: The screen and the route read the engine
- GIVEN the third-party payments report in humaniq
- WHEN a user opens it or a caller asks for its figures or an export
- THEN the figures come from the engine (json output, or the engine's csv, xlsx, ods, html and pdf writers), exports and schedules use the engine's, and the user's read rights limit what is counted

#### Scenario: The IB47 adapter stays and reads the template
- GIVEN the template's json output for a year
- WHEN the IB47 file is produced
- THEN the adapter only maps the template's rows into the IB47 format and computes no figures itself

#### Scenario: The app's own report code is gone
- GIVEN humaniq main after this change
- WHEN the tree is searched for `ThirdPartyReportService`, `ThirdPartyReportRun` and the figure code of `ThirdPartyReportController`
- THEN they no longer exist except the IB47 adapter, their routes are removed or answer from the engine render, and gate-119's count for the app is not higher
