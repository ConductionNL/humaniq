---
capability: leave-accrual-job
status: done
built_by: openspec/changes/archive/2026-07-14-leave-accrual-job
---

# leave-accrual-job Specification

**Status**: done
**Scope**: humaniq
**OpenSpec changes**:
- [leave-accrual-job](../../changes/archive/2026-07-14-leave-accrual-job/) _(archived 2026-07-14)_ — `LeaveAccrualJob`, a monthly `OCP\BackgroundJob\TimedJob` that provisions each active employee's current-year holiday `LeaveBalance` with the full statutory (BW 7:634) entitlement and accrues the bovenwettelijk opbouw slice, idempotently per `(employee, year, month)` via the new additive nullable `lastAccruedPeriod` marker, gated by a `leave_accrual_enabled` toggle, written through OpenRegister's ObjectService (kind: code)
- [hrmq-personal-dashboard](../../changes/archive/2026-08-22-hrmq-personal-dashboard/) _(archived 2026-08-22, merged as humaniq#133, follow-up humaniq#137)_ — adds REQ-ACCR-006: the job stamps the denormalized `userId` on both the create and the monthly update path, so pre-existing `LeaveBalance` rows self-heal on the next accrual run rather than needing a repair step; accrual math, idempotency and the operator toggle are unchanged (kind: code)

## Purpose

The leave-verzuim MVP shipped the `LeaveBalance` ledger — per-employee,
per-year, per-leave-type entitlement/usage with a declarative
`remainingHours` calculation and three machine-checkable rules
(`nl-verlof-wettelijk-minimum`, `nl-verlof-saldo-niet-negatief`,
`nl-verlof-vervaltermijn`) — but nothing produced those balances: every
balance was hand-typed test data. This capability delivers the automatic
build-up (opbouw) of the entitlement itself: statutory holiday leave
(`4 × contractual weekly working time` per BW art. 7:634) granted in full up
front so the mandatory minimum never regresses mid-year, and bovenwettelijk
(above-statutory) hours accrued 1/12 per month worked — a small, focused
background job that keeps every existing mandatory leave rule green.

## Requirements

### Requirement: A monthly TimedJob SHALL accrue holiday leave onto every active employee's LeaveBalance (REQ-ACCR-001)

`lib/BackgroundJob/LeaveAccrualJob.php` SHALL be an `OCP\BackgroundJob\TimedJob` registered via a
background-jobs block in `appinfo/info.xml`. Each run SHALL enumerate
active employees — `loadAll('Employee')` filtered by `coversPeriod(startDate, endDate,
currentPeriod)` (the `PayrollRunService` idiom) — resolve each one's covering `EmploymentContract`
and read its `hoursPerWeek`, and write the current-year `holiday` `LeaveBalance` through
OpenRegister's ObjectService (container-resolved `OCA\OpenRegister\Service\ObjectService`, register
`humaniq`, `saveObject`), degrading soft with a logged warning rather than throwing. Correctness SHALL
NOT depend on the job's fire interval — the per-balance period guard (REQ-ACCR-004) defines the
"once a month" semantics.

#### Scenario: The registered job accrues each active employee once when it runs
@e2e exclude covered by tests/Unit/BackgroundJob/LeaveAccrualJobTest.php::testFirstRunProvisionsStatutoryInFull (phpunit): one active 40-hour employee in 2026-07 gets one LeaveBalance written and the run summary counts exactly one provisioned, no skips; the job is enrolled through appinfo/info.xml <background-jobs>

- **GIVEN** the app is enabled (so `OCA\Humaniq\BackgroundJob\LeaveAccrualJob` is enrolled in the job
  list) and one active employee with a covering contract of 40 hours/week
- **WHEN** the TimedJob's `run()` executes for period 2026-07
- **THEN** the employee's `(2026, holiday)` `LeaveBalance` is written through ObjectService and the
  run's log summary counts exactly one processed employee

