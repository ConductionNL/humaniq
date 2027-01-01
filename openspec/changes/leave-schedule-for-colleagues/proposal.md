# Colleagues see who in their unit is on leave

Story ConductionNL/humaniq#2268. `GET /api/leave/schedule` composes a department schedule, but nothing in `src/` reads it and it still shows a colleague's submitted request as unavailability. This change shows a reader who may not see a request in full approved leave only, lets the endpoint default to the caller's own colleagues when no unit is named, adds each colleague's name to the entries, and reads the endpoint on a new "Who is away" page and a "Who is away" widget on My HR. A submitted request is not a plan yet, and a redacted entry would still tell colleagues the person has asked for leave.

Not in this change: pointing the `LeaveSchedule` page at the endpoint. That page keeps its approve and reject actions over LeaveRequest.
