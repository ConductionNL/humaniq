---
capability: asset-management
status: done
built_by: openspec/changes/archive/2026-07-13-asset-management-mvp
---

# asset-management Specification

**Status**: done
**Scope**: humaniq
**OpenSpec changes**:
- [asset-management-mvp](../../changes/archive/2026-07-13-asset-management-mvp/) _(archived 2026-07-13)_ — new `Asset` (category/serienummer/kenteken, declarative `beschikbaar`→`uitgegeven`→`ingenomen`→`beschikbaar`/`afgeschreven` custody lifecycle) and effective-dated `AssetAssignment` schemas in a new `hr-assets` fragment, `$ref`-driven related surfaces, 2 new machine-checkable asset-custody rules (framework `hr-assets-core`, defensive against the parallel offboarding-wizard-mvp), asset pages under the expenses group and seed data (kind: config)
- [hrmq-asset-fleet-merge](../../changes/hrmq-asset-fleet-merge/) — **Status**: in-progress — merges the retired `Vehicle`/`CarAssignment` schemas (fleet-bijtelling) into `Asset`/`AssetAssignment`, renames every Dutch field/enum on both schemas to English, guards the three vehicle-only fiscal fields with the audit-time corpus rule `nl-asset-voertuig-fiscale-velden-compleet` (a schema-level conditional-required cannot reach OpenRegister's validator, design.md D2), and retires the `Vehicles`/`CarAssignments` menu entries and pages

## Purpose

Give humaniq its first asset register: company property (laptops, phones,
vehicles, tools, access passes, clothing) as `Asset` records with a
declarative custody lifecycle, and effective-dated `AssetAssignment`
uitgiftes linking assets to employees — in a new `hr-assets` register
fragment, with `$ref`-driven related surfaces, two machine-checkable
custody-integrity rules in the labour corpus (open uitgifte ⇒ asset
`uitgegeven` with fail-closed reference resolution; open uitgiftes past an
employee's offboarding planned completion), asset pages under the expenses
menu group (the frozen ADR-001 menu 7 "Declaraties & assets" placement,
re-homed by `humaniq-ia-navigation-alignment`), and seeded examples including
one deliberate violation. Vehicles are Assets with a `kenteken`; fiscal
bijtelling is an explicit non-goal (engine-blocked per Spectr
`hrmq-canon-fleet-bijtelling` — follow-up spec `fleet-bijtelling`). The
round-0 draft's LeaseCarTaxRecord, AssetHistoryEntry, RabbitMQ payroll
coupling, barcode/CSV tooling and GDPR batches are out of scope (see the
proposal's Non-goals).

## Requirements

### Requirement: Asset custody lives on the register as declarative schemas with audit-time integrity rules (REQ-AST-000)

The app MUST model company assets and their uitgiftes as OpenRegister
objects (`Asset` with a declarative `x-openregister-lifecycle` custody state
machine; `AssetAssignment` as a plain effective-dated record with canonical
`$ref`s to Asset and Employee), surfaced through declarative manifest pages
— no bespoke PHP models, migrations, endpoints or Vue views — and MUST
enforce cross-record custody integrity as versioned, machine-checkable
corpus rules evaluated at audit time via the established
`RuleAuditService::buildRelatedContext()` mechanism, written defensively so
they pass vacuously while the parallel `offboarding-wizard-mvp` change's
Offboarding schema is absent.

#### Scenario: Capability surface is declarative

- GIVEN the humaniq codebase with this change applied
- WHEN the asset surface is inspected
- THEN the data model lives in `lib/Settings/register.d/hr-assets.json`, the UI in `src/manifest.json` page/menu/deepLink entries, and the only imperative code is the `NlAssetChecks` corpus predicates plus the `buildRelatedContext()` index pre-pass (the established ADR-031 exception)
- @e2e exclude structural code-layout assertion with no UI runtime surface; enforced by the change's quality-gate task (manifest check, PHPUnit, rules audit) and hydra gates

### Requirement: A new `hr-assets` fragment SHALL define the `Asset` schema with a declarative custody lifecycle (REQ-AST-001)

`lib/Settings/register.d/hr-assets.json` SHALL declare the `Asset` schema entirely in English field/enum names, including the three vehicle-only fiscal-facts fields absorbed from the retired `Vehicle` schema, required exactly when `category` is `vehicle`.

`lib/Settings/register.d/hr-assets.json` (`x-humaniq-fragment: hr-assets`, OpenAPI 3.0.0 `components.schemas` shape like `hr-org.json`) declares `Asset` (slug `Asset`, icon `PackageVariantClosed`, `x-schema-org: schema:IndividualProduct`) with properties: `name` (string), `category` (enum `laptop|phone|vehicle|tool|accessPass|clothing|other`), `serialNumber` (string, nullable), `licencePlate` (string, nullable — meaningful for category `vehicle`; carries no fiscal semantics), `purchaseDate` (string, format date, nullable), `purchaseValue` (number, nullable), `status` (enum `available|issued|checkedIn|writtenOff`), `active` (boolean, default `true`), `administrationId` (string, nullable). `required: [name, category, status]`. `status` carries an `x-openregister-lifecycle` (initial `available`, terminal `writtenOff`) with exactly four transitions: `issue` (`available`→`issued`), `checkIn` (`issued`→`checkedIn`), `release` (`checkedIn`→`available`), `writeOff` (`available`/`checkedIn`→`writtenOff`) — no guards.

`Asset` additionally gains three fiscal-facts properties absorbed from the retired `Vehicle` schema (see the modified `fleet-bijtelling` capability): `listPrice` (number, nullable), `fuelType` (enum `gasoline|diesel|hybrid|fullyElectric|hydrogen|other`, nullable), `companyCarTaxCategory` (enum `standard|evReducedCapped`, nullable). None of the three is in the schema's unconditional `required` array — they are meaningless for any `category` other than `vehicle`. Their completeness when `category === "vehicle"` SHALL be enforced by a machine-checkable corpus rule `nl-asset-voertuig-fiscale-velden-compleet` (predicate in `NlFleetChecks`), **not** by a schema-level conditional. A JSON Schema `allOf`/`if`/`then` block cannot work here: `Schema::getSchemaObject()` builds the object handed to the validator from `title`/`description`/`version`/`type`/`required`/`properties` only, so composition keywords never reach `opis/json-schema` however faithfully they are declared (measured — see design.md D2). Declaring one would be enforced nowhere while reading as a guarantee.

This is an **audit-time** guard, and deliberately weaker than what it replaces: before this change a `Vehicle` without a `cataloguswaarde` was rejected at write time by `Vehicle`'s own unconditional `required`. After the merge an incomplete vehicle `Asset` is writable, and is caught on the next `occ humaniq:rules:audit` instead. The consequence is bounded rather than silent — `PayrollRunService::bijtellingCentsFor()`'s existing `is_numeric` guard yields €0, a missing benefit rather than a wrong one — but the downgrade is real and is recorded as such.

#### Scenario: Schema validates a new asset in stock
@e2e exclude the rule is the declared schema, which OpenRegister validates on write; covered by tests/Unit/Settings/AssetDeclarationTest.php::testANewPhoneValidatesInStock (phpunit)

- GIVEN the imported hrmq register
- WHEN an object `{name: "Fairphone 5", category: "phone", status: "available"}` is created
- THEN creation succeeds with `active` defaulted to `true` and `serialNumber`/`licencePlate`/`purchaseDate`/`purchaseValue`/`listPrice`/`fuelType`/`companyCarTaxCategory` null

#### Scenario: Unknown category rejected
@e2e exclude the rule is the declared category enum, which OpenRegister validates on write; covered by tests/Unit/Settings/AssetDeclarationTest.php::testAnUnknownCategoryIsRefused (phpunit)

- WHEN an object is written with `category: "furniture"`
- THEN OpenRegister schema validation rejects it (enum mismatch)

#### Scenario: Lifecycle blocks writing off an issued asset

- GIVEN an Asset in status `issued`
- WHEN the `writeOff` transition is attempted
- THEN the lifecycle rejects it (`writeOff` is only reachable from `available` or `checkedIn`)

@e2e exclude The rule is the lifecycle the register declares, so what humaniq can pin is the declaration; OpenRegister enforces it. `AssetLifecycleDeclarationTest::testAnIssuedAssetCannotBeWrittenOff` and `AssetDeclarationTest::testAnIssuedAssetCannotBeWrittenOff` (phpunit) assert `writeOff` has no step from `issued`, runs from `available` and `checkedIn` to `writtenOff`, and that `issued` only leads to `checkIn`. Declaring `writeOff` from `issued` fails them.

#### Scenario: Returned asset can re-enter stock
@e2e exclude the rule is the lifecycle the register declares, which OpenRegister enforces; covered by tests/Unit/Settings/AssetDeclarationTest.php::testAReturnedAssetReEntersStock (phpunit)

- GIVEN an Asset in status `checkedIn`
- WHEN the `release` transition is applied
- THEN the asset's status becomes `available` and it is issuable again via `issue`

#### Scenario: A vehicle Asset without fiscal facts is reported by the rule audit

- WHEN an object `{name: "Tesla Model Y", category: "vehicle", status: "available"}` is created with no `listPrice`, `fuelType`, or `companyCarTaxCategory`
- THEN the object is **accepted** by OpenRegister schema validation — the schema layer cannot express a conditional-required (see design.md D2: `Schema::getSchemaObject()` emits no `allOf`/`if`/`then`, so the validator never sees one)
- AND `occ humaniq:rules:audit` reports a `nl-asset-voertuig-fiscale-velden-compleet` violation for that object
- AND `PayrollRunService::bijtellingCentsFor()` yields €0 for it rather than a wrong figure, so the incomplete record costs a missing benefit, never a miscalculated one
- @e2e exclude rule-engine predicate behaviour; covered by a PHPUnit fixture over `NlFleetChecks` in the `RuleAuditServiceTest` precedent, not a UI flow — app-level e2e suite does not exist yet (tracked by active change `humaniq-test-coverage-baseline`)

#### Scenario: The guard is weaker than the one it replaces, and the tasks say so

- GIVEN the pre-merge `Vehicle` schema made an incomplete vehicle **impossible to write** via its own unconditional `required` array
- WHEN the merged `Asset` relies on an audit-time corpus rule instead
- THEN the detection is after-the-fact, and the migration notes SHALL record that as a deliberate downgrade forced by the platform, not describe the two guards as equivalent
- @e2e exclude a documentation invariant, verified by reading tasks.md

#### Scenario: A non-vehicle Asset is unaffected by the conditional
@e2e exclude the rule is the schema's required list, which OpenRegister validates on write; covered by tests/Unit/Settings/AssetDeclarationTest.php::testANonVehicleAssetNeedsNoFiscalFacts (phpunit)

- WHEN an object `{name: "Werkschoenen", category: "clothing", status: "available"}` is created with no `listPrice`/`fuelType`/`companyCarTaxCategory`
- THEN creation succeeds — the conditional-required block does not fire for a non-`vehicle` category

### Requirement: The `hr-assets` fragment SHALL define the effective-dated `AssetAssignment` schema (REQ-AST-002)

`lib/Settings/register.d/hr-assets.json` SHALL declare the `AssetAssignment` schema entirely in English field names, including `employeeContribution` absorbed from the retired `CarAssignment` schema.

The same fragment declares `AssetAssignment` (slug `AssetAssignment`, icon `HandshakeOutline`, `x-schema-org: schema:OwnershipInfo`) with properties: `assetId` (string, format uuid, `$ref: Asset`), `employeeId` (string, format uuid, `$ref: Employee`), `issuedOn` (string, format date), `returnedOn` (string, format date, nullable — null while the asset is out), `issueReceiptSigned` (boolean, default `false`), `notes` (string, nullable), `administrationId` (string, nullable). `required: [assetId, employeeId, issuedOn]`. `AssetAssignment` does NOT carry an `x-openregister-lifecycle` (a plain effective-dated record, the OrgAssignment pattern).

`AssetAssignment` additionally gains `employeeContribution` (number, default `0`) absorbed from the retired `CarAssignment` schema (see the modified `fleet-bijtelling` capability) — the employee's own monthly contribution for private use of a company car. Unlike the three Asset-side fiscal fields, `employeeContribution` needs no conditional-required treatment: it already defaulted to `0` on `CarAssignment`, and `0` reads correctly as "no contribution" on any non-vehicle assignment (a laptop uitgifte has never had, and will never be asked for, an employee contribution).

#### Scenario: Open uitgifte is valid
@e2e exclude the rule is the declared schema and its defaults, which OpenRegister applies on write; covered by tests/Unit/Settings/AssetDeclarationTest.php::testAnOpenUitgifteIsValid (phpunit)

- WHEN an object `{assetId: <asset uuid>, employeeId: <employee uuid>, issuedOn: "2026-06-15"}` is created
- THEN creation succeeds with `returnedOn` null (an open, current uitgifte), `issueReceiptSigned` defaulted to `false`, and `employeeContribution` defaulted to `0`

#### Scenario: Missing asset reference rejected

- WHEN an object is written without `assetId`
- THEN OpenRegister schema validation rejects it (required property)

@e2e exclude The rule is the required `assetId` of the AssetAssignment schema, which OpenRegister validates on write; humaniq pins the declaration. `AssetDeclarationTest::testAnUitgifteWithoutAnAssetIsRefused` (phpunit) runs a schema validation of an assignment without `assetId` and expects errors. Dropping `assetId` from the required list fails it.

### Requirement: The relations SHALL be canonical `$ref`s that the renderer's related machinery resolves (REQ-AST-003)

Both reference fields (`AssetAssignment.assetId`→Asset, `AssetAssignment.employeeId`→Employee) are declared as `$ref` relations per ADR-062 rule 7 (both target schemas exist in this register set), stored as UUIDs. Outbound refs resolve in the `related` widget on `AssetAssignmentDetail` (the OrgAssignmentDetail behaviour); the inbound relation surfaces as an FK-scoped `object-list` of uitgiftes on `AssetDetail`.

#### Scenario: Assignment detail resolves both ends

- GIVEN a seeded AssetAssignment opened on `AssetAssignmentDetail`
- WHEN the page renders
- THEN the Related panel lists the referenced Asset and Employee by name, each linking to its detail page

### Requirement: The labour corpus SHALL gain two machine-checkable asset-custody rules (REQ-AST-004)

`lib/Standards/rules/labour.json` gains `nl-asset-assignment-consistency` (severity `mandatory`) and `nl-asset-inname-bij-offboarding` (severity `recommended` — a SHOULD-strength administration control), both `domain: labour`, `jurisdiction: NL`, `framework: hr-assets-core`, `machineCheckable: true`, control-style `source` per the design.md table (administration-integrity controls, the `hr-org-core` precedent, not statute transcriptions). `hr-assets-core` was added as a new framework slug to the examples list in `lib/Standards/rules/SCHEMA.md`. `RuleCatalogue::VERSION` was bumped from `2026-07.6` to `2026-07.7` per SCHEMA.md's "bump on any change" rule (the HEAD value was re-verified at apply time — the offboarding-wizard-mvp merge had already bumped `.5` → `.6`).

#### Scenario: Corpus stays loadable and versioned
@e2e exclude covered by tests/Unit/Standards/CorpusRulesEnforcedTest.php::testTheNamedRulesAreLoadedAndEnforced (asset-management row) (phpunit): the corpus loads with its version, and each rule this capability added is declared, machine-checkable and enforced by a registered check

- WHEN `occ humaniq:rules:audit` runs after the corpus edit
- THEN the RuleCatalogue loads without error and reports both new rules as enforced (each has a CheckProvider predicate)

### Requirement: `NlAssetChecks` SHALL enforce assignment consistency and offboarding asset return via the related-context (REQ-AST-005)

Both predicates SHALL read the renamed `issuedOn`/`returnedOn`/`issued` fields and values, and SHALL report the identical violation count on equivalent fixture data before and after the rename in this change.

`lib/Standards/Checks/NlAssetChecks.php` (implements `CheckProvider`) registers both predicates keyed on `AssetAssignment` (pure `fn(array $object, array $context): bool`), reading `context['related']['Asset']['byId']` (each entry `{id, status, active}`) and `context['related']['Offboarding']['plannedCompletionByEmployeeId']`, both built by `RuleAuditService::buildRelatedContext()`'s single pre-pass. Predicates:

1. **`nl-asset-assignment-consistency`** — violates when `returnedOn` is present and earlier than `issuedOn`, or when the assignment is open (no `returnedOn`) and `assetId` does not resolve in the Asset index, or resolves to an asset whose `status` is not `issued`, or `employeeId` does not resolve in the existing Employee index (fail-closed on dangling references).
2. **`nl-asset-inname-bij-offboarding`** — violates when the assignment is open and its `employeeId` resolves in the Offboarding index to a planned-completion date strictly before the audit run date. The predicate passes vacuously when the Offboarding index is empty or the employee has no entry.

#### Scenario: Incoherent dates flagged
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlAssetChecksTest.php (testIncoherentDatesViolate) (phpunit)

- GIVEN an AssetAssignment with `issuedOn: 2026-06-01` and `returnedOn: 2026-05-01`
- WHEN `occ humaniq:rules:audit` runs
- THEN a `nl-asset-assignment-consistency` violation is reported for that assignment

#### Scenario: Open uitgifte on an in-stock asset flagged
@e2e exclude covered by tests/Unit/Service/RuleAuditServiceTest.php::testSeededAssetDataFlagsExactlyOneAssignmentConsistencyViolation and tests/Unit/Standards/Checks/NlAssetChecksTest.php::testOpenAssignmentOnBeschikbaarAssetViolates (phpunit): asserted from the declaration or the service, no browser needed

- GIVEN the seed assignment `assetassignment-jansen-telefoon` (open, referencing the `available` telefoon)
- WHEN the audit runs
- THEN a `nl-asset-assignment-consistency` violation is reported for it

#### Scenario: Closed uitgifte on a non-issued asset passes
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlAssetChecksTest.php (testClosedAssignmentOnNonIssuedAssetIsSatisfied) (phpunit)

- GIVEN an AssetAssignment with coherent dates and a `returnedOn` in the past, referencing an Asset in status `available`
- WHEN the audit runs
- THEN no `nl-asset-assignment-consistency` violation is reported for it (historical uitgiftes may reference re-stocked or written-off assets)

#### Scenario: Dangling asset reference fails closed

@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlAssetChecksTest.php (testDanglingAssetReferenceFailsClosed) (phpunit)

- GIVEN an open AssetAssignment whose `assetId` does not resolve in the Asset index
- WHEN the audit runs
- THEN a `nl-asset-assignment-consistency` violation is reported

#### Scenario: Open uitgifte past offboarding completion flagged
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlAssetChecksTest.php (testOpenAssignmentPastOverdueOffboardingCompletionViolates) (phpunit)

- GIVEN an open AssetAssignment for an employee whose Offboarding index entry has a planned-completion date before the audit date
- WHEN the audit runs
- THEN a `nl-asset-inname-bij-offboarding` violation is reported

#### Scenario: Rule passes vacuously without Offboarding objects
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Standards/Checks/NlAssetChecksTest.php (testOpenAssignmentPassesVacuouslyWithoutOffboardingObjects) (phpunit)

- GIVEN a register in which no Offboarding schema or objects exist
- WHEN the audit runs
- THEN no `nl-asset-inname-bij-offboarding` violation is reported for any assignment

#### Scenario: The renamed fields produce the identical violation count as before the merge

- GIVEN the seeded fixture data (three Assets, two AssetAssignments, one deliberately open uitgifte on an `available` asset) both immediately before this change (Dutch field names) and immediately after (English field names)
- WHEN `occ humaniq:rules:audit` runs against each
- THEN both runs report exactly one `nl-asset-assignment-consistency` violation and zero `nl-asset-inname-bij-offboarding` violations — the rename changes no arithmetic or resolution logic, only field names, so the before/after counts MUST be asserted equal, not merely "the tests pass" (the silent-empty failure mode named in the wave-1 brief: a check reading a field that moved does not throw, it silently stops matching)
- @e2e exclude before/after count parity is a PHPUnit/CLI assertion (`RuleAuditServiceTest`), not a UI flow

Pinned by `tests/Unit/Standards/Checks/NlAssetChecksTest.php` (both predicates, including fail-closed empty-context behaviour and every vacuous-pass path) and `tests/Unit/Service/RuleAuditServiceTest.php` (the `buildRelatedContext()` Asset + Offboarding indexes exercised end-to-end through `RuleAuditService::audit()`).

### Requirement: New asset pages SHALL surface the register under the existing expenses menu group (REQ-AST-006)

`src/manifest.json` SHALL retire the `Vehicles`/`CarAssignments` menu entries, pages, and `deepLinks` entries, SHALL redirect their former URL patterns to the merged Asset/AssetAssignment detail routes, and SHALL hide the three vehicle-only fiscal fields on non-`vehicle` Asset detail pages.

`src/manifest.json` carries (a) an `Assets` index page (route `/assets`, register `hrmq`, schema `Asset`) with columns `name`, `category`, `status`, `serialNumber`, filters `category`/`status`, default sort `name` ascending; (b) an `AssetDetail` detail page (route `/assets/:id`) with a `data` widget (`content.include`: `name`/`category`/`serialNumber`/`licencePlate`/`purchaseDate`/`purchaseValue`/`status`/`active`/`listPrice`/`fuelType`/`companyCarTaxCategory`, `content.hideEmpty: true` — the documented `CnObjectDataWidget` "discriminated supertype" mechanism, so a non-`vehicle` Asset's detail page does not render three permanently-empty fiscal fields as em dashes), `lifecycleActions` exposing exactly the four fragment transitions (`issue`/`checkIn`/`release`/`writeOff`), a `related` widget, an FK-scoped `object-list` "Uitgiftes" (`AssetAssignment`, `filter: { assetId: "@objectId" }`, sort `issuedOn` descending, rowRoute `AssetAssignmentDetail`), an `integration: files` widget for signed uitgiftebonnen and an audit-history sidebar tab; (c) an `AssetAssignments` index page (route `/asset-assignments`) with columns `assetId`, `employeeId`, `issuedOn`, `returnedOn`, `issueReceiptSigned`, sort `issuedOn` descending; (d) an `AssetAssignmentDetail` detail page (route `/asset-assignments/:id`) with a `data` widget (excluding `assetId`/`employeeId`; including `employeeContribution`), a `related` widget and an audit-history sidebar tab, and no lifecycleActions; (e) menu children `Assets` and `AssetAssignments` under the existing `ExpensesGroup`, unchanged in position by this change; (f) `deepLinks` entries for `Asset` (`/apps/humaniq/assets/{uuid}`) and `AssetAssignment` (`/apps/humaniq/asset-assignments/{uuid}`), unchanged. The manifest validates (`npm run check:manifest`).

The `ExpensesGroup` menu's `Vehicles`/`CarAssignments` children, the `Vehicles`/`VehicleDetail`/`CarAssignments`/`CarAssignmentDetail` pages, and the `Vehicle`/`CarAssignment` `deepLinks` entries are removed (their schemas no longer exist — see the modified `fleet-bijtelling` capability). Their two former URL patterns become vue-router redirects to the merged Asset/AssetAssignment detail routes (`/vehicles/:id` → `/assets/:id`, `/car-assignments/:id` → `/asset-assignments/:id`), so a stale bookmark or external link resolves instead of 404ing.

#### Scenario: Manifest stays valid
@e2e exclude Validated by `npm run check:manifest` in CI (ci.yml frontend-checks), a Node validator, not a browser journey

- WHEN `npm run check:manifest` runs
- THEN it exits 0

#### Scenario: Asset detail shows lifecycle actions and uitgifte history

- GIVEN the seeded `asset-bus-transit` opened on `AssetDetail`
- WHEN the page renders
- THEN the data card shows the licence plate, the lifecycle actions offer only the transitions valid from the current status, and the Uitgiftes list shows the closed visser assignment linking to its detail page

#### Scenario: A non-vehicle asset's detail page hides the fiscal fields

- GIVEN the seeded `asset-laptop-latitude` (category `laptop`) opened on `AssetDetail`
- WHEN the page renders
- THEN the data card does not render `listPrice`/`fuelType`/`companyCarTaxCategory` as empty fields (hideEmpty)

#### Scenario: A stale Vehicle URL redirects instead of 404ing

- GIVEN a browser navigates to `/apps/humaniq/vehicles/<any-uuid>`
- WHEN vue-router resolves the route
- THEN it redirects to `/apps/humaniq/assets/<the-same-uuid>` rather than rendering the catch-all "no match" route

### Requirement: Seed data SHALL provide three assets and two uitgiftes with one deliberate inconsistency (REQ-AST-007)

`lib/Settings/register.d/hr-seed.json` SHALL carry the same three Asset and two AssetAssignment seeds under the renamed English field names, with the vehicle seed additionally populating the three fiscal fields the REQ-AST-001 conditional now requires.

`lib/Settings/register.d/hr-seed.json` carries three Asset seeds — `asset-laptop-latitude` (category `laptop`, `serialNumber` placeholder, status `issued`), `asset-telefoon-fairphone` (category `phone`, status `available`), `asset-bus-transit` (category `vehicle`, `licencePlate` placeholder `V-000-XX`, status `issued`, plus `listPrice`/`fuelType`/`companyCarTaxCategory` populated — required now that `category: vehicle` triggers the conditional-required block) — and two AssetAssignment seeds referencing by slug against the slugged Employee seeds `employee-jansen` and `employee-visser`: `assetassignment-visser-bus` (closed: `issuedOn` `2025-01-06`, `returnedOn` `2025-12-19`, `issueReceiptSigned` `true` — consistent) and `assetassignment-jansen-telefoon` (open: `issuedOn` `2026-06-15`, `returnedOn` null, `issueReceiptSigned` `false`) whose referenced telefoon is `available` — deliberately inconsistent so `nl-asset-assignment-consistency` fires exactly once on seed data. No `Vehicle`/`CarAssignment` seeds exist to remove (the retired schemas were never seeded). All identifiers are unchanged from before this rename.

#### Scenario: Idempotent seed

- WHEN the register Repair import (and `occ humaniq:rules:seed-testdata`) runs twice
- THEN the three assets and two assignments exist exactly once

@e2e exclude covered by tests/Unit/Settings/SeedIdempotencyTest.php::testTheAssetsAndAssignmentsAreSeededOnce and tests/Unit/Settings/SeedIdempotencyTest.php::testNoSlugIsSeededTwiceForOneSchema (phpunit): each seed is found again by schema and slug, so a second import updates instead of creating

#### Scenario: Exactly one seeded asset violation
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/RuleAuditServiceTest.php (testSeededAssetDataFlagsExactlyOneAssignmentConsistencyViolation, testSeededOffboardingJansenLastWorkingDayInTheFutureDoesNotFlagTheOpenTelefoonUitgifte) (phpunit)

- GIVEN the seeded data
- WHEN the audit runs
- THEN exactly one `nl-asset-assignment-consistency` violation (the open jansen-telefoon uitgifte) and zero `nl-asset-inname-bij-offboarding` violations are reported, and no pre-existing check regresses

Pinned by `RuleAuditServiceTest::testSeededAssetDataFlagsExactlyOneAssignmentConsistencyViolation` and `::testSeededOffboardingJansenLastWorkingDayInTheFutureDoesNotFlagTheOpenTelefoonUitgifte`, updated to the renamed field/enum names.

### Requirement: Pre-existing `Asset`/`AssetAssignment` objects SHALL be rewritten from the old Dutch dialect to the renamed one (REQ-AST-008)

Every pre-existing `Asset` and `AssetAssignment` object SHALL be rewritten from the old Dutch dialect to the renamed one, and the rewrite MUST NOT delete any object.

The rename in REQ-AST-001/REQ-AST-002 changed schema field names and enum values but, because OpenRegister's register-config seed import is create-only, never patches an object that already exists. Objects created before this change carry the old Dutch field names/enum values indefinitely unless something rewrites them. `AssetDialectMigrationService::migrate()` performs that rewrite for every existing `Asset`/`AssetAssignment` object, invoked by both the `MigrateAssetDialect` repair step (unconditional on upgrade, and on `occ maintenance:repair`) and the `occ humaniq:assets:migrate-dialect` command (on-demand re-run). It never deletes an object, and reports counts per schema: rows inspected, rewritten, already-current, and skipped-with-reason.

#### Scenario: An old-dialect Asset is rewritten
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/AssetDialectMigrationServiceTest.php (testOldDialectAssetIsRewrittenIncludingStatus) (phpunit)

- GIVEN an `Asset` object with `category: voertuig`, `status: uitgegeven`, and a `kenteken` field
- WHEN the migration runs
- THEN `category` becomes `vehicle`, `kenteken` is renamed to `licencePlate`, and the row is counted as rewritten

#### Scenario: Re-running is a no-op
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/AssetDialectMigrationServiceTest.php (testSecondRunIsIdempotent) (phpunit)

- GIVEN a run of the migration has already rewritten every reachable field on an object
- WHEN the migration runs again
- THEN no further write happens for that object and it is counted as already-current (or, for a field the migration cannot reach — Scenario below — the same skip recurs identically rather than escalating)

#### Scenario: An unrecognised enum value is skipped, not guessed
@e2e exclude covered by tests/Unit/Service/AssetDialectMigrationServiceTest.php::testUnrecognisedCategoryIsSkippedNotWritten (phpunit): asserted from the declaration or the service, no browser needed

- GIVEN an `Asset.category` or `Asset.status` value that matches neither the old-dialect map nor the current schema enum
- WHEN the migration runs
- THEN that object is left untouched and counted as skipped, with the unrecognised value recorded as the reason

#### Scenario: A conflicting renamed-field pair is skipped, not guessed
@e2e exclude server-side rule or computation with no screen of its own; proven by tests/Unit/Service/AssetDialectMigrationServiceTest.php (testConflictingRenamedFieldValuesAreSkippedNotGuessed) (phpunit)

- GIVEN an `AssetAssignment` object carrying both a retired field (e.g. `uitgifteBonSigned`) and its renamed replacement (`issueReceiptSigned`) with two DIFFERENT values
- WHEN the migration runs
- THEN neither value is chosen; the object is left untouched and counted as skipped, with both values recorded in the reason

#### Scenario: `Asset.status` cannot be rewritten through the guarded save path

- GIVEN an `Asset` object whose stored `status` is an old-dialect value (e.g. `uitgegeven`)
- WHEN the migration attempts to rewrite `status` to its renamed value (`issued`)
- THEN OpenRegister's `LifecycleValidationListener` rejects the write — the schema's `x-openregister-lifecycle` transitions only declare `from` states in the new dialect, so no declared transition matches the old value regardless of write order or count — and the migration records this as skipped-with-reason using the rejection's own message, while still rewriting every other field on the same object

#### Scenario: A retired field name is never cleared, and re-running does not keep retrying it
@e2e exclude covered by tests/Unit/Service/AssetDialectMigrationServiceTest.php::testOldDialectAssetIsRewrittenIncludingStatus (retired key kept as read) and tests/Unit/Service/AssetDialectMigrationServiceTest.php::testSecondRunIsIdempotent (second run already-current, no write) (phpunit): asserted from the declaration or the service, no browser needed

- GIVEN an `Asset`/`AssetAssignment` object whose renamed field is now populated (the previous scenario) while its retired field name still holds the old value
- WHEN the migration runs again
- THEN the row is counted as already-current, not rewritten, and not skipped — OpenRegister's magic-table UPDATE generates a SET clause only for properties the CURRENT schema still declares, so a retired field name can never actually be cleared through `saveObject()` once the schema stops declaring it (measured: true whether the retired key is omitted from the payload or sent as an explicit null); its stale value is permanent, harmless debris, and treating its mere presence as unfinished work would retry a write that can never converge

#### Scenario: The fiscal-fields rule audit reaches migrated data
@e2e exclude covered by tests/Unit/Service/AssetDialectMigrationServiceTest.php::testTheFiscalFieldsRuleReachesMigratedVehicles (phpunit): the migration plus the rule predicate the audit runs, both vehicles flagged, no browser needed

- GIVEN a pre-existing `Asset` with `category: voertuig` and no `listPrice`/`fuelType`/`companyCarTaxCategory`, alongside a newly-seeded `Asset` with `category: vehicle` and the same gap
- WHEN the migration runs and `occ humaniq:rules:audit` runs afterward
- THEN `nl-asset-voertuig-fiscale-velden-compleet` flags BOTH vehicles (`Asset ... withViolations=2`), not just the one that was already in the new dialect