#### Scenario: An employee inactive in the period is not accrued

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/BackgroundJob/LeaveAccrualJobTest.php (testEmployeeInactiveInPeriodIsNotAccrued) (phpunit)

- **GIVEN** an employee whose `endDate` is before the current period's first day
- **WHEN** the job runs
- **THEN** no `LeaveBalance` is created or changed for that employee

### Requirement: Statutory entitlement SHALL be provisioned in full so the mandatory minimum stays green (REQ-ACCR-002)

On the first accrual of a calendar year for an employee the job SHALL provision
`entitledHours = 4 × hoursPerWeek` (the full BW art. 7:634 annual statutory figure — the increment
computed from contractual hours), snapshot `contractHoursPerWeek = hoursPerWeek`, and set
`expiryDate` to 1 July of the following year (2027-07-01 for year 2026), so that `nl-verlof-wettelijk-minimum`
(`entitledHours >= 4 × contractHoursPerWeek`) and `nl-verlof-vervaltermijn` both hold from the
first write. The job MUST NOT build `entitledHours` up in monthly slices (which would violate the
mandatory minimum from January through November), and MUST NOT lower an already-granted year's
`entitledHours`.

#### Scenario: A 40-hour employee is provisioned at the statutory minimum
@e2e exclude covered by LeaveAccrualJobTest::testFirstRunProvisionsStatutoryInFull (160, 40, expiryDate 2027-07-01) (phpunit)

- **GIVEN** an active employee with a covering contract of 40 hours/week and no existing 2026
  holiday balance
- **WHEN** the job runs for period 2026-07
- **THEN** the created `LeaveBalance` carries `entitledHours` 160, `contractHoursPerWeek` 40 and
  `expiryDate` 2027-07-01

#### Scenario: A job-provisioned balance passes the mandatory verlof rules

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/BackgroundJob/LeaveAccrualJobTest.php (testProvisionedBalancePassesMandatoryVerlofRules) (phpunit)

- **GIVEN** the balance provisioned in the previous scenario
- **WHEN** `occ humaniq:rules:audit` runs the `labour.json` corpus over it
- **THEN** `nl-verlof-wettelijk-minimum` and `nl-verlof-vervaltermijn` report zero violations for it

### Requirement: Bovenwettelijk hours SHALL accrue as a monthly opbouw slice (REQ-ACCR-003)

Each accrued month the job SHALL add `round1(annualBovenwettelijk / 12)` to `bovenwettelijkHours`,
where `annualBovenwettelijk` is `SettingsService::getLeaveBovenwettelijkAnnualHours()` (config
`leave_bovenwettelijk_annual_hours`, default `0` — statutory-only until an employer configures it).
Because accrual only ever grows `entitledHours + bovenwettelijkHours` and never touches `usedHours`,
`nl-verlof-saldo-niet-negatief` (`usedHours <= entitledHours + bovenwettelijkHours`) SHALL never be
pushed negative by the job.

#### Scenario: A configured annual bovenwettelijk accrues one twelfth per month
@e2e exclude covered by LeaveAccrualJobTest::testNextMonthAccruesExactlyOneBovenwettelijkSlice (4 -> 8) (phpunit)

- **GIVEN** `leave_bovenwettelijk_annual_hours` is 48 and an employee whose 2026 holiday balance was
  provisioned in a prior month with `bovenwettelijkHours` 4
- **WHEN** the job accrues that balance for the next period
- **THEN** `bovenwettelijkHours` becomes 8 (one further `round1(48/12) = 4` slice)

#### Scenario: Default zero bovenwettelijk leaves the balance statutory-only
@e2e exclude covered by tests/Unit/BackgroundJob/LeaveAccrualJobTest.php::testDefaultZeroBovenwettelijkKeepsTheBalanceStatutoryOnly (phpunit): provision in July then accrue in August at the default 0, bovenwettelijkHours stays 0 and entitledHours is the statutory 160

