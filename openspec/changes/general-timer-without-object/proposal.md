# General timer without an object

## Why

The Launchpad "Uren deze week" widget gets a "Timer starten" action (launchpad#5117). An
employee starts work before they know, or care yet, which case, ticket or project it is for.
Today a timer needs a host object: `RunningTimerService::start()` refuses a start without one.
So the action has nothing to call.

## What changes

- A timer start with neither `domainObjectType` nor `domainObjectRef` starts a **general
  timer**: an open time entry with `origin: timer` and no host object. Half a reference stays
  refused with 400.
- The one-running-timer rule covers general timers: a second start, general or on an object,
  answers 409 with the entry that runs.
- Mijn uren (`/mijn/uren`) shows the caller's running timer and since when, with a stop
  control, and offers to start a general timer when none runs.
- `/mijn/uren?timer=start` starts a general timer once: it shows a running timer instead of
  starting a second, and drops the query so a reload starts nothing.
- Booking a stopped general entry lets the employee choose the object it was for (follow-up
  story ConductionNL/humaniq#2046).

## Impact

- `lib/Service/RunningTimerService.php`, `lib/Controller/TimeEntryController.php`
- `src/views/MyHoursTimer.vue`, `src/utils/generalTimerDeepLink.js`, `src/registry.js`,
  the MijnUren page in `src/manifest.d/hr-timesheet.json`
- Story: ConductionNL/humaniq#2027. Used by ConductionNL/launchpad#5117.
