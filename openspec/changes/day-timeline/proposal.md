# Day timeline: propose my hours from what I touched

## Why

Employees write their hours from memory at the end of the day. Humaniq can build a private timeline of the day from what the person actually touched, and propose hours per object from it. The sources are OpenRegister's audit trail (reads and writes), Files activity and the calendar. Story: ConductionNL/humaniq#2028.

A timeline of what an employee opened and changed is an employee monitoring system under the Dutch Works Councils Act (WOR) article 27, and it is personal data under the GDPR. So the timeline is off until an administrator switches it on. Only the person themself can read it. It books nothing by itself.

## What changes

- A pure block builder and division rule turn events into proposed minutes per object. Events on one object form a block from the first to the last event. A gap of more than 15 minutes ends the block. A calendar appointment is one block from its start to its end. Overlapping minutes are divided equally between the blocks that cover them.
- Sources: OpenRegister audit entries of the caller, Files activity of the caller, and calendar events the caller organised or accepted. There is also an optional seam for integriq code activity. A missing source is skipped and named in the response.
- One caller-only endpoint, `GET /api/my-day/timeline?date=YYYY-MM-DD`. It takes no user parameter and has no admin path.
- An admin setting "Day timeline", off by default. It says the works council must consent first.

## Impact

- New capability spec `day-timeline`.
- Code under `lib/Service/DayTimeline/`, an endpoint and route, and an admin setting.
- Nothing is stored. Proposals create no TimeEntry.