- **GIVEN** `leave_bovenwettelijk_annual_hours` is at its default 0
- **WHEN** the job provisions and later accrues a balance
- **THEN** `bovenwettelijkHours` stays 0 and only the statutory `entitledHours` is granted

### Requirement: Accrual SHALL be idempotent, keyed by (employee, year, month) via lastAccruedPeriod (REQ-ACCR-004)

`LeaveBalance` SHALL gain one additive **nullable** `lastAccruedPeriod` (`YYYY-MM`) property (the
only schema change; the `remainingHours` calculation and all other fields are untouched, and every
pre-existing row keeps `lastAccruedPeriod` null). The job SHALL record the accrued month in
`lastAccruedPeriod`, and SHALL treat a balance whose `lastAccruedPeriod` already equals the current
period as a no-op — no write. A given `(employee, year, month)` therefore accrues at most once
regardless of how often the TimedJob fires.

#### Scenario: A second run in the same month writes nothing
@e2e exclude covered by tests/Unit/BackgroundJob/LeaveAccrualJobTest.php::testSecondRunInSameMonthIsANoOp (phpunit): the Then is decided server-side and the test asserts it on the service, guard or declaration result the page shows verbatim
@e2e exclude covered by LeaveAccrualJobTest::testSecondRunInSameMonthIsANoOp (no save, row unchanged) (phpunit)

- **GIVEN** a 2026 holiday balance already accrued for period 2026-07 (`lastAccruedPeriod` 2026-07)
- **WHEN** the job runs again in 2026-07
- **THEN** no ObjectService write occurs for that balance and every figure is unchanged

#### Scenario: The next month accrues exactly one slice

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/BackgroundJob/LeaveAccrualJobTest.php (testNextMonthAccruesExactlyOneBovenwettelijkSlice) (phpunit)

- **GIVEN** the balance from the previous scenario (`lastAccruedPeriod` 2026-07)
- **WHEN** the job runs for period 2026-08
- **THEN** one bovenwettelijk slice is added and `lastAccruedPeriod` becomes 2026-08

### Requirement: The job SHALL be operator-toggleable and SHALL skip employees it cannot resolve (REQ-ACCR-005)

`run()` SHALL read `SettingsService::isLeaveAccrualEnabled()` (config `leave_accrual_enabled`,
default `true`) first and return immediately with zero writes when disabled. Employees the job
cannot resolve honestly — no covering `EmploymentContract`, no `hoursPerWeek`, or no resolvable
employee identity — SHALL be skipped with a counted reason in the run's log summary, never computed
wrong and never silently dropped (the `PayrollRunService` skip-reporting precedent).

#### Scenario: Disabled config no-ops the whole run

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/BackgroundJob/LeaveAccrualJobTest.php (testDisabledConfigNoOpsTheWholeRun) (phpunit)

- **GIVEN** `leave_accrual_enabled` is false
- **WHEN** the TimedJob's `run()` executes
- **THEN** it returns without enumerating employees and no `LeaveBalance` is created or changed

#### Scenario: An employee without a covering contract is skipped with a reason

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/BackgroundJob/LeaveAccrualJobTest.php (testEmployeeWithoutCoveringContractIsSkippedWithReason) (phpunit)

- **GIVEN** an active employee with no `EmploymentContract` covering the current period
- **WHEN** the job runs
- **THEN** no `LeaveBalance` is written for that employee and the log summary counts one skip with a
  `no-covering-contract` reason

### Requirement: The job SHALL stamp the denormalized `userId` on every LeaveBalance it writes (REQ-ACCR-006)

