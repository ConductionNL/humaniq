# Design: close the day

## Decisions

1. **Rows are computed on the server.** `GET /api/my-day/close` returns the day timeline's proposal per object, less the minutes already booked on that object that day, without the rows the caller discarded. The page only renders them.
2. **A booked row is keyed to its object by `sourceRef`.** The timeline's object key (an OpenRegister `register/schema/uuid`, a file id or a calendar event) is written to the TimeEntry's `sourceRef`, and the proposal subtracts entries by that key. `domainObjectType`/`domainObjectRef` only fit OpenRegister objects of a known app, so they cannot key calendar events or files.
3. **Booking goes through the hours store, not the cross-app booking event.** `TimeEntryRequestedEvent` books an object once and is meant for imports. A confirmed row is a normal booking: it is saved through `HoursRegisterGateway::save`, so `TimeEntryStampListener` stamps the employee, user and administration and refuses what the hours leaf refuses (approved timesheet, absence activity). Its start is the row's first block and its end start plus the minutes.
4. **Discards are a user preference.** One `closeDayDiscarded` value per user holds the discarded objects per day, the last 62 days. Only the user's own session reads or writes it.
5. **The page is a `decision-list` widget.** Each row takes one answer, `book` (with optional minutes and activity) or `discard`, posted to `POST /api/my-day/close/answer`. Every endpoint resolves the caller from the session and takes no user parameter.
