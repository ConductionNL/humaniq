## ADDED Requirements

### Requirement: Hours SHALL be proposed from blocks of touched objects (REQ-DTL-001)

The system SHALL group the caller's events per object into blocks that run from the first to the last event on that object. A gap of more than 15 minutes between two events on the same object SHALL end a block; a gap of exactly 15 minutes SHALL NOT. A calendar appointment the caller organised or accepted SHALL be one block from its start to its end, without the gap rule; a declined, cancelled or all-day appointment SHALL make no block. During any minute that n blocks cover, each of those blocks SHALL get 1/n of that minute, so the proposed total never exceeds the wall-clock time covered.

#### Scenario: A block runs from the first to the last event on an object
@e2e exclude covered by tests/Unit/Service/DayTimeline/DayTimelineHoursTest.php::testABlockRunsFromTheFirstToTheLastEvent (phpunit): events at 09:00, 09:05 and 09:20 make one block from 09:00 to 09:20 and 20 minutes; the block builder has no browser surface

- **GIVEN** events on case A at 09:00, 09:05 and 09:20, and none later
- **WHEN** the timeline proposes hours
- **THEN** case A has one block from 09:00 to 09:20, which is 20 minutes

#### Scenario: A gap longer than 15 minutes ends a block
@e2e exclude covered by tests/Unit/Service/DayTimeline/DayTimelineHoursTest.php::testAGapLongerThanFifteenMinutesEndsABlock and ::testAGapOfExactlyFifteenMinutesDoesNotEndABlock (phpunit): two blocks and 20 minutes in total, and a gap of exactly 15 minutes keeps one block

- **GIVEN** events on case A at 09:00 and 09:10, then at 09:40 and 09:50
- **WHEN** the timeline proposes hours
- **THEN** case A has two blocks, 09:00 to 09:10 and 09:40 to 09:50, which is 20 minutes in total
- **AND** a gap of exactly 15 minutes does not end a block

#### Scenario: Overlapping time is divided, never counted twice
@e2e exclude covered by tests/Unit/Service/DayTimeline/DayTimelineHoursTest.php::testOverlappingTimeIsDividedNeverCountedTwice (phpunit): 45 minutes to each of case A and lead B, 90 in total

- **GIVEN** case A has a block from 09:00 to 10:00 and lead B a block from 09:30 to 10:30
- **WHEN** the timeline proposes hours
- **THEN** 09:00 to 09:30 goes to A, 09:30 to 10:00 is split 15 minutes to A and 15 minutes to B, and 10:00 to 10:30 goes to B
- **AND** A is proposed 45 minutes and B 45 minutes, 90 minutes in total

#### Scenario: A calendar appointment is its own block
@e2e exclude covered by tests/Unit/Service/DayTimeline/DayTimelineHoursTest.php::testACalendarAppointmentTakesPartInTheDivision (phpunit: meeting M 50 minutes, case C 10, 60 in total) and tests/Unit/Service/DayTimeline/CalendarTimelineSourceTest.php::testOnlyAppointmentsTheCallerTakesPartInAreBlocks (a declined, cancelled or all-day appointment makes no block)

- **GIVEN** the caller attended meeting M from 11:00 to 12:00 and touched case C from 11:20 to 11:40
- **WHEN** the timeline proposes hours
- **THEN** M is one block from its start to its end and takes part in the division like any block
- **AND** M is proposed 50 minutes and C 10 minutes, 60 minutes in total
- **AND** a declined, cancelled or all-day appointment makes no block

### Requirement: The timeline SHALL be built from what the caller touched (REQ-DTL-002)

The system SHALL build the caller's timeline for one date from the caller's OpenRegister audit entries (read, create, update and delete), the caller's own Files activity and the calendar events the caller organised or accepted. An optional source for code activity SHALL be read when integriq provides it. Every event SHALL carry its time, its object, the object's title and its app. A source that is not available SHALL be left out, and the response SHALL name the missing sources.

#### Scenario: The timeline is built from what I touched
@e2e exclude covered by tests/Unit/Service/DayTimeline/DayTimelineServiceTest.php::testTheTimelineIsBuiltFromWhatTheCallerTouched (phpunit): the audit, Files and calendar parts are asked for the caller and give events for A, B and D and a block for M; no browser test reads the timeline

- **GIVEN** a caller who today opened case A, changed lead B, edited document D in Files and attended a meeting M
- **WHEN** the timeline for today is built for them
- **THEN** it holds events for A and B from the audit trail, for D from Files activity, and a block for M from the calendar
- **AND** every event carries its time, its object, the object's title and its app

#### Scenario: A missing source is skipped
@e2e exclude covered by tests/Unit/Service/DayTimeline/DayTimelineServiceTest.php::testAMissingSourceIsSkipped (phpunit): the unavailable sources are left out and named in the answer, the others still show, and an unavailable source is not read

- **GIVEN** an instance without the Activity app, without Calendar, or with audit trails switched off
- **WHEN** the timeline is built
- **THEN** that source is left out, the rest still shows, and the response says which sources were missing

### Requirement: Only the person themself SHALL see their timeline (REQ-DTL-003)

The timeline SHALL be computed on request for the caller only and SHALL NOT be stored. The endpoint SHALL take no user parameter and SHALL have no administrator override. No other API, report, flow or widget SHALL read raw timeline data. A proposal SHALL book nothing: no TimeEntry exists until the person confirms one, and managers' views of hours SHALL show only confirmed TimeEntries.

#### Scenario: Only the person themself sees their timeline
@e2e exclude covered in part by tests/Unit/Controller/DayTimelineControllerTest.php::testTheEndpointTakesNoUserParameter and ::testTheCallerGetsTheirOwnDay (phpunit): the endpoint and its route take no user, and the answer is read for the caller; that a manager, an HR user or an administrator is refused through every other Humaniq API or page is not asserted here

- **GIVEN** employee E's timeline
- **WHEN** E's manager, an HR user or a Nextcloud administrator asks for E's timeline through any Humaniq API or page
- **THEN** they get nothing (403 or 404)
- **AND** the timeline API answers for the caller only

#### Scenario: A proposal books nothing

- **GIVEN** a timeline with proposed hours
- **WHEN** the day passes and nobody confirms anything
- **THEN** no TimeEntry exists for those proposals

### Requirement: The timeline SHALL be off until an administrator switches it on (REQ-DTL-004)

The admin setting "Day timeline" SHALL default to off. While it is off, no timeline SHALL be built and no audit, Files, calendar or code-activity data SHALL be read for it. The setting SHALL say that the works council must consent first (WOR article 27) and link to the privacy explanation.

#### Scenario: The timeline is off until an administrator switches it on
@e2e exclude covered by tests/Unit/Service/DayTimeline/DayTimelineServiceTest.php::testNothingIsReadWhileTheTimelineIsOff, tests/Unit/Controller/DayTimelineControllerTest.php::testSwitchedOffAnswers403 and tests/Unit/Service/DayTimeline/DayTimelineSettingsTest.php::testItIsOffByDefaultAndWhenTheTogglesCannotBeRead (phpunit): nothing is read while it is off, the endpoint answers 403 with the switched-off reason, and the setting defaults to off

- **GIVEN** a fresh installation, or one where an administrator has not switched the day timeline on
- **WHEN** a user calls the timeline endpoint
- **THEN** no timeline is built and no source is read; the answer says an administrator can switch it on