`LeaveAccrualJob` — the `LeaveBalance` schema's sole systematic writer — SHALL set `userId`
from the resolved Employee's `nextcloudUserId` on **both** its balance-create path and its
monthly balance-update path, so a pre-existing balance (created before the property existed)
self-heals on the next accrual run without a dedicated repair step. An employee with no linked
account yields `userId: null` (fail-closed for `@me` surfaces; the row is skipped-from-display,
never mis-attributed), following the job's existing counted-not-per-row-logged skip
conventions. `userId` remains a pure denormalization of the employee link (mijn-hr-self-service
REQ-MHS-002); nothing else about accrual math, idempotency (REQ-ACCR-004), or the operator
toggle (REQ-ACCR-005) changes. The buy/sell settlement path mutates `bovenwettelijkHours` on existing
rows and never creates balances; it needs no stamping logic. It does not touch `usedHours`, which
belongs to the projection in `leave-approval-posts-to-the-balance`.

#### Scenario: A newly created balance carries the account link

@e2e exclude BackgroundJob write path with no UI surface; verified by the LeaveAccrualJob unit tests (tasks.md 2.3)
- **GIVEN** an active employee whose `nextcloudUserId` is "admin" and no balance for the
  current year
- **WHEN** the accrual job runs
- **THEN** the created LeaveBalance carries `userId: "admin"`

#### Scenario: A pre-existing null userId self-heals on the next accrual

@e2e exclude BackgroundJob write path with no UI surface; verified by the LeaveAccrualJob unit tests (tasks.md 2.3)
- **GIVEN** an existing current-year balance with `userId: null` whose employee's
  `nextcloudUserId` is "admin"
- **WHEN** the accrual job processes its next monthly slice for that balance
- **THEN** the updated balance carries `userId: "admin"`

#### Scenario: An unlinked employee's balance stays null

@e2e exclude BackgroundJob write path with no UI surface; verified by the LeaveAccrualJob unit tests (tasks.md 2.3)
- **GIVEN** an active employee with no `nextcloudUserId`
- **WHEN** the accrual job creates or updates that employee's balance
- **THEN** `userId` is `null` — never guessed, never another account

### Requirement: The yearly balance SHALL follow the leave days of the contract (REQ-ACCR-007)

The job SHALL read the leave days of the employee's covering contract through the employment terms
resolver: the contract's own override, else the collective agreement it names. One leave day is a
fifth of the contract's hours per week. The balance's statutory hours are the statutory days times
that figure, and the above-statutory hours grow each month by the difference of the rounded running
totals of the year's above-statutory hours, so the months add up to the year. A contract without
terms, or with terms the resolver refuses, keeps the statutory minimum of 4 times the hours per week
and the app setting `leave_bovenwettelijk_annual_hours`.

#### Scenario: Contract with its own leave days

@e2e exclude BackgroundJob write path with no UI surface; verified by LeaveAccrualContractTermsTest
- **GIVEN** an active employee whose covering contract has 40 hours a week and an override of 20
  statutory and 5 above-statutory days
- **WHEN** the leave accrual job runs for the first time in a year
- **THEN** the holiday balance has 160 entitled hours
- **AND** its above-statutory hours grow by one twelfth of 40 hours each month, reaching 40 in December

#### Scenario: Contract that follows the collective agreement

@e2e exclude BackgroundJob write path with no UI surface; verified by LeaveAccrualContractTermsTest
- **GIVEN** an active employee whose contract names a collective agreement with a leave entitlement
  and no override
- **WHEN** the job runs
- **THEN** the balance takes its statutory and above-statutory hours from that agreement, scaled to
  the contract hours

#### Scenario: No contract terms

@e2e exclude BackgroundJob write path with no UI surface; verified by LeaveAccrualContractTermsTest
- **GIVEN** an active employee whose contract has neither an override nor a collective agreement
- **WHEN** the job runs
- **THEN** the balance uses the statutory minimum and the app setting `leave_bovenwettelijk_annual_hours`

#### Scenario: Part-time

@e2e exclude BackgroundJob write path with no UI surface; verified by LeaveAccrualContractTermsTest
- **GIVEN** a contract of 32 hours a week with 5 above-statutory full-time days
- **WHEN** the job runs for a full year
- **THEN** the above-statutory hours total 32
