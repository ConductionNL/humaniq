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

#### Scenario: Register-only schemas are not claimed as managed UI
@e2e exclude stale: the manifest now ships index and detail pages for Employee, EmploymentContract, PayrollRun and Payslip, so the claim this scenario guards no longer holds and a test would assert the opposite; the scenario needs a spec update, not a test
- **WHEN** the product page or info.xml describes the Employee / EmploymentContract / PayrollRun /
  Payslip / WageTaxFiling objects
- **THEN** the copy describes them as OpenRegister data audited by the compliance rule engine, and
  does **not** imply a dedicated management UI exists for them, because `src/manifest.json` ships
  no page/route for any of those schemas (only `Timesheets`/`Expenses`).

#### Scenario: Version is consistent across surfaces
@e2e exclude the product page lives in conduction-website, so only info.xml can be read here; that side is covered by tests/Unit/AppInfoTest.php::testTheInfoXmlVersionIsAPreOneBeta (phpunit: one version, pre-1.0 and labelled beta; the 0.1.x line the scenario names has moved on to 0.3.x)
- **WHEN** a reviewer compares the version shown on the product page against
  `humaniq/appinfo/info.xml`'s `<version>`
- **THEN** the product page's `version` prop is derived from the same `0.1.x` line as
  `info.xml`'s `<version>0.1.0</version>`, labelled "Beta".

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
