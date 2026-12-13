# tests/postman: the collections CI runs

The Code Quality caller runs every `*.postman_collection.json` in this folder
(`enable-newman: true`, `newman-collection-path: tests/postman`) against a clean
Nextcloud with openregister main. `newman-seed-command` runs
`tests/e2e/ci-seed.sh` first (the same seed as Playwright). Nothing here depends
on demo data.

Both collections cover every route in `appinfo/routes.php` except the SPA page
routes (`/` and `/{path}`): 115 of 115 `/api` routes, plus
`/manifest.webmanifest` and `/service-worker.js` (measured 7 Dec 2026).
`00 setup` creates the non-admin user `newman-reach-user` and an app password per
user; `99 teardown` revokes them. Basic auth with the login password costs a slow
password hash per request, an app password does not.

## humaniq-api-read.postman_collection.json

Every GET route:

- the admin call: status and body shape. Routes with an id are called with a
  made-up id, so they assert the error path (404); routes that need a query
  parameter assert their 400 without it.
- an anonymous call that must be refused (401/403) and return no data. The
  public routes (`/api/openapi.json`, `/manifest.webmanifest`) assert their
  anonymous answer instead.
- a non-admin call: 403 where the route is admin-only, otherwise its answer.

## humaniq-api-write-guards.postman_collection.json

Every POST, PUT and DELETE route. It never calls a write that could succeed:

- an anonymous call with an empty JSON body that must be refused (401/403);
- a non-admin call with an empty body: 403 where the route is admin-only,
  otherwise its 400/404/409 error path (the test user has no employee record);
- where the route takes an id: the admin call with a made-up id, asserting the
  error path (404). Each admin call was made twice on the same instance and
  answered the same.

A write without an id is not called as admin: with an empty body it could
change settings or start a payroll run for real.

## humaniq-api-flows.postman_collection.json

Seeded success paths. `10` creates an Employee linked to `newman-reach-user`;
as that employee the collection clocks in and out (`20`), runs a time-entry
timer on the employee (`30`) and confirms an announcement (`50`); as admin it
reads history, dossier status, employments, the cost of a submitted leave
request (`40`) and who confirmed (`50`). Every write is read back, and the
anonymous, non-HR and state refusals (409 already open / already running /
already confirmed, 400 negative break, 404 concept) are asserted on the real
objects. `90 cleanup` deletes what it created, so it runs again on the same
instance. 51 requests, 85 assertions.

`60` seeds, as admin, two temporary contracts for that employee, an org unit, a
draft vacancy, an application on it and two evaluations, and reads them back
through humaniq's own routes: the contract chain (link 2 of 3, both contract ids
in order, also as the employee who owns it), the org unit's deployment view (the
current school year, a year asked for, a malformed year refused with 400), the
vacancy's matches (every score adds up from its parts), the evaluation summary
(empty, then the average per criterion in first-seen order) and the hire
proposal (the candidate's name split). A non-admin who is not the subject gets a
404 with only a message on each of those, never the object's data. It deletes
everything it created, and a deleted contract's chain answers 404. 28 requests,
49 assertions; each was checked by breaking the controller under it (sibling
lookup, school-year check, evaluation count, the RBAC lookup, the proposal) and
seeing it go red.

`61` seeds a concept roster, a shift, a two-day leave request for the employee
and two shifts for them, one on a leave day and one on a working day, and reads
`GET /api/roster/{rosterId}/leave`: no rows for an empty roster, none while the
leave is a draft, then, once it is submitted and approved, exactly one row for
the shift on the leave day ("On approved leave", "Blocks publishing") and none
for the working day. Anonymous is refused with 401; after cleanup the roster
answers 404. 17 requests, 29 assertions; red when the approved-status check or
the date-coverage check in `LeaveConflictCheckService` is broken.

`62` walks a hire: a new application answers 409 `not-hired` (and 404 to a
non-admin), then it moves through screening, interview and offer to hired; a hire
without a start date is refused with 400; a hire with a start date and name
answers 201 with the new employee and onboarding ids, the employee carries that
name and start date, a second hire answers 200 `already-linked` with the same
employee, and the hire proposal names it. 17 requests, 30 assertions; red when
`HireService`'s hired-status or already-linked check is broken.

`63` closes a seeded open clock day: anonymous 401, then 200 with status
`gesloten`, the stored clock-out and 8 worked hours (8.5 less a 30 minute break),
read back from the store, 409 on a second close and 404 once deleted. 7 requests,
13 assertions; red when the open-status check or the break deduction in
`AttendanceClockService::close()` is broken.

`64` runs an engagement survey: a survey without questions cannot open (409);
a non-admin cannot open one (403) and cannot answer before it opens (404, no
invitation); opening invites everyone with an account (the employee of this run
among them), a second open is refused (409); the employee's answer without the
required question is refused (400), anonymous is refused (401), the answer is
stored (201) and a second one refused (409); the results are HR-only (403) and
count one answer of the invited at the right rate while showing no scores for a
group below the minimum size. Cleanup deletes the survey's invitations, held and
stored responses (by `surveyId`) and both surveys. 19 requests, 37 assertions;
red when `SurveyService`'s already-answered or draft-only check is broken.

`65` offboards a leaver without a Nextcloud account (permanent contract from
1 January 2024): the transition payment for a dismissal on 31 December 2025
counts two years of service under `nl-offboarding-transitievergoeding` and is
stored on the case; for a resignation none is due, with the reason, and nothing
is stored; access revocation records who revoked it and why ("No Nextcloud
account"); a non-admin gets 404 on both routes and the deleted case answers 404.
16 requests, 28 assertions; red when the store of the calculation or the
employer-initiated check is broken. Revocation of an employee with an account is
not run: it would disable the test user.

It found a bug, fixed with it: stopping a timer within the second it started
answered an HTML 500 (the hours hook refuses an end that is not after the
start); the stop now ends one second after the start.

## What is left

- Success paths for payroll runs, expenses and sick leave (needs an
  administration and jurisdiction pack seeded per run).
- `GET /service-worker.js` answers 404 for everyone on a clean instance
  (asserted as it behaves today): the route is declared but no file is served.

- `POST /api/attendance/{id}/close` by a user who may not write that clock day
  answers 502 with the engine's message ("Object ... not found") instead of a
  404: nothing changes, but the answer differs from a made-up id (404), so it
  tells the caller the id exists. Not asserted here, so the test does not pin it.

## Request budget

`tests/performance/budget.json` lists every request measured at or over 250 ms
on a clean NC34 + PG16 `php -S` stack (max of four runs). Most are made-up-id
lookups that resolve through OpenRegister before answering 404 (300-380 ms);
`/api/dossier/incomplete`, `/api/learning/people`, `/api/store/items`,
`/api/setup/status` and `/api/compliance/check` take 1.3-2 s and need a speed pass.
