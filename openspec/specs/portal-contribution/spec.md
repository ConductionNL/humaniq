---
capability: portal-contribution
status: in-progress
built_by: openspec/changes/portal-contribution
---

# portal-contribution Specification

**Status**: in-progress
**Scope**: humaniq
**OpenSpec changes**:
- [portal-contribution](../../changes/portal-contribution/) _(active)_ — ADR-046 provider class (external-employee + client audiences) + unit tests + standalone PHPUnit wiring (kind: code; depends on `portal-schemas`)

## Purpose

humaniq contributes to portaliq, the shared external portal for people without
Nextcloud accounts (hydra ADR-046 + 2026-07-06 amendment, contribution
contract v2): external employees get UUID-scoped self-service over their own
employee record, payslips, employment contracts, timesheets, expenses and
leave requests (with strict create whitelists for timesheet/expense/leave),
and clients get a read-only view over the timesheets whose billable hours
they review. The contribution is one plain, dependency-free provider class
(`OCA\Humaniq\Portal\PortalContributionProvider`, duck-typed by FQCN — inert
without portaliq) over the register surface shipped by the `portal-schemas`
capability.

## Requirements

Detailed requirements (REQ-PORT-001 … REQ-PORT-005) are defined in the
active change's delta spec —
[`openspec/changes/portal-contribution/specs/portal-contribution/spec.md`](../../changes/portal-contribution/specs/portal-contribution/spec.md)
— and are merged here when the change is archived. The umbrella requirement
below anchors the capability until then.

### Requirement: humaniq ships its portal contribution as one plain duck-typed provider (REQ-PORT-000)

The app MUST serve its entire portal contribution through the single plain,
dependency-free `OCA\Humaniq\Portal\PortalContributionProvider` class
(convention FQCN, duck-typed, inert without portaliq), whose manifests scope
every collection by a UUID domain-object reference resolved from the
server-managed claim map (`claims.humaniq.employeeId` / `claims.humaniq.clientId`)
— never a Nextcloud user id. No other portal logic, UI, endpoint or
dependency may exist in humaniq.

#### Scenario: Contribution surface is the single provider class

- GIVEN the humaniq codebase at HEAD
- WHEN the portal surface is inspected
- THEN `lib/Portal/PortalContributionProvider.php` is the only portal artefact, with no portaliq import, no info.xml dependency and no DI registration
- @e2e exclude backend-only contract class with no humaniq UI surface; the portal renders inside portaliq — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Provider is a plain, dependency-free class (REQ-PORT-001)

