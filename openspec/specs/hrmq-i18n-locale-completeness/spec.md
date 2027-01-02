---
capability: hrmq-i18n-locale-completeness
status: done
built_by: openspec/changes/archive/2026-08-22-hrmq-i18n-locale-completeness
---

# hrmq-i18n-locale-completeness Specification

**Status**: done
**Scope**: hrmq
**OpenSpec changes**:
- [hrmq-i18n-locale-completeness](../../changes/archive/2026-08-22-hrmq-i18n-locale-completeness/) _(archived 2026-08-22, merged as humaniq#140)_ — English sentence-case source keys in the manifest's menu/page text plus real `l10n/en.json` and `l10n/nl.json` catalogues with an identical key set, so the app nav renders in the session locale instead of echoing its keys (kind: code)

## Purpose

Bring hrmq onto hydra ADR-007: English sentence-case strings are the app's i18n source keys, and
`l10n/en.json` + `l10n/nl.json` both exist with an identical key set. Before this capability the
manifest used Dutch literals as translation keys and the app shipped no locale catalogue at all,
so `translate('hrmq', key)` returned the key itself — every locale, English included, was served
the Dutch literal, and the locale fetch on boot 404'd.

## Requirements

### Requirement: HRMQ ships English-source manifest text with real locale catalogues

`src/manifest.json` menu/page text SHALL use English sentence-case strings as i18n keys, and the
app SHALL ship `l10n/en.json` + `l10n/nl.json` with an identical key set, per ADR-007.

**Feature tier**: MVP

#### Scenario: Manifest text is English, not Dutch
@e2e exclude covered by tests/Unit/Manifest/ManifestTextIsEnglishTest.php::testMenuLabelsAndPageTitlesAreEnglishSourceStrings (phpunit): every menu label and page title is a sentence-case key of l10n/nl.js with a Dutch text of its own (eleven listed cognates aside); no browser needed

- GIVEN a reader inspects `src/manifest.json`'s `menu[].label` and `pages[].title` fields
- WHEN they check the source language
- THEN every value MUST be an English sentence-case string
- AND MUST NOT be a Dutch literal used as a translation key

#### Scenario: en.json and nl.json have zero key gaps
@e2e exclude Validated by `npm run check:l10n` (tests/validate-l10n-parity.js check 2, identical key sets) in CI (ci.yml frontend-checks), a Node validator, not a browser journey

- GIVEN `l10n/en.json` and `l10n/nl.json`
- WHEN their key sets are compared
- THEN they MUST be identical
- AND neither file MUST be missing a key present in the other

### Requirement: The app-nav menu renders in the session locale

Navigation labels rendered via `CnAppNav`'s `effectiveTranslate(item.label)` SHALL resolve against
a real `hrmq` locale catalogue rather than falling back to the raw manifest string.

**Feature tier**: MVP

#### Scenario: Dutch session locale shows Dutch labels from the catalogue

@e2e tests/e2e/i18n-nav-labels.spec.ts
- GIVEN a user session with locale `nl_NL`
- WHEN the app nav renders the `Timesheets` menu entry
- THEN the displayed label MUST come from `l10n/nl.json`'s translation of the `"Timesheets"` key
- AND MUST NOT be a hardcoded Dutch literal baked into the manifest

#### Scenario: English session locale shows English labels

@e2e tests/e2e/i18n-nav-labels.spec.ts
- GIVEN a user session with locale `en_US`
- WHEN the app nav renders the `Timesheets` menu entry
- THEN the displayed label MUST be `"Timesheets"` (the English source key, identity-mapped in
  `l10n/en.json`)

### Requirement: The translation fetch resolves to real content

`loadTranslations('hrmq', ...)` SHALL fetch a locale file that actually exists for at least the
supported `en`/`nl` locales.

**Feature tier**: MVP

#### Scenario: The locale fetch does not 404 for a supported locale
@e2e exclude covered by tests/Unit/Settings/LocaleCatalogueFilesTest.php::testEveryBrowserCatalogueHasAServerCatalogueThatParses (phpunit): the served l10n/<locale>.json exists for every shipped locale, no browser needed

- GIVEN a non-default supported locale (e.g. `nl`)
- WHEN `src/main.js`'s `tryLoadTranslations()` fires on app boot
- THEN the underlying `GET /custom_apps/hrmq/l10n/nl.json` request MUST succeed
- AND MUST NOT 404
