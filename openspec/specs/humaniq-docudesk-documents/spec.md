---
capability: humaniq-docudesk-documents
status: done
built_by: openspec/changes/archive/2026-07-13-hrmq-docudesk-documents
---

# humaniq-docudesk-documents Specification

**Status**: done
**Scope**: humaniq (cross-app leaf consuming docudesk's template/rendering engine via same-instance PHP services)
**OpenSpec changes**:
- [humaniq-docudesk-documents](../../changes/archive/2026-07-13-hrmq-docudesk-documents/) _(archived 2026-07-13)_ — `GeneratedDocument` record + `HrDocumentService` generating the standard HR documents (arbeidsovereenkomst, aanbiedingsbrief, werkgeversverklaring, getuigschrift) from docudesk-hosted `namespace: hrmq` templates via `DocumentService::generateDocument()` (duck-typed, same-instance, `skipped-no-docudesk` degradation), PDF stored on the object via OpenRegister FileService, occ trigger `humaniq:documents:generate` + one guarded api-call endpoint, evidence rule `nl-contract-schriftelijk`, document pages (kind: code)
- [payslip-pdf-docudesk](../../changes/archive/2026-07-14-payslip-pdf-docudesk/) _(archived 2026-07-14)_ — amends this leaf: `GeneratedDocument` v0.2.0 (`loonstrook`/`jaaropgaaf` enum values + `payslipId`/`jaaropgaafId` `$ref`s, REQ-HDD-001), generalised dataRefs assembly (REQ-HDD-002), per-payslip/per-jaaropgaaf idempotency keys (REQ-HDD-006), occ `--type loonstrook|jaaropgaaf` + `--period`/`--year` (REQ-HDD-007), payslip variant of the guarded endpoint (REQ-HDD-008)

## Purpose

Generate the standard Dutch HR documents (arbeidsovereenkomst, aanbiedingsbrief, werkgeversverklaring, getuigschrift) from templates hosted in docudesk (`namespace: hrmq`), by calling docudesk's `DocumentService::generateDocument()` on the same instance (never HTTP), storing the returned PDF on a new `GeneratedDocument` record via OpenRegister's FileService, degrading gracefully to `skipped-no-docudesk` when docudesk is absent, and giving `EmploymentContract.writtenContract` machine-checked document evidence (`nl-contract-schriftelijk`). humaniq builds no template engine — the `spec/document-template-engine` draft is superseded by this consumption leaf.

## Requirements

### Requirement: A `HrGeneratedDocument` schema SHALL record every generation attempt in a new register fragment (REQ-HDD-001)

The schema is named `HrGeneratedDocument`, and its slug MUST be
`HrGeneratedDocument` in every descriptor that declares it. It was
`GeneratedDocument`.

A schema slug is global per organisation, and filinq declares a
`generatedDocument` of its own. `SchemaMapper::find()` matches `LOWER(slug)`, so
whichever row it reached first answered for both apps, and which one that was
depended on install order.

Both records stay. They are not the same entity: filinq's is the rendered
document (`templateId`, `templateName`, `templateVersion`, `format`,
`dataRefs`, `caseId`), and this one is the HR log of what was rendered for whom
(`employeeId`, `contractId`, `payslipId`, `jaaropgaafId`, `documentType`). Only
the name collided, and the `Hr` prefix is the same move larpinq made for
`skill`, `item` and `event` (`larping_*`).

"Only filinq generates documents" is already true here and is unchanged by this:
`OfferLetterService` resolves `OCA\DocuDesk\Service\DocumentService` by FQCN and
this app renders nothing itself.

Everything else about the schema — its properties, their types, the enums, the
`$ref`s, the version — is unchanged.

#### Scenario: The schema exists under its namespaced slug

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **WHEN** the register is imported
- **THEN** a schema with slug `HrGeneratedDocument` exists in the humaniq
  register, and an object `{documentType: "arbeidsovereenkomst", employeeId:
  "<uuid>", status: "pending"}` validates against it.

#### Scenario: Fragment merges and validates
- **GIVEN** the hrmq register import (`occ` Repair step or forced settings reload)
- **WHEN** the fragments under `lib/Settings/register.d/` are deep-merged and imported
- **THEN** the `GeneratedDocument` schema exists in the hrmq register and an object `{documentType: "arbeidsovereenkomst", employeeId: "<uuid>", status: "pending"}` validates

@e2e exclude covered by tests/Unit/Settings/DocudeskDocumentsDeclarationTest.php::testTheFragmentDeclaresTheDocumentWithItsRequiredFields (phpunit): a register declaration or source scan, no browser needed

#### Scenario: Loonstrook documents now validate
- **WHEN** a `GeneratedDocument` is written with `{documentType: "loonstrook", employeeId: "<uuid>", payslipId: "<uuid>", status: "generated"}`
- **THEN** it validates (the pre-extension enum rejection of `loonstrook` is superseded by payslip-pdf-docudesk)

@e2e exclude covered by tests/Unit/Settings/DocudeskDocumentsDeclarationTest.php::testLoonstrookDocumentsValidate (phpunit): a register declaration or source scan, no browser needed

#### Scenario: Unknown documentType still rejected
- **WHEN** a `GeneratedDocument` is written with `documentType: "kerstkaart"`
- **THEN** OpenRegister schema validation rejects it (the enum stays closed; it was extended, not opened)

@e2e exclude covered by tests/Unit/Settings/DocudeskDocumentsDeclarationTest.php::testAnUnknownDocumentTypeIsRejectedByTheClosedEnum (phpunit): a register declaration or source scan, no browser needed

### Requirement: `HrDocumentService` SHALL invoke docudesk's renderer same-instance and duck-typed (REQ-HDD-002)

`lib/Service/HrDocumentService.php` SHALL resolve `OCA\DocuDesk\Service\DocumentService` and `OCA\DocuDesk\Service\TemplateService` exclusively by string FQCN through `ContainerInterface` (no compile-time import, no composer/info.xml dependency) and SHALL call `generateDocument(templateId, dataRefs, options)` with per-documentType `dataRefs` — the four letter types pass `[{register: "hrmq", schema: "Employee", id}, {register: "hrmq", schema: "EmploymentContract", id}]` (contract ref omitted when `contractId` is null); `loonstrook` passes `[{Employee}, {register: "hrmq", schema: "Payslip", id}]`; `jaaropgaaf` passes `[{Employee}, {register: "hrmq", schema: "Jaaropgaaf", id}]` — and `options = {format: "pdf", userId, adHocData: {employer: <config block, now including loonheffingennummer>, document: {type, requestedAt}}}`. Templates read the resolved objects keyed by the schema name as passed (`Employee.*`, `EmploymentContract.*`, `Payslip.*`, `Jaaropgaaf.*`, `employer.*` — the verified docudesk `DataResolverService` contract). humaniq SHALL NOT flatten object data into `adHocData` (docudesk re-resolves the objects itself) and SHALL contain no HTTP client targeting docudesk.

#### Scenario: Payload shape
@e2e exclude covered by HrDocumentServiceTest::testGenerateAssemblesDataRefsAndAdHocDataWithoutFlatteningObjectFields (phpunit)
- **GIVEN** an Employee and its permanent EmploymentContract
- **WHEN** the service assembles the generation call for `arbeidsovereenkomst`
- **THEN** `dataRefs` contains exactly the two humaniq object refs, `adHocData.employer` carries the configured employer block, and no Employee/Contract field values are copied into `adHocData`

#### Scenario: Per-type subject refs
@e2e exclude covered by HrDocumentServiceTest::testEachTypePairsTheEmployeeWithItsOwnSubject (phpunit)
- **WHEN** the service assembles a `loonstrook` and a `jaaropgaaf` generation call
- **THEN** the loonstrook `dataRefs` pair Employee with the Payslip ref, the jaaropgaaf `dataRefs` pair Employee with the Jaaropgaaf ref, and neither contains an EmploymentContract ref

#### Scenario: Same-instance only
- **GIVEN** the service implementation
- **WHEN** scanned for HTTP clients (`IClientService`, curl, guzzle) targeting docudesk
- **THEN** none exist — the only channel is the DI container resolve of docudesk's PHP services

@e2e exclude covered by tests/Unit/Settings/DocudeskDocumentsDeclarationTest.php::testNoServiceTalksToDocudeskOverHttp (phpunit): a register declaration or source scan, no browser needed

### Requirement: Template selection SHALL be config-first, discovery-second, and fail closed (REQ-HDD-003)

Per documentType the service selects the docudesk template: (1) the `SettingsService` getter for config key `documents_template_{documentType}` (a docudesk template UUID, empty default) wins when non-empty; (2) otherwise `TemplateService::getTemplatesByNamespace("hrmq")` filtered on `category === documentType` — exactly one match is used; zero or multiple matches record the attempt `failed` with an `errorMessage` naming the ambiguity, and nothing is rendered. The UUID actually used is recorded in `GeneratedDocument.templateRef`.

#### Scenario: Configured template wins
@e2e exclude covered by HrDocumentServiceTest::testGenerateUsesTheConfiguredTemplateOverDiscovery, the render template and the record's templateRef (phpunit)
- **GIVEN** `documents_template_arbeidsovereenkomst` set to UUID `T1` while discovery would find `T2`
- **WHEN** an arbeidsovereenkomst is generated
- **THEN** the render uses `T1` and the record carries `templateRef: "T1"`

#### Scenario: Ambiguous discovery fails closed
@e2e exclude covered by HrDocumentServiceTest::testGenerateFailsClosedWhenDiscoveryFindsAmbiguousTemplates (phpunit)
- **GIVEN** no configured UUID and two docudesk templates with `namespace: hrmq`, `category: getuigschrift`
- **WHEN** a getuigschrift is requested
- **THEN** no render happens and the `GeneratedDocument` ends `failed` with an `errorMessage` naming both candidates

### Requirement: The returned PDF SHALL be stored on the `GeneratedDocument` object via OpenRegister's FileService (REQ-HDD-004)

On a successful render the service writes the returned binary with `FileService::addFile()` into the `GeneratedDocument` object's OR folder as `{documentType}-{employeeNumber}-{YYYY-MM-DD}.pdf`, then records `filePath`, `generatedAt`, and `status: generated`. docudesk returns the binary and does not store it (its own audit entry in the docudesk register is informational only). A storage failure after a successful render records `failed` with a diagnostic `errorMessage`.

#### Scenario: File lands on the object
@e2e exclude covered by HrDocumentServiceTest::testGenerateStoresTheReturnedBinaryAndRecordsTheFilePath (phpunit): the stored file name pattern and filePath are asserted against the file service
- **GIVEN** docudesk installed with one humaniq arbeidsovereenkomst template
- **WHEN** generation succeeds for employee `EMP-0001`
- **THEN** the `GeneratedDocument` is `generated`, its OR object folder contains `arbeidsovereenkomst-EMP-0001-<date>.pdf`, and `filePath` names that file

#### Scenario: Store failure is a failed attempt
@e2e exclude covered by HrDocumentServiceTest::testGenerateRecordsFailedWhenStorageThrowsAfterASuccessfulRender (phpunit)
- **GIVEN** a render that succeeds but a file write that throws
- **WHEN** the attempt completes
- **THEN** the record ends `failed` with the storage error in `errorMessage` and no `filePath`

### Requirement: Absent docudesk SHALL degrade to `skipped-no-docudesk`, never an exception (REQ-HDD-005)

Availability is duck-typed (the `PayrollGLPostService` precedent): `IAppManager::isInstalled('docudesk')` plus try/catch-guarded container resolves of the two service FQCNs. Any miss records `status: skipped-no-docudesk` with an explanatory `errorMessage`; no exception propagates, nothing above INFO is logged, and the attempt is retryable once docudesk is present. humaniq carries no info.xml or composer dependency on docudesk.

#### Scenario: Instance without docudesk
@e2e exclude covered by HrDocumentServiceTest::testTheBacklogWithoutDocudeskRecordsEveryAttemptSkipped and DocumentsGenerateCommandTest::testCleanOutcomesExitZero (skipped-no-docudesk exits 0) (phpunit)
- **GIVEN** a Nextcloud instance where docudesk is not installed
- **WHEN** `occ humaniq:documents:generate` processes the backlog
- **THEN** the command exits 0 and each attempt is recorded `skipped-no-docudesk` with no exception

#### Scenario: docudesk installed later

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **GIVEN** a contract whose latest `GeneratedDocument` is `skipped-no-docudesk`
- **WHEN** docudesk is installed and the command runs again
- **THEN** a new attempt renders and ends `generated` (the skip is superseded, not permanent)

### Requirement: Generation SHALL be idempotent per (contract|employee, documentType) (REQ-HDD-006)

At most one `GeneratedDocument` in `{pending, generated}` SHALL exist per idempotency key, where the key is per documentType family: the four letter types key on (`contractId`, `documentType`) — on (`employeeId`, `documentType`) when `contractId` is null; **`loonstrook` keys on (`payslipId`, `documentType`)** — two payslips of the same employee each get their own loonstrook; **`jaaropgaaf` keys on (`jaaropgaafId`, `documentType`)** — one active document per aggregate, and since the `Jaaropgaaf` object is itself upserted per (employeeId, year), transitively one per employee-year. Enforced by the service pre-check: an existing `generated` record yields a no-op "already generated" outcome; a stale `pending` record is marked `failed` (superseded) and retried; `failed`/`skipped-no-docudesk` records never block a retry.

#### Scenario: Double invocation generates once
@e2e exclude covered by HrDocumentServiceTest::testGenerateIsIdempotentOnDoubleInvocation, the second call answering already-generated (phpunit)
- **GIVEN** one permanent written contract in the backlog
- **WHEN** `occ humaniq:documents:generate` executes twice in a row
- **THEN** exactly one `generated` `GeneratedDocument` exists for that contract and the second run reports a no-op

#### Scenario: Loonstroken key per payslip, not per employee
@e2e exclude covered by HrDocumentServiceTest::testGenerateLoonstrookIsIdempotentPerPayslipNotPerEmployee (phpunit)
- **GIVEN** one employee with two Payslips (2026-05 and 2026-06), the first already having a `generated` loonstrook
- **WHEN** the loonstrook backlog runs
- **THEN** the 2026-05 payslip no-ops and the 2026-06 payslip gets its own new loonstrook — the null-`contractId` employee-level fallback does NOT collapse them

### Requirement: An occ command SHALL be the backlog trigger (REQ-HDD-007)

`lib/Command/DocumentsGenerateCommand.php` SHALL register `humaniq:documents:generate [--type <t>] [--employee <id>] [--period <YYYY-MM>] [--year <YYYY>]` in `appinfo/info.xml` `<commands>`. Default backlog (no options): every `EmploymentContract` with `type: permanent` and `writtenContract: true` lacking an active arbeidsovereenkomst document — unchanged. `--type` filters/switches the documentType: the letter types other than `arbeidsovereenkomst` have no backlog semantics and require `--employee`; **`--type loonstrook`** has real backlog semantics — every `Payslip` lacking an active loonstrook document, optionally narrowed by `--period` and/or `--employee`; **`--type jaaropgaaf`** REQUIRES `--year` and processes every employee with at least one payslip in that year (or just `--employee`), aggregating then rendering per employee. Option misuse — `--period` with any type but loonstrook, `--year` with any type but jaaropgaaf, or `--type jaaropgaaf` without `--year` — yields a `usage-error` outcome, exit 1, nothing generated. Output: one line per attempt plus a summary; exit `0` when every attempt ends `generated`, `skipped-no-docudesk`, or no-op, `1` when any ends `failed` or `usage-error`.

#### Scenario: Backlog selection
@e2e exclude covered by HrDocumentServiceTest::testTheBacklogGeneratesOnlyTheUndocumentedPermanentContract (phpunit)
- **GIVEN** two permanent written contracts (one already documented) and one temporary contract
- **WHEN** `occ humaniq:documents:generate` runs with docudesk present
- **THEN** exactly one new arbeidsovereenkomst is generated (the undocumented permanent one); the temporary contract is not selected

#### Scenario: Employee-level type requires --employee
@e2e exclude covered by HrDocumentServiceTest::testGenerateBacklogRefusesANonDefaultTypeWithoutEmployee (phpunit)
- **WHEN** `occ humaniq:documents:generate --type werkgeversverklaring` runs without `--employee`
- **THEN** the command refuses with a usage error and generates nothing

#### Scenario: Loonstrook backlog by period
@e2e exclude covered by HrDocumentServiceTest::testTheLoonstrookBacklogForAPeriodGeneratesItsUndocumentedPayslips (phpunit)
- **GIVEN** three Payslips for 2026-05 (one already documented) and two for 2026-06
- **WHEN** `occ humaniq:documents:generate --type loonstrook --period 2026-05` runs with docudesk present
- **THEN** exactly two new loonstroken are generated (the undocumented 2026-05 ones); the 2026-06 payslips are not selected

#### Scenario: Jaaropgaaf requires --year
@e2e exclude covered by HrDocumentServiceTest::testGenerateBacklogRefusesJaaropgaafWithoutYear (phpunit)
- **WHEN** `occ humaniq:documents:generate --type jaaropgaaf` runs without `--year`
- **THEN** the command refuses with a usage error and neither aggregates nor generates anything

### Requirement: One guarded endpoint SHALL back the contract-detail manifest action (REQ-HDD-008)

`appinfo/routes.php` SHALL keep its single `['name' => 'document#generate', 'url' => '/api/documents/generate', 'verb' => 'POST']` entry before the SPA catch-all — the endpoint stays singular with optional params, NO new route (payslip-pdf-docudesk design.md D6). `lib/Controller/DocumentController.php::generate()` carries `#[NoAdminRequired]` (CSRF protection stays on — the manifest api-call dispatcher sends the requesttoken) and dispatches on `documentType`: the letter types require `contractId`, resolved via `authorizeContract()` under the caller's RBAC (unknown/unauthorized → 404, no docudesk call); **`loonstrook` requires `payslipId`, resolved via `authorizePayslip()` — the identical RBAC-scoped ObjectService resolution against the `Payslip` schema** (unknown/unauthorized → 404 before any docudesk call; `employeeId` is taken from the resolved payslip and `contractId` stays null); a missing subject param for the requested type → 400; `jaaropgaaf` is NOT accepted on this endpoint (occ-only in MVP). `src/manifest.json` carries both page actions: `EmploymentContractDetail` "Genereer arbeidsovereenkomst" (`params: {contractId: "@objectId", documentType: "arbeidsovereenkomst"}`) and `PayslipDetail` "Genereer PDF" (`params: {payslipId: "@objectId", documentType: "loonstrook"}`), each `{type: "api-call", method: "POST", confirm: true}` with pre-translated toasts.

#### Scenario: Action generates from the detail page
- **GIVEN** a permanent written contract's detail page with docudesk present
- **WHEN** the user confirms the "Genereer arbeidsovereenkomst" action
- **THEN** the endpoint returns the created `GeneratedDocument` outcome, a success toast shows, and the page refreshes

@e2e exclude covered in part by tests/js/contractGenerateAction.test.mjs (node) and DocumentControllerGenerateGoldenTest::testReadableContractRendersTheRequestedLetter (phpunit): the contract page carries a confirmed POST header action with the contract's own id and the arbeidsovereenkomst type, and the endpoint answers the service outcome for a readable contract; that the toast shows and the page refreshes is the manifest dispatcher's

#### Scenario: Unknown contract is rejected before rendering

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- **WHEN** `POST /api/documents/generate` is called with a non-existent `contractId`
- **THEN** the response is 404 and no docudesk call or `GeneratedDocument` write happens

#### Scenario: Payslip action generates from the payslip page
@e2e exclude covered by tests/Unit/Manifest/PayslipGenerateActionManifestTest.php::testThePayslipActionPostsTheLoonstrookRequestForThePageObject (the confirmed action posts {payslipId, documentType: loonstrook}) and tests/Unit/Controller/DocumentControllerGenerateGoldenTest.php::testReadablePayslipIsRenderedForTheCaller (the payslip resolves under the caller and the outcome is returned) (phpunit)
- **GIVEN** a payslip's detail page with docudesk present
- **WHEN** the user confirms the "Genereer PDF" action
- **THEN** `POST /api/documents/generate` receives `{payslipId, documentType: "loonstrook"}`, the payslip resolves under the caller's RBAC, and the outcome names the created loonstrook `GeneratedDocument`

#### Scenario: Unknown payslip is rejected before rendering

@e2e exclude API-only: an HTTP endpoint contract (status, body, refusal) that no screen exposes; belongs to Newman

- **WHEN** `POST /api/documents/generate` is called with `documentType: "loonstrook"` and a non-existent `payslipId`
- **THEN** the response is 404 and no docudesk call or `GeneratedDocument` write happens

### Requirement: A corpus rule SHALL demand document evidence for written permanent contracts (REQ-HDD-009)

`lib/Standards/rules/labour.json` gains `nl-contract-schriftelijk` (domain `labour`, jurisdiction `NL`, framework `bw7-10`, source BW art. 7:655, severity `recommended`, `machineCheckable: true`): a permanent `EmploymentContract` with `writtenContract: true` shall have an active `GeneratedDocument` of type `arbeidsovereenkomst` in status `generated` referencing it. Check provider `lib/Standards/Checks/NlDocumentChecks.php` (auto-discovered by RuleEngine) keys the predicate on `EmploymentContract` objects; `RuleAuditService` enriches the audit `$context` with `documents.generatedArbeidsovereenkomstByContract` (contractId → present) so the predicate stays a pure `fn(array $o, array $context): bool` (the `NlGlPostChecks` precedent).

#### Scenario: Undocumented written contract flagged
@e2e exclude covered by RuleAuditServiceTest::testOnlyTheUndocumentedPermanentWrittenContractIsFlagged (phpunit)
- **GIVEN** a permanent contract with `writtenContract: true` and no `generated` arbeidsovereenkomst
- **WHEN** `occ humaniq:rules:audit` runs
- **THEN** an `nl-contract-schriftelijk` violation is reported for that contract

#### Scenario: Documented contract passes
@e2e exclude covered by RuleAuditServiceTest::testOnlyTheUndocumentedPermanentWrittenContractIsFlagged, with the temporary contract beside it (phpunit)
- **GIVEN** the seeded `contract-jansen-permanent` with its seeded `generated` arbeidsovereenkomst
- **WHEN** the audit runs
- **THEN** no `nl-contract-schriftelijk` violation is reported for it (and temporary contracts are never flagged)

### Requirement: Manifest pages SHALL expose the documents under Personeel, and seeds SHALL ship both outcome examples (REQ-HDD-010)

`src/manifest.json`: the `EmployeesGroup` menu ("Personeel") gains child `GeneratedDocuments` (label "Documenten", icon `FileDocumentOutline`); pages `GeneratedDocuments` (index: columns `documentType`, `status` badge, `employeeId`, `generatedAt`; default sort `generatedAt` desc) and `GeneratedDocumentDetail` (data widget, related widget resolving Employee/EmploymentContract, sidebar with the default Files tab + Audit Trail tab via `hiddenTabs: ["notes", "tags", "tasks"]`), structured like the existing detail pages. `hr-documents.json` `components.objects` seeds (placeholder convention of `hr-seed.json`): the anchor `EmploymentContract` `contract-jansen-permanent` (`employeeId: "employee-jansen"`, permanent, written), one `generated` `GeneratedDocument` `gendoc-arbeidsovereenkomst-jansen` referencing it, and one `skipped-no-docudesk` `GeneratedDocument` `gendoc-werkgeversverklaring-jansen-skipped` (`contractId: null`) — all identifiers obvious placeholders.

#### Scenario: Manifest stays valid
@e2e exclude Validated by `npm run check:manifest` in CI (ci.yml frontend-checks), a Node validator, not a browser journey; the GeneratedDocuments and GeneratedDocumentDetail pages, the GeneratedDocuments menu entry and the EmploymentContractDetail documents/generate action checked in src/manifest.effective.json
- **WHEN** `npm run check:manifest` runs
- **THEN** it exits 0 and both new pages, the menu entry, and the contract-detail action are present

#### Scenario: Idempotent seed

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **WHEN** the register import (Repair step) runs twice
- **THEN** the seeded contract and both seeded documents exist exactly once

### Requirement: The slug rename SHALL be migrated on an existing install (REQ-HDD-020)

A repair step SHALL rename the schema row's slug from `GeneratedDocument` to
`HrGeneratedDocument`, scoped to this app's `application` id, and it SHALL run
after `MigrateSchemaApplicationId` and before `InitializeRegister`.

Shipping the renamed slug in the descriptors alone migrates nothing.
`ImportHandler` resolves a schema by `(application, slug)`, and its not-found
branch is not an error path: it CREATES a second, empty schema. Every stored
object would stay behind on the old row, reachable by nothing, with no error
raised and the collection simply rendering empty.

The UPDATE MUST be scoped to the application id as well as the slug. An UPDATE
matching on slug alone would rename filinq's row too, which is the very row this
change exists to stop answering for this app's lookups.

It SHALL move no data. An object is bound to its schema by numeric id (`_schema`,
and the shard tables are named `oc_openregister_table_<registerId>_<schemaId>`),
so a slug is one column on one row and every object, table and link follows it
untouched.

It SHALL be idempotent, and SHALL refuse rather than merge when both slugs are
present: two rows sharing `(application, slug)` means one silently wins every
lookup and the other's objects become unreachable, which is a decision about
data rather than a migration.

#### Scenario: An existing install is renamed in place

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **GIVEN** a schema row with slug `GeneratedDocument` under application `humaniq`
- **WHEN** the repair step runs
- **THEN** that row's slug is `HrGeneratedDocument`, and the UPDATE named the
  application id as well as the slug.

#### Scenario: A second run does nothing
@e2e exclude covered by MigrateSchemaSlugTest::testASecondRunDoesNothing (phpunit)

- **GIVEN** a schema row already carrying `HrGeneratedDocument`
- **WHEN** the repair step runs
- **THEN** no row is written.

#### Scenario: Both slugs present is refused, not merged
@e2e exclude covered by MigrateSchemaSlugTest::testItRefusesWhenBothSlugsExist (phpunit)

- **GIVEN** rows carrying both `GeneratedDocument` and `HrGeneratedDocument`
- **WHEN** the repair step runs
- **THEN** no row is written and the refusal is logged.

#### Scenario: An unreadable schemas table does nothing

@e2e exclude pure data rule: what the register stores (schema, seed, import, version), no screen of its own

- **GIVEN** a schemas table that cannot be read
- **WHEN** the repair step runs
- **THEN** no row is written, because "I could not tell" is not "there is
  nothing to rename".

### Requirement: HR SHALL make an employer statement from the contract page (REQ-HDD-011)

`EmploymentContractDetail` SHALL offer the action `Werkgeversverklaring maken`. After
confirmation it SHALL call `POST /api/documents/generate` with the contract id and
`documentType: werkgeversverklaring`. The contract SHALL resolve under the caller's rights
before filinq is called. The page SHALL show the outcome and the new document.

Rows: `fil-employer-statement` (humaniq matrix).

#### Scenario: HR makes a statement for a mortgage
@e2e tests/e2e/spec-coverage/employer-statement-from-the-contract.spec.ts
- **GIVEN** a permanent contract with filinq's employer statement template installed
- **WHEN** an HR adviser confirms `Werkgeversverklaring maken` on the contract page
- **THEN** a `GeneratedDocument` of type `werkgeversverklaring` with status `generated` is
  created for the contract's employee, and the PDF opens from the contract page

#### Scenario: A user without access to the contract gets nothing
@e2e tests/e2e/spec-coverage/employer-statement-from-the-contract.spec.ts
- **WHEN** a user who cannot read the contract calls the endpoint with its id and
  `documentType: werkgeversverklaring`
- **THEN** the response is 404 and filinq is not called

#### Scenario: Without the template the outcome says so
@e2e tests/e2e/spec-coverage/employer-statement-from-the-contract.spec.ts
- **GIVEN** filinq is installed without the employer statement template
- **WHEN** HR confirms the action
- **THEN** the document is recorded as `failed` with the reason that no template was found

### Requirement: Each employer statement SHALL be a new document (REQ-HDD-012)

Generation of `werkgeversverklaring` SHALL NOT be deduplicated. Each confirmed action SHALL
create a new `GeneratedDocument`, and earlier statements SHALL stay.

#### Scenario: A second statement a week later
@e2e tests/e2e/spec-coverage/employer-statement-from-the-contract.spec.ts
- **GIVEN** a contract with a generated employer statement from last week
- **WHEN** HR confirms the action again
- **THEN** a second `generated` statement exists and the first is unchanged
