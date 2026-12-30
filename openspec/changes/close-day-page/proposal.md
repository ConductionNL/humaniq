# Close the day: confirm the hours the day timeline proposes

## Why

The day timeline (change `day-timeline`) proposes minutes per object the employee touched, but nothing turns that proposal into booked hours. An employee closing the day wants one page that shows the proposal, lets them confirm or change each row, and books nothing they did not confirm.

## What changes

- A page `/mijn/dag-afsluiten` under Mijn, declared in the manifest over shared components, with a date choice and the day total.
- One row per proposed object: title, app, blocks, the proposed minutes, the minutes already booked on it that day and the remainder; each row links to its object. Decisions in design.md.
- Confirming a row (as proposed or edited) books one TimeEntry through the hours leaf, with its validation, keyed to a register object by `domainObjectType` and `domainObjectRef` (a file or calendar row books without a host and is hidden for the day).
- Discarding a row hides it for that user and day; it books nothing.
- Every endpoint is caller-scoped: no user parameter, no admin path.

## Impact

- Backend: a proposal calculation in `lib/Service/DayTimeline/`, caller-scoped endpoints for the close-day rows, confirm and discard.
- Frontend: a manifest page and its menu entry.
- Tracking: ConductionNL/humaniq#2030.
