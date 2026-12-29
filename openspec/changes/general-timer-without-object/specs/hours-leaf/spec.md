## MODIFIED Requirements

### Requirement: A user has at most one running timer
The server SHALL refuse to start a timer for a caller who already has one
running, and SHALL be the place that refusal is decided. The rule SHALL cover
general timers, which run without a host object, exactly as it covers timers on
an object.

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

#### Scenario: Starting a general timer
@e2e tests/e2e/spec-coverage/hours-general-timer.spec.ts (200 with an open timer entry that carries no object)
- **GIVEN** an employee with no running timer
- **WHEN** they call `POST /api/time-entries/timer/start` without `domainObjectType`
  and `domainObjectRef`
- **THEN** a running time entry is created for them with no host object
- **AND** the response is 200 with the running entry, not 400

#### Scenario: Half a reference is still refused
@e2e tests/e2e/spec-coverage/hours-general-timer.spec.ts (400 for a ref without its type, and no row written)
- **WHEN** a caller starts a timer with only one of `domainObjectType` and
  `domainObjectRef`
- **THEN** the server answers 400 and writes nothing

#### Scenario: A general timer blocks a second timer
@e2e tests/e2e/spec-coverage/hours-general-timer.spec.ts (409 for a general and for an object start while a general timer runs)
- **GIVEN** an employee with a running general timer
- **WHEN** they start another timer, general or on an object
- **THEN** the server answers 409 and returns the general entry that is running

#### Scenario: A general timer belongs to the caller
@e2e exclude caller scoping is server-side and needs two seeded employees; covered by RunningTimerServiceTest::testAGeneralTimerIsStoppedThroughTheCallerOnly and the existing "Stopping someone else's timer" e2e
- **GIVEN** two employees each with a general timer running
- **WHEN** one of them reads `GET /api/time-entries/timer` or calls stop
- **THEN** they see and stop only their own timer; no request parameter can name
  another user's timer

## ADDED Requirements

### Requirement: Mijn uren shows the running timer
Mijn uren SHALL show the caller's running timer, general or on an object, with the
moment it started and a control to stop it, and SHALL offer to start a general
timer when none runs.

#### Scenario: The running general timer is visible
@e2e tests/e2e/spec-coverage/hours-general-timer.spec.ts (the bar on /mijn/uren names the running timer and offers Stop timer)
- **GIVEN** an employee with a general timer running
- **WHEN** they open Mijn uren
- **THEN** they see that a timer runs and since when, with a stop control

### Requirement: A general timer starts from a link
`/apps/humaniq/mijn/uren?timer=start` SHALL start a general timer when none runs
and SHALL show the running timer otherwise, never starting a second. After it is
handled the query SHALL be dropped, so a reload starts nothing.

#### Scenario: Launchpad starts the timer from a link
@e2e tests/e2e/spec-coverage/hours-general-timer.spec.ts (opening the link twice leaves exactly one running timer)
- **GIVEN** an employee on the Launchpad Vandaag board
- **WHEN** they choose "Timer starten" in the "Uren deze week" menu, which opens
  `/apps/humaniq/mijn/uren?timer=start`
- **THEN** Mijn uren opens and starts a general timer, or shows the one already
  running without starting a second

### Requirement: A general entry is linked to its object when booked
Booking a stopped general timer entry SHALL let the employee choose the case,
ticket or project it was for, and SHALL save the entry with that
`domainObjectType` and `domainObjectRef`. An entry with no object SHALL still be
bookable as general time.

#### Scenario: Link the object when booking
@e2e exclude built by ConductionNL/humaniq#2046 (the object picker on the booking form), which adds its Playwright test
- **GIVEN** a stopped general timer, which leaves an entry with no host object
- **WHEN** the employee books it in Mijn uren
- **THEN** they can choose the case, ticket or project it was for, and the entry
  is saved with that `domainObjectType` and `domainObjectRef`
- **AND** an entry with no object can still be booked as general time when the
  employee's administration allows it
