# Tasks: feature-toggle-surface

- [x] 1.1 `FeatureToggleState` reads the declared toggles and asks OpenRegister for the effective map; unit tests for every branch.
- [x] 1.2 `PageController` provides initial state `features` from it, and opens without it; unit tests.
- [x] 2.1 `GET`/`PUT /api/settings` served by OpenRegister's `GenericSettingsController` with a settings plane for humaniq (`SettingsControllerFactory`), documented in openapi.json; unit tests.
- [x] 2.2 The admin section mounts nextcloud-vue's `CnFeatureToggles` for humaniq; test (tests/js/adminSettingsTabs.test.mjs, tests/e2e/feature-toggles-admin.spec.ts).
