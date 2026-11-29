## ADDED Requirements

### Requirement: The admin page splits into tabs
The humaniq admin page MUST be one `CnAdminSettingsShell` in the board look that shows the version card and draws an underline tab strip General, Roles and rights, Expense categories and Audit trail (board HuInstellingen, hydra admin-settings-tabs). It MUST mount only the open tab's sections and MUST keep the open tab in the URL fragment. General holds the version card and the sign-in settings; each other tab holds the section it names.

#### Scenario: An admin opens the Audit trail tab
@e2e exclude Asserted in tests/js/adminSettingsTabs.test.mjs; the pixel check against board HuInstellingen covers the drawn page.
- **GIVEN** an administrator on /settings/admin/humaniq
- **WHEN** they open the Audit trail tab
- **THEN** the address MUST end in `#audit`
- **AND** the page MUST show the newest audit entries
- **AND** the sections of the other tabs MUST NOT be mounted
