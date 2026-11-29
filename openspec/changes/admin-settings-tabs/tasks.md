# Tasks: admin-settings-tabs

- [x] 1. The admin page splits into four tabs and shows the version card
  - Code: `src/views/settings/AdminSettings.vue`, `src/views/settings/adminTabs.js`
  - Tests: `tests/js/adminSettingsTabs.test.mjs`; `tests/js/adminSettingsRoles.golden.test.mjs` stubs the new import
- [x] 2. The General label in the catalogue (en, nl; `l10n/nl.js` regenerated)
- [x] 3. `@conduction/nextcloud-vue` ^2.259.0 (`tabInFragment`)
