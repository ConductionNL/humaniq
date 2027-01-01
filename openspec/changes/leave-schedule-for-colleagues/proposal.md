# Colleagues see who in their unit is on leave

Story ConductionNL/humaniq#2268. `GET /api/leave/schedule` composes a department schedule, but nothing in `src/` reads it and it still shows a colleague's submitted request as unavailability. This change is the first slice: a reader who may not see a request in full is shown approved leave only. A submitted request is not a plan yet, and a redacted entry would still tell colleagues the person has asked for leave.

Not in this slice: pointing the `LeaveSchedule` page at the endpoint, letting the endpoint default to the caller's own unit, and the "Who is away" widget on My HR.