The app MUST ship `OCA\Humaniq\Portal\PortalContributionProvider` as a plain
PHP class at `lib/Portal/PortalContributionProvider.php` (matching the
repo's PSR-4 mapping `OCA\Humaniq\ → lib/`): no imports from portaliq, no
`implements` clause, no `info.xml` dependency on portaliq, no constructor
dependencies, and no DI registration in `Application.php`. Portaliq
discovers it by convention FQCN and duck-types it via `method_exists`
(never `instanceof`), so without portaliq installed the class MUST be inert
and MUST NOT change any app behaviour (ADR-046 amendment A1).

#### Scenario: Provider constructs standalone

- GIVEN a PHP runtime where portaliq is not installed and no portaliq class is autoloadable
- WHEN `new PortalContributionProvider()` is called
- THEN the class instantiates without error
- AND it declares no interfaces, no parent class and no constructor
- @e2e exclude backend-only contract class with no humaniq UI surface; the portal renders inside portaliq — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Provider declares both v2 and v1 audience methods (REQ-PORT-002)

The provider MUST implement `getAudiences(): array` returning exactly
`['external-employee', 'client']` (contract v2, preferred by the registry)
AND `getAudience(): string` returning `'external-employee'` (v1 fallback —
the primary audience; a v1 registry sees only the external-employee
contribution), so it works against both registry generations (amendment
A2).

#### Scenario: Audience methods agree

- GIVEN a constructed provider
- WHEN `getAudiences()` and `getAudience()` are called
- THEN `getAudiences()` returns exactly `['external-employee', 'client']`
- AND `getAudience()` returns `'external-employee'`, which is contained in `getAudiences()`
- @e2e exclude backend-only contract methods with no humaniq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: External-employee manifest is UUID-scoped self-service (REQ-PORT-003)

`getContribution(array $subject)` MUST return, for a subject whose
`audience` is `'external-employee'`, a declarative manifest labelled
`'Humaniq'` whose collections are all scoped via `scopeClaim: 'employeeId'`
(resolving to `claims.humaniq.employeeId` — the UUID of the subject's Employee
domain object, never a Nextcloud user id, amendment A4) with `minTrust:
'low'`: `myEmployeeRecord` (schema `Employee`, `scopeField: 'id'`, not
listable), `payslips` (`Payslip`), `employmentContracts`
(`EmploymentContract`), `timesheets` (`Timesheet`), `expenses` (`Expense`)
and `leaveRequests` (`LeaveRequest`) — the latter five with `scopeField:
'employeeId'`, listable. The manifest MUST be pure data — no callbacks, no
service calls; all subject identity is server-derived by portaliq and MUST
NOT be echoed back or trusted from the client.

#### Scenario: External-employee subject receives the six scoped collections

- GIVEN a subject with `audience` `'external-employee'`, a `subjectRef`, an organisation, trust `'low'` and a server-managed claim map
- WHEN `getContribution($subject)` is called
- THEN the manifest contains exactly the six collections above, each with register `hrmq`, the contracted schema/scopeField pair, `scopeClaim` `'employeeId'` and `minTrust` `'low'`
- AND `myEmployeeRecord` is the only non-listable collection
- @e2e exclude manifest is consumed and rendered by portaliq, not by any humaniq UI — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Create actions carry conservative field whitelists (REQ-PORT-004)

The external-employee manifest MUST expose exactly three `create` actions —
`createTimesheet` (fields exactly `period`, `hours`, `description`,
`projectId`, `costCenter`, `billable`, `clientRef`), `createExpense`
(fields exactly `title`, `description`, `amount`, `currency`, `category`,
`expenseDate`) and `createLeaveRequest` (fields exactly `leaveType`,
`startDate`, `endDate`, `hours`, `reason`) — and no whitelist may contain
the scoping property `employeeId` (portaliq stamps it server-side) nor any
status/approval field (`status`, `submittedAt`, `approvedBy`, `approvedAt`,
`rejectionReason`, `reimbursedAt`): the declarative x-openregister-lifecycle
owns every transition (ADR-031) and an external must never self-approve.

#### Scenario: Whitelists exclude scoping and approval fields

- GIVEN the external-employee manifest
- WHEN its actions are inspected
- THEN exactly `createTimesheet`, `createExpense` and `createLeaveRequest` exist, each `type: 'create'` on register `hrmq` with the exact contracted field list
- AND no field list contains `employeeId`, `status`, `submittedAt`, `approvedBy`, `approvedAt`, `rejectionReason` or `reimbursedAt`
- @e2e exclude backend-only declarative whitelist enforced server-side by portaliq's writer — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Client manifest is read-only clientRef-scoped timesheets (REQ-PORT-005)

For a subject whose `audience` is `'client'`, `getContribution()` MUST
return a manifest labelled `'Humaniq'` with exactly one collection —
`clientTimesheets`: register `hrmq`, schema `Timesheet`, `scopeField:
'clientRef'`, `scopeClaim: 'clientId'` (resolving to
`claims.humaniq.clientId`), `minTrust: 'low'`, listable — and empty `actions`
and `notifications`. The approve/reject of billable hours MUST NOT be
declared this wave: it requires the bearer-forwarded endpoint action type
(amendment A6) whose receiver-side verification humaniq does not implement
yet. For any other or missing audience `getContribution()` MUST return
`null` (fail-closed).

#### Scenario: Client subject receives the read-only view

- GIVEN a subject with `audience` `'client'` and a claim map carrying `clientId`
- WHEN `getContribution($subject)` is called
- THEN the manifest contains only the `clientTimesheets` collection scoped by `clientRef` via the `clientId` claim
- AND `actions` and `notifications` are empty
- @e2e exclude manifest is consumed and rendered by portaliq, not by any humaniq UI — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

#### Scenario: Unknown audience receives null

- GIVEN a subject whose `audience` is `'supplier'`, empty, or absent
- WHEN `getContribution($subject)` is called
- THEN it returns `null`
- @e2e exclude backend-only fail-closed filter logic with no humaniq UI surface — covered by PHPUnit (tests/Unit/Portal/PortalContributionProviderTest.php)

### Requirement: Every portal page names its menu group in Dutch
Every page humaniq contributes MUST carry a `group`: "Werk en uren" (external employee, client, manager),
"Vacatures" (candidate), "Uw nieuwe baan" (new hire), "Uw vroegere baan" (former employee). The contribution label
MUST be that group, not the app name. Every collection and action label MUST be Dutch. A collection shown on a page
MUST carry the page's name and the intro text MUST NOT repeat it as a heading.

#### Scenario: A client reviews hours
- **GIVEN** a client contact signed in on the site
- **WHEN** the site builds the menu
- **THEN** "Te beoordelen urenstaten" MUST sit under "Werk en uren"
- @e2e exclude the menu is built and rendered by portaliq, not by any humaniq UI; covered by tests/Unit/Portal/PortalContributionProviderTest.php::testEveryPageHasAGroupAndEveryLabelIsDutch (phpunit: the client page is "Te beoordelen urenstaten" and every page's group is the contribution label "Werk en uren"; fails when the client manifest names another group)

#### Scenario: A manager's team hours
- **GIVEN** a manager signed in on the site
- **WHEN** they open "Urenstaten van uw team"
- **THEN** the page MUST show that name once
- @e2e exclude the page is rendered by portaliq, not by any humaniq UI; covered by tests/Unit/Portal/PortalContributionProviderTest.php::testEveryPageHasAGroupAndEveryLabelIsDutch (phpunit: each page's collection carries the page's own name and no intro text repeats it as a heading)
