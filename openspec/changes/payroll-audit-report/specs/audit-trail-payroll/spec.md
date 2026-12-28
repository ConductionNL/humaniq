## MODIFIED Requirements

### Requirement: An admin-facing, defensible audit export SHALL be renderable per PayrollRun through the existing docudesk consumption leaf (REQ-AUDP-004)

Humaniq SHALL ship a report template `payroll-audit-report` as a seed object of OpenRegister's `report-templates` register (`lib/Settings/register.d/hr-report-templates.json`). It takes one parameter, `payrollRunId`, reads the run's `Payslip` objects, and has these sections: the number of payslips, the payslips per engine version, an `audit-chain` section over the run's payslips and an `audit-chain` section over the `PayrollRun` object. A humaniq service SHALL render the template through OpenRegister's report engine with the caller's read rights and SHALL assemble `auditReport` from that render: each payslip's `engineVersion` and `calculatedAt` (from its run) and `engineInputSnapshot`, the chain-verification result of both `audit-chain` sections, and the audit-trail entries those sections cover (their number and id range). Until the engine can list rows, the service SHALL read the three per-payslip fields itself; that step is named in the change and goes when the engine's row-list section ships. Rendering to a document SHALL go through docudesk; without docudesk the request SHALL end with status `skipped-no-docudesk` and SHALL NOT throw. Humaniq SHALL add no hashing, chaining, PDF or ZIP code, and `GeneratedDocument.employeeId` SHALL stay required.

#### Scenario: A report assembles the full provenance picture
@e2e exclude covered by tests/Unit/Service/PayrollAuditReportServiceTest.php::testAReportAssemblesTheFullProvenancePicture and tests/Unit/Service/PayrollAuditReportFiguresTest.php (phpunit): a report service with no screen of its own
- **GIVEN** a calculated `PayrollRun` with three engine-produced Payslips
- **WHEN** the `payroll-audit-report` is rendered for it
- **THEN** `auditReport` names all three payslips' `engineVersion`/`calculatedAt`/`engineInputSnapshot`, includes the chain-verification result, and includes the audit-trail entries for the run's scope

#### Scenario: Absent docudesk degrades, never throws
@e2e exclude covered by tests/Unit/Service/PayrollAuditReportServiceTest.php::testAbsentDocudeskDegradesNeverThrows (phpunit): needs an instance without docudesk
- **GIVEN** an instance without docudesk installed
- **WHEN** a `payroll-audit-report` is requested for a run
- **THEN** the request ends with status `skipped-no-docudesk` and no exception

#### Scenario: humaniq ships no PDF or ZIP machinery
@e2e exclude covered by NoDocumentMachineryTest::testComposerRequiresNoPdfOrZipLibrary and ::testLibBuildsNoPdfOrZipAndRendersThroughDocudesk (phpunit)
- **GIVEN** the humaniq `composer.json` and `lib/` tree after this change
- **WHEN** scanned for a PDF library or a ZIP-export/verifier-script generator
- **THEN** none exists — rendering happens exclusively through the docudesk `DocumentService`/`TemplateService` FQCN resolve
