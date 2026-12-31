# beta-alignment Specification

## Purpose
Humaniq's public surfaces agree with the app: the product page, the docs site and `appinfo/info.xml` use one feature vocabulary, the declared dependencies match what the code needs, and every marketing or compliance claim traces to shipped code.

## Requirements

### Requirement: Cross-surface feature vocabulary agreement
Humaniq's code metadata (`appinfo/info.xml`), the public product page
(`conduction-website/src/pages/apps/humaniq.mdx` + NL i18n), and any docs site SHALL describe the same
canonical feature list, worded consistently, and SHALL NOT claim a capability that has no
corresponding shipped code path.

#### Scenario: Product page feature bullets match info.xml description
@e2e exclude a comparison with the product page, which lives in conduction-website and not in this repository, so no assertion can read both sides here; the info.xml side is covered by tests/Unit/AppInfoTest.php::testTheDescriptionClaimsNoOtherAppsComplianceMarks (phpunit)
- **WHEN** a reviewer compares the `<description>` in `humaniq/appinfo/info.xml` against the
  `FeatureList` items in `conduction-website/src/pages/apps/humaniq.mdx`
- **THEN** both list the same three shipped feature areas — Timesheets with an approval workflow,
  Expense claims with an approval workflow, and the HR/payroll compliance rule engine — using
  matching terminology.

#### Scenario: The manifest ships the pages the copy describes for the register schemas
@e2e exclude covered by tests/js/specMatchesApp.test.mjs 'every named register schema has an index page and a detail page' (node): the manifest fragment `src/manifest.d/hr-objects.json` carries an index page and a detail page for Employee, EmploymentContract, PayrollRun and Payslip
- **WHEN** the product page or info.xml describes the Employee / EmploymentContract / PayrollRun /
  Payslip objects
- **THEN** the copy may describe a list and a detail page for each, because `src/manifest.json`
  plus its `src/manifest.d/` fragments ship an index page (`/employees`, `/contracts`,
  `/payroll-runs`, `/payslips`) and a detail page for every one of them
- **AND** the copy does not claim a capability beyond those pages, such as a payroll-run editor,
  that has no shipped code path.

#### Scenario: Version is consistent across surfaces
@e2e exclude covered by tests/js/specMatchesApp.test.mjs 'info.xml is on the 0.3.x beta line' (node): info.xml's <version> is a 0.3.x beta
- **WHEN** a reviewer compares the version shown on the product page against
  `humaniq/appinfo/info.xml`'s `<version>`
- **THEN** the product page's `version` prop is derived from the same `0.3.x` beta line as
  `info.xml`'s `<version>` (`0.3.0-beta.2` at the time of writing), labelled "Beta".

### Requirement: Declared dependencies match actual code
Any external app dependency the product page or docs assert SHALL be declared in
`appinfo/info.xml`, and any dependency declared in `appinfo/info.xml` SHALL be verifiable in code.

#### Scenario: OpenRegister dependency is declared
@e2e exclude covered by tests/Unit/AppInfoTest.php::testTheOpenRegisterDependencyIsDocumentedInInfoXml (phpunit): src/manifest.json depends on openregister and info.xml's <dependencies> block carries the explanatory OpenRegister comment
- **WHEN** `src/manifest.json` declares `"dependencies": ["openregister"]` and Humaniq's Vue pages
  read/write the OpenRegister object store directly
- **THEN** `humaniq/appinfo/info.xml`'s `<dependencies>` block documents the OpenRegister dependency
  (via an explanatory comment, since NC's `app-info.xsd` has no native cross-app dependency
  element).

### Requirement: Marketing/compliance claims trace to shipped code
Every standard, law, or framework named on the product page or in info.xml SHALL be traceable to
an implemented check in `lib/Standards/`.

#### Scenario: Named legal frameworks are implemented
@e2e exclude covered by tests/Unit/AppInfoTest.php::testTheFrameworksInfoXmlNamesAreReferencedByRulesOrChecks (phpunit): GDPR and wage-tax law, the frameworks info.xml names, are referenced by lib/Standards/rules or lib/Standards/Checks
- **WHEN** the product page or info.xml names a legal framework (e.g. Wet minimumloon, Wet LB
  1964, GDPR, EU labour directives, ILO conventions)
- **THEN** at least one rule in `lib/Standards/rules/payroll.json` or a `CheckProvider` in
  `lib/Standards/Checks/` references that framework.

#### Scenario: Unimplemented compliance marks are not claimed
@e2e exclude covered by tests/Unit/AppInfoTest.php::testTheDescriptionClaimsNoOtherAppsComplianceMarks (phpunit) for info.xml; the product page lives in conduction-website, not in this repository, and has no humaniq screen
- **WHEN** a compliance mark is not found anywhere in `lib/Standards/`, `lib/`, or `src/` (e.g.
  Peppol, SEPA, BBV, DigiD — vocabulary that belongs to other Conduction apps, not Humaniq)
- **THEN** the product page and info.xml SHALL NOT claim it for Humaniq.
