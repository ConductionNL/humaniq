---
capability: hours-leaf
status: done
built_by: openspec/changes/archive/2026-09-11-hours-leaf-for-any-object
---

# hours-leaf Specification

**Status**: done
**Scope**: humaniq
**OpenSpec changes**:
- [hours-leaf-for-any-object](../../changes/archive/2026-09-11-hours-leaf-for-any-object/) _(archived 2026-09-11; merged as humaniq#287, #412, #416, #418 and #420, with dossiq#2368, #2494 and #2510)_ - humaniq supplies the hours surface for any object as an OpenRegister integration leaf, so a consuming app places the leaf instead of querying humaniq's register. The continuation adds the leaf bundle that was never built, the KPI shape, the booking dialog and the administration link, and a timer stored as one open time entry.

## Purpose

Answer one question about any object in the fleet: how much time has been spent on
it, by everyone and by you, and let a reader add to that figure without leaving the
page they are on.

Hours belong to humaniq (ADR-107 decision 6), so humaniq renders them. Before this
capability a consuming app had to aggregate humaniq's register from its own manifest,
which reads `0` on an install without humaniq, and `0` is exactly what an object with
no hours reads. The failure and the success looked the same, on every object, for as
long as it shipped.

A leaf whose app is absent is never registered, so that failure mode stops existing
rather than being handled.

## Requirements

### Requirement: Humaniq supplies the hours surface for any object
Humaniq SHALL register an OpenRegister integration leaf `humaniq-hours` that
renders the hours booked against an arbitrary host object, so a consuming app
places the leaf rather than querying Humaniq's `TimeEntry` register itself.

The leaf SHALL identify the host object the way Humaniq stores it:
`domainObjectType` is the `<app>:<schema>` literal and `domainObjectRef` is the
object's uuid.

#### Scenario: A case detail page shows hours without reading Humaniq's register
- **WHEN** a consuming app places the `humaniq-hours` leaf on an object detail page
- **THEN** the widget reads time entries filtered on that object's
  `domainObjectType` and `domainObjectRef`, and the consuming app's own manifest
  contains no query against the `humaniq` register.

@e2e exclude covered in part by `tests/Unit/Service/ObjectWeekHoursTest.php` (phpunit), which asserts the time-entry read is filtered on `domainObjectType` and `domainObjectRef`; the consuming app's manifest holding no humaniq query lives in that app's repository and is not asserted here

#### Scenario: The surface is absent when Humaniq is
- **WHEN** the consuming app is installed and Humaniq is not
- **THEN** no `humaniq-hours` leaf is registered, so the host renders no hours
  surface at all — rather than a tile showing `0`, which is what a real zero
  shows.

### Requirement: An unreadable total is not rendered as a number
The widget SHALL distinguish "no hours booked" from "hours could not be read".

#### Scenario: The read fails
@e2e exclude covered in part by tests/js/hoursCardTimerStates.test.mjs ("an unreadable week says nothing instead of a total of 0", node:test): a missing week or an error reads as unreadable and draws no week line, and the template shows the unread line before the people and the empty line; the card on a consuming app's page is not rendered here
- **WHEN** the time-entry query returns an error
- **THEN** the headline figure renders a dash and an error line, and never `0`.

#### Scenario: The object genuinely has no hours
@e2e exclude covered in part by tests/js/hoursCardTimerStates.test.mjs ("a week that was read with no hours is a read week, not an unreadable one" and "a week that could not be read is told apart from a week with no hours", node:test): a successful empty read is not unreadable and the template carries the explicit empty line after the people list; the card on a consuming app's page is not rendered here
- **WHEN** the query succeeds and returns no entries
- **THEN** the headline renders `0` with an explicit empty line, which is a claim
  about the data the widget actually read.

### Requirement: Hours can be added from the surface that shows them
The leaf SHALL render as a card with its own chrome, and SHALL offer two
controls in its header: a stopwatch that starts and stops a timer, and ONE action
button that opens a menu holding booking hours and opening the hour
administration for that object. The stopwatch sits to the left of the action
button.

The card draws its own border because a mount-mode leaf is handed a bare
element: without chrome it reads as loose text between neighbouring cards that
have it. Its header SHALL be drawn the way the host draws every other card's
header on the page: a coloured icon and a bold title on the left, the controls
on the right, a rule beneath. The host cannot draw that header for a mount-mode
leaf, so the leaf copies the shape rather than inventing one.

The action menu SHALL open over neighbouring content rather than inside the
host's cell. The host places the card in a cell that scrolls, and a list
positioned inside that cell is clipped at its edge.

Booking hours SHALL open a dialog Humaniq renders in its own bundle, on the page
the reader is already on. Sending a reader to another app to book time against
the case in front of them loses the case, and every field the dialog would have
seeded has to be found again by hand.

Opening the administration SHALL be a link into Humaniq's time-entry index,
narrowed to this host object. The card itself lists NO bookings: a KPI answers
one question, and the rows behind the total are one press away for the reader
who wants them.

The stopwatch is its own control rather than a menu item because it is the
shortcut for work happening right now, and a shortcut behind a menu costs two
presses for the one thing that has to be instant.

#### Scenario: Booking hours from a case
- **WHEN** a user activates the book-hours action on a host object
- **THEN** a Humaniq dialog opens over the host page, seeded with that object's
  `domainObjectType` and `domainObjectRef`, so the reference is written by the
  integration rather than typed by an employee, and neither field is offered for
  editing.
- **AND** the dialog asks for the day, a start time and an end time, shows the
  hours it derives from that span before the user books, refuses an end at or
  before the start, and writes the entry in the clocked shape (`startedAt`,
  `endedAt`) so the server derives its hours the way it does for a stopped
  timer.

#### Scenario: The stopwatch shows that it is working
- **WHEN** a user presses the stopwatch and the server has not yet answered
- **THEN** the control shows a spinner in place of its icon and is marked busy,
  so a press that takes a moment to land does not look ignored.

@e2e exclude The spinner lives only between the press and the server's answer, on a consuming app's page. It was verified by hand on dossiq's case page with the start request held back; humaniq has no page that hosts the leaf.

#### Scenario: Opening the hour administration for a case
- **WHEN** a user activates the view-hours action
- **THEN** Humaniq's time-entry index opens filtered to that object's
  `domainObjectType` and `domainObjectRef`, showing every booking behind the
  total rather than the recent few.

#### Scenario: Running a timer against a case
- **WHEN** a user starts the timer and later stops it
- **THEN** a time entry carrying the host object's reference is written, and the
  widget's total reflects it without a page reload.

#### Scenario: The card lists no bookings
@e2e exclude covered by tests/js/hoursCardTimerStates.test.mjs ("the card lists the week per person and never the single bookings", node:test): the card's computed state and template branches are asserted on the component source, no browser needed
- **WHEN** the host object carries several bookings
- **THEN** the card shows only the total and the caller's share, and lists none
  of the bookings behind them, which stay reachable through View hours in the
  action menu.

#### Scenario: The controls in the card header
- **WHEN** the card renders
- **THEN** its header carries the card's icon and title on the left and, on the
  right, a stopwatch and then a single action button whose menu offers Book
  hours and View hours, rather than three separate buttons competing with the
  figure, and that header is drawn with the same rule, weight and spacing as
  the host's other cards on the page.


#### Scenario: The action menu is not clipped by the host
- **WHEN** the action button is pressed on a card whose host cell scrolls
- **THEN** the whole menu is visible over the neighbouring content, and a press
  outside it, Escape, a scroll or a resize closes it.


#### Scenario: The surface while the timer runs
- **WHEN** the timer is running
- **THEN** the tile shows the elapsed time in place of its figures and the timer
  control reads as a stop, so the reader can tell at a glance that the object is
  being worked on rather than having to remember starting it.

### Requirement: Both halves of the leaf agree
The leaf SHALL be declared on both its JS and PHP halves, and the values that
bind them SHALL agree: `id`, `label`, `icon`, `group`, `referenceType`,
`renderMode` and the `surfaces` list.

Both halves SHALL write the `surfaces` list out explicitly rather than relying on
a default, because a set declared by omission cannot be compared.

#### Scenario: A half is missing
@e2e exclude covered by integrationParityLeavesBundle.test.mjs 'a leaf registered client-side only fails, naming the orphan' and 'a second leaf registered server-side only fails, naming that leaf' (node)
- **WHEN** only one half declares the leaf
- **THEN** `scripts/check-integration-parity.sh` fails, naming the orphan — a
  PHP-only leaf is invisible in the UI and a JS-only leaf is invisible to every
  server-side consumer, and neither errors at runtime.

#### Scenario: The halves drift
@e2e exclude covered by integrationParityLeavesBundle.test.mjs 'a bound value that differs between the halves fails, naming the field and both values' (node)
- **WHEN** a bound value differs between the halves
- **THEN** the parity check fails naming the field and both values, because every
  way they drift is silent: a changed `renderMode` blanks the surface, a changed
  `label` makes one leaf look like two.

### Requirement: The leaf's client half ships as its own bundle
Humaniq SHALL build a `leaves` webpack entry emitting `js/humaniq-leaves.js`,
carrying the leaf registrations and nothing else.

OpenRegister's `LeafScriptListener` enqueues `js/<app>-leaves.js` on the pages of
apps that consume OpenRegister. An app that ships no such artifact is skipped,
by design, so that no page can ever enqueue a 404.

#### Scenario: The providing app ships no leaf bundle
@e2e tests/e2e/spec-coverage/hours-leaf-timer.spec.ts (the bundle must be served as JavaScript and register humaniq-hours)
- **WHEN** Humaniq registers the `humaniq-hours` leaf on both halves but builds
  no `leaves` entry
- **THEN** nothing loads the client half on a consuming page, so the surface is
  absent while the descriptor reaches OCS discovery, `getLeaves()` and the parity
  check unchanged. Every instrument reports success and the feature is not there.

#### Scenario: The bundle stays thin
@e2e exclude covered by leavesBundleBuild.test.mjs 'a production build produces the leaves bundle the loader looks for', which builds the entry and asserts no vue-router, pinia, src/main.js, src/store, manifest.json or CnAppRoot module in it (node)
- **WHEN** the `leaves` entry is built
- **THEN** it imports the leaf registrations only, and neither the router, the
  Pinia stores, the app shell nor `manifest.json`, because whatever it imports
  lands on every page of every consuming app.

### Requirement: The hours surface lists the week per person
The leaf SHALL render the hours booked against the host object in the ISO week it shows as one
row per person, most hours first, each with the person's name, their team when they have one,
their hours and a bar against the week's largest share, and SHALL draw the week's total in the
week line above (requirement "The week line names the object's hours in bold").

The rows and the total come from one read of `GET /api/time-entries/week`. A second request would
let the two disagree.

#### Scenario: A case with hours from several people
@e2e exclude covered by ObjectWeekHoursTest::testTheWeekIsSummedPerPersonMostHoursFirst (phpunit) for the per-person sums and their order, and tests/e2e/hours-leaf-card.spec.ts 'the card shows the totals and none of the bookings behind them' for the rendered row and week line (one person)
- **WHEN** three people have booked against the host object in the week shown
- **THEN** the card lists three rows, the person with the most hours first, each with that
  person's hours, and the week line shows the total of all three
- **AND** the caller's own row is not set apart: the card has no separate figure for the caller.

#### Scenario: The caller has booked nothing
@e2e exclude covered by ObjectWeekHoursTest::testTheWeekIsSummedPerPersonMostHoursFirst (phpunit): a person with no entries in the week has no row; the card draws the caller's absence as the absence of a row, not as a `0` line
- **WHEN** the object carries hours that week but none of them are the caller's
- **THEN** the card lists the people who did book and no row for the caller
- **AND** when nobody booked, the card says "No hours recorded on this item this week" with the
  week line at 0, and never an error line (a week that cannot be read says "The hours of this week
  are not known yet" instead, requirement "An unreadable total is not rendered as a number").

### Requirement: A running timer survives leaving the page
Starting the timer SHALL write a time entry carrying the host object's reference
and NO end, and the surface SHALL resolve the caller's running entry when it
mounts, so a timer started before navigating away is still running on return.

The running entry is the timer. There is no second place the state lives, so
there is nothing that can disagree with it.

#### Scenario: Leaving and returning mid-timer
@e2e exclude covered by tests/js/hoursCardTimerStates.test.mjs ("leaving and returning: the timer on this item shows as running here with a stop control", node:test): the card's computed state and template branches are asserted on the component source, no browser needed
- **WHEN** a user starts the timer on a host object, navigates away, and later
  opens that object again
- **THEN** the surface mounts showing the timer running, counting from the stored
  start, with a stop control rather than a start one.

#### Scenario: A timer running against a different object
@e2e exclude covered by tests/js/hoursCardTimerStates.test.mjs ("a timer running on another item leaves this card idle, with the stopwatch disabled and named", node:test): the card's computed state and template branches are asserted on the component source, no browser needed
- **WHEN** a user with a timer running against object A opens object B
- **THEN** B's surface says a timer is running elsewhere, and its stopwatch is
  present but disabled with that reason as its accessible name, because the
  constraint is per user and not per object. The control stays visible so the
  card keeps one shape in every state; a stopwatch that vanishes reads as a
  broken card rather than as a rule.

### Requirement: A user has at most one running timer
The server SHALL refuse to start a timer for a caller who already has one
running, and SHALL be the place that refusal is decided.

A guard that lives only in the widget is not a guard: two tabs, two objects, or a
reload mid-request each defeat it, and each writes a second open entry that no
stop will ever close.

#### Scenario: Starting a second timer
@e2e tests/e2e/spec-coverage/hours-leaf-timer.spec.ts (409 already-running naming the object, and no second row written)
- **WHEN** a caller with a running entry asks to start another
- **THEN** the request is refused, naming the object the running timer belongs
  to, and no second open entry is written.

#### Scenario: Stopping someone else's timer
@e2e tests/e2e/spec-coverage/hours-leaf-timer.spec.ts (a second user naming the admin's entry id is refused and the admin's timer stays running)
- **WHEN** a caller asks to stop a running entry that is not theirs
- **THEN** the request is refused, because the entry is resolved from the caller
  rather than from an id the caller sends.

### Requirement: An entry without an end is a running timer, not a defective booking
An entry carrying `startedAt`, no `endedAt` and `origin: timer` SHALL be
accepted, stamped and aggregated as zero hours, and SHALL NOT be refused by the
span validation that governs a finished booking.

The `origin` marker is what separates the two. Without it, an entry that simply
lost its end on the way in is indistinguishable from a timer, and it would then
be picked up as one: a permanently running timer nobody started and no stop will
ever close. So a missing end is refused exactly as it is today unless the write
says it is a timer.

#### Scenario: Writing the open entry
@e2e tests/e2e/spec-coverage/hours-leaf-timer.spec.ts (origin timer, a start, no end, zero hours; the stamped employee fields are not asserted)
- **WHEN** a timer start writes an entry with no end and `origin: timer`
- **THEN** the entry is stamped with its employee, user, administration and
  parent timesheet as any entry is, its `hours` is `0`, and the span checks that
  refuse an end before a start are skipped rather than applied to a missing end.

#### Scenario: A finished booking that lost its end
@e2e tests/e2e/spec-coverage/hours-leaf-timer.spec.ts
- **WHEN** a write carries a start, no end, and any origin other than `timer`
- **THEN** it is refused with the message it is refused with today, because it is
  a booking that cannot say how long it lasted rather than one that is still
  running.

#### Scenario: The parent timesheet while a timer runs
@e2e exclude covered by TimesheetAggregationServiceTest::testARunningTimerEntryCountsAsZero (phpunit)
- **WHEN** a timesheet holds a running entry alongside finished ones
- **THEN** its total counts the running entry as zero, so a timer in progress
  never inflates a total that has not been worked yet.

#### Scenario: Stopping the timer
@e2e tests/e2e/spec-coverage/hours-leaf-timer.spec.ts (the same row is closed and the timer reads as none afterwards)
- **WHEN** the end is written
- **THEN** the ordinary derivation computes `hours` from the span and the parent
  timesheet's total takes it up, without the entry having been anything other
  than one row throughout.

<!-- Synced from openspec/changes/estimate-spent-and-remaining-on-an-hours-leaf/specs/, which shipped without
     reaching this file. The @spec tags in lib/ and src/ already point here. -->

### Requirement: An expected effort SHALL be recordable against any host object (REQ-HL-EST-001)

humaniq SHALL provide a `TimeEstimate` schema in register `hrmq` holding the expected
hours for one host object. It SHALL identify the host object the way humaniq already
stores one: `domainObjectType` is the `<app>:<schema>` literal and `domainObjectRef`
is the object's uuid. It SHALL carry `estimatedHours`, an optional `role`, and an
`enforced` flag defaulting to false.

An object MAY carry one estimate per role plus at most one estimate with no role. A
second estimate for the same object and the same role SHALL be refused.

Candidate C-reporting-17 (`reporting.tsv:36`), relevance `could`, driven passers
gitlab, kanboard and request-tracker. GitLab's evidence: `time_estimate` beside
`total_time_spent`, readable in human form both ways. The lane names ledger row
10.13.

#### Scenario: A bezwaar is estimated per role
@e2e tests/e2e/spec-coverage/hours-leaf-estimate.spec.ts
- **GIVEN** a case estimated at six juridisch hours and two vakafdeling hours
- **WHEN** the estimates are written
- **THEN** both exist against the same object, each naming its role

#### Scenario: One role, one estimate
@e2e tests/e2e/spec-coverage/hours-leaf-estimate.spec.ts
- **GIVEN** an object already carrying a juridisch estimate
- **WHEN** a second juridisch estimate is written for it
- **THEN** the write is refused

### Requirement: Remaining effort SHALL be derived and never stored (REQ-HL-EST-002)

humaniq SHALL answer remaining effort as estimated hours minus hours booked, computed
on read from the time entries that exist at that moment. Remaining SHALL be
answerable per role and in total. No object SHALL hold a stored remaining figure.

#### Scenario: Deleting an entry moves the remainder at once
@e2e tests/e2e/spec-coverage/hours-leaf-estimate.spec.ts
- **GIVEN** an object estimated at eight hours with six booked, so two remain
- **WHEN** a two-hour entry is deleted
- **THEN** the next read reports four remaining, with no recomputation job in between

#### Scenario: An overrun reads as a negative remainder, not as zero
@e2e tests/e2e/spec-coverage/hours-leaf-estimate.spec.ts
- **GIVEN** an unenforced estimate of four hours with six booked
- **WHEN** remaining is read
- **THEN** it reports minus two, so the overrun is visible rather than clipped

### Requirement: The hours surface SHALL show estimated and remaining beside spent (REQ-HL-EST-003)

The KPI tile specified by this capability SHALL show estimated hours and remaining
hours beside the total it already shows. Where an estimate carries a role, the tile
SHALL be able to show the figures per role.

When the host object has no estimate, the tile SHALL show the spent total, SHALL say
that no estimate is set, and SHALL NOT render a remaining figure. A remaining of zero
means the estimate is used up, and an object with no estimate has not used anything
up.

#### Scenario: Three numbers on a case that has an estimate
@e2e exclude the KPI tile renders inside a consuming app's page, which this repo's e2e instance has no host for; the three figures it renders come from GET /api/time-entries/estimate, driven in tests/e2e/spec-coverage/hours-leaf-estimate.spec.ts
- **GIVEN** a case estimated at eight hours with three booked
- **WHEN** the leaf renders
- **THEN** the tile shows eight estimated, three spent and five remaining

#### Scenario: No estimate is said, not shown as zero
@e2e tests/e2e/spec-coverage/hours-leaf-estimate.spec.ts (the endpoint answers hasEstimate false and a null remainder, which is what the tile renders the no-estimate line from)
- **GIVEN** a case with two hours booked and no estimate
- **WHEN** the leaf renders
- **THEN** the tile shows two spent, says no estimate is set, and shows no remaining
  figure

#### Scenario: The timer still owns the tile while it runs
@e2e exclude a presentation invariant on a leaf mounted in another app's page; the running-timer block in CnHoursWidget.vue is untouched by this change, and the estimate lines are added to the IDLE block only
- **GIVEN** a case with an estimate and a running timer
- **WHEN** the leaf renders
- **THEN** the existing running-timer presentation is unchanged and the estimate
  figures do not replace it

### Requirement: An enforced estimate SHALL refuse a booking past its ceiling (REQ-HL-EST-004)

When a `TimeEstimate` carries `enforced` true, humaniq SHALL refuse a new time entry
whose hours would carry the matching total past `estimatedHours`. The refusal SHALL
happen in the write path and SHALL name the estimate, the ceiling and the hours left.
An estimate with `enforced` false SHALL refuse nothing.

Stopping a running timer SHALL always land, even past the ceiling, and the overrun
SHALL be recorded. Time already worked is a fact, and a register that refuses a fact
reports a smaller number than the truth.

Candidate C-reporting-23 (`reporting.tsv:21`), relevance `could`. **No driven
passer.** The evidence is easy-redmine's documented "How to restrict logging more
time than the estimate", admitted under decision D21 and labelled documented here.

#### Scenario: A booking past a capped estimate is refused with the numbers in it
@e2e exclude covered by tests/Unit/Service/TimeEstimateServiceTest.php::testABookingPastAnEnforcedCeilingIsRefusedWithTheNumbers (phpunit): with a four-hour enforced estimate and three booked, a one-hour entry fits and a two-hour entry is refused naming the 4 uur ceiling and the 1 uur left; the Playwright estimate test asserts the refusal only
- **GIVEN** an enforced estimate of four hours with three booked
- **WHEN** a two-hour entry is written
- **THEN** the write is refused and the refusal names the estimate, the four-hour
  ceiling and the one hour left

#### Scenario: A ceiling on one role does not block another
@e2e tests/e2e/spec-coverage/hours-leaf-estimate.spec.ts
- **GIVEN** an enforced juridisch estimate that is used up, and an unenforced
  vakafdeling estimate on the same object
- **WHEN** a vakafdeling entry is written
- **THEN** it is accepted

#### Scenario: A timer stopped over the ceiling records the truth
@e2e exclude needs a timer left running across the ceiling, which the e2e instance cannot hold; covered by TimeEstimateServiceTest::testAStoppedTimerLandsPastTheCeiling and TimeEstimateListenerTest::testAStoppedTimerIsNeverStopped, with the refused manual booking beside them as the control
- **GIVEN** an enforced estimate of four hours and a timer that has run for five
- **WHEN** the timer is stopped
- **THEN** the entry is written with five hours, the remainder reads minus one, and
  nothing is discarded

#### Scenario: The default refuses nothing
@e2e tests/e2e/spec-coverage/hours-leaf-estimate.spec.ts (the unenforced vakafdeling estimate accepts a booking past it and reports a negative remainder)
- **GIVEN** an estimate written without `enforced`
- **WHEN** any booking is made against the object
- **THEN** it is accepted whatever the total becomes

### Requirement: A consuming app SHALL write the estimate and SHALL NOT hold the model (REQ-HL-EST-005)

A consuming app MAY write a `TimeEstimate` for an object it owns, from its own
policy: a case type's budgeted hours, a project's planned effort. The expected number
belongs to the consuming app. The object, the derived remainder and the enforcement
belong to humaniq. A consuming app SHALL NOT hold its own estimate field and SHALL
NOT query the `hrmq` register to read one.

#### Scenario: A case type's budget becomes an estimate on creation
@e2e exclude the writing app is dossiq; humaniq's half is the schema and the endpoint, and the consuming side belongs to that app's own change
- **GIVEN** a case type declaring eight budgeted hours
- **WHEN** a case of that type is created
- **THEN** the consuming app writes one `TimeEstimate` against the new case, and
  holds no hours field of its own

#### Scenario: The refusal reads the same wherever the booking is made
@e2e tests/e2e/spec-coverage/hours-leaf-estimate.spec.ts (the refusal is issued on the OpenRegister write path, which is the path both the leaf and a consuming app's own screen take)
- **GIVEN** an enforced estimate that is used up
- **WHEN** a booking is attempted from the leaf and from the consuming app's own
  screen
- **THEN** both receive humaniq's refusal, naming the same ceiling

### Requirement: The hours surface shows the week per person

`GET /api/time-entries/week` SHALL answer, for a signed-in caller, the ISO week holding `date` (`YYYY-MM-DD`, today when left out) on the object named by `domainObjectType` and `domainObjectRef`: `week`, `weekStart`, `weekEnd`, `total` and `people`, each person with `userId`, `displayName`, `team` and `hours`, most hours first. It SHALL count only the time entries OpenRegister lets the caller read, only those dated in the week and only those with numeric hours. Without a session it SHALL answer 401, without the object or with a date that is not a day 400, both before anything is read, and on a failed read 500, never a zero. The hours surface SHALL draw the week header, one row per person with a bar, and an inline booking form.

#### Scenario: a week on a case
@e2e exclude covered by ObjectWeekHoursTest::testTheWeekIsSummedPerPersonMostHoursFirst and ObjectHoursControllerTest::testACallerGetsTheWeek (phpunit)
- **GIVEN** time entries on case-1 in week 41 of 2026: Pieter 4 and 2.5 hours, Lars 3, Marloes 2, and entries outside the week or without hours
- **WHEN** a signed-in caller who may read them asks for the week of 8 October
- **THEN** the answer is week 41, 5 to 11 October, 11.5 hours, Pieter 6.5, Lars 3, Marloes 2, each with a name and the team of their active placement

#### Scenario: refused before reading
@e2e exclude covered by ObjectHoursControllerTest::testRefusalsReadNothing and testTheWholeAnswerOfEveryRequest (phpunit)
- **WHEN** a request has no session, names no object, or names a day that is not a day
- **THEN** it is refused and no entry is read

### Requirement: The hours surface takes its host's title

`CnHoursWidget` SHALL title its card with the `title` its host passes and SHALL fall back to "Hours booked" without one.

#### Scenario: dossiq titles the card
@e2e exclude covered by tests/js/hoursCardHostTitleAndCompactTimer.test.mjs ("the card reads the title its host passes" and "without a host title the card falls back to \"Hours booked\"", node:test): the caption is the title the host passes, so the Dutch wording is the host's own translation; the card sits on a consuming app's page that humaniq does not host

- **GIVEN** dossiq places the leaf with the title "Record hours"
- **THEN** the card reads "Uren registreren" in Dutch, not "Geboekte uren"

### Requirement: The week is answered only to a reader of the object

`GET /api/time-entries/week` SHALL answer 404 to a signed-in caller who may not read the host object named by `domainObjectType` and `domainObjectRef`, as OpenRegister decides with the caller's access rules and tenancy, and SHALL read no time entry for that caller. A type that is not `<register>:<schema>`, or an OpenRegister that cannot answer, SHALL be treated as not readable. For a reader it SHALL count every time entry on the object in the week, however many the object holds.

#### Scenario: a user who cannot open the case
@e2e exclude covered by ObjectHoursControllerTest::testACallerWhoMayNotReadTheObjectGetsNotFound (phpunit)
- **GIVEN** a case the caller may not read
- **WHEN** they ask for the week's hours on it
- **THEN** the answer is 404 and no entry is read

#### Scenario: a busy object
@e2e exclude covered by HoursRegisterGatewayTest::testACallerScopedReadPagesPastTheLookupLimit, 1,203 entries read as the caller (phpunit)
- **GIVEN** 1,203 time entries on one object
- **WHEN** a reader's week is read
- **THEN** every entry is read, not the first 500

### Requirement: The hours leaf on a row is one hours field booked with the row's note

With `surface: "row"` the hours leaf SHALL render one labelled "Hours" field and no card, and SHALL read no hours,
timer or estimate up front. When the host dispatches the document event `cn-record-notes:recorded` whose
`detail.objectId` is the leaf's object, and the field holds a positive number of hours of at most 24 (a decimal
comma read as a point), the leaf SHALL book those hours on the object for today with `detail.note` as the
description, and clear the field. An event for another object, or an empty or invalid field, SHALL book nothing.

#### Scenario: DqCloseDay Uren

- **GIVEN** the "Advies boomdeskundige beoordelen" row with "1" in Uren and a note
- **WHEN** the reader presses Vastleggen
- **THEN** the note is recorded and 1 hour is booked on that task, described by the note

@e2e exclude covered in part by `tests/js/rowHours.test.mjs` (node): the typed hours are read, and the leaf books only for its own object on the host's recorded-note event; the booking being described by the note is not asserted, and the row sits on a consuming app's page that humaniq does not host

### Requirement: The week line names the object's hours in bold

The hours card's week line SHALL draw the hours booked on the object in bold, in the place the translated sentence puts them.

#### Scenario: DqCase "Uren registreren"
@e2e exclude covered by tests/js/weekLineParts.test.mjs (node): "splits the translated line around the hours, the hours strong" asserts the line "Week 41 · 5 okt tot en met 11 okt · 11,5 uur op deze zaak" splits with "11,5 uur" as the only strong part
- GIVEN 11,5 hours are booked on the case in week 41
- THEN the week line reads "Week 41 · 5 okt tot en met 11 okt · 11,5 uur op deze zaak" with "11,5 uur" in bold

### Requirement: The board look booking form reads as drawn

On a host's board look the week line SHALL be 14px, and the booking form's labels 14px at 600 on the normal line, 6px above their field, with 12px between the fields.

#### Scenario: DqCaseMore "Uren registreren"
@e2e exclude a visual measurement, covered at the stylesheet by tests/js/hoursCardBoardForm.test.mjs (node: the labels are 14px at 600, 6px above their field, the fields 12px apart) and tests/js/hoursCardBoardHeader.test.mjs (node: the body starts 14px under the 34px header row, so the form's first row is 16px under the title). The rendered pixel position is not measured in a browser.
- GIVEN dossiq shows the hours card on its board look
- THEN the label "Datum" is 14px at 600 and the form's first row sits 16px under the card's title

### Requirement: The board look header sits on one baseline

On a host's board look the compact hours card SHALL set its title, week line and Actions button on one baseline, with the Actions button 34px high and the card's content 14px under the header row.

#### Scenario: DqCase "Uren registreren" (board look header sits on one baseline)
@e2e exclude a visual measurement, covered at the stylesheet by tests/js/hoursCardBoardHeader.test.mjs (node: the header and its controls sit on one baseline, the Actions button is 34px high, the body starts 14px under the header row). The title's 32px top offset is not asserted and the rendered position is not measured in a browser.
- GIVEN dossiq shows the hours card on its board look
- THEN the title's top is 32px under the card's edge and the form's first row stands 16px under the title, as drawn

### Requirement: A host can name the object in the week line

With `objectNoun` set the week line SHALL end "on <noun>" with the noun in the
reader's language when humaniq knows it, else as written; without it the line
SHALL end "on this item".

#### Scenario: a dossiq case
@e2e exclude covered by tests/js/weekLineParts.test.mjs (node): "the Dutch catalogue writes the hours as uur" asserts the catalogue ends the week line "{hours} op {object}" and writes "{hours} h" as "{hours} uur", and nl.json maps "this case" to "deze zaak"
- GIVEN the hours card on a case with `objectNoun: "this case"` and 11.5 h this week
- WHEN a Dutch reader opens it
- THEN the week line ends "11,5 uur op deze zaak"

### Requirement: A compact header keeps the timer

With `compactHeader` the header SHALL show the title, the week and the Actions
menu only. The timer SHALL stay reachable as an Actions menu item and as a
"Start timer" button under the form, and while it runs on this object as a
"Stop the timer" button.

#### Scenario: starting a timer from under the form
@e2e exclude covered by tests/js/hoursCardHostTitleAndCompactTimer.test.mjs ("with a compact header the timer is a button under the form that starts the timer", node:test): the button is the compact header's own control and calls the same toggleTimer as the header stopwatch; the card sits on a consuming app's page that humaniq does not host

- GIVEN the hours card with `compactHeader` and no timer running
- WHEN the reader presses "Timer starten" under the form
- THEN a timer starts on this object, as the header stopwatch did

### Requirement: The card can say where its hours come from

With `sourceNote` the card SHALL end with a note that hours are recorded
through humaniq and that the card is left out without it.
