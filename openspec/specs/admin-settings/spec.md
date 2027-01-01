---
capability: admin-settings
status: done
built_by: openspec/changes/archive/2026-11-29-admin-settings-tabs
---

# admin-settings Specification

**Status**: done
**Scope**: humaniq
**OpenSpec changes**:
- [admin-settings-tabs](../../changes/archive/2026-11-29-admin-settings-tabs/) _(archived 2026-11-29)_ — the admin page splits into General, Roles and rights, Expense categories and Audit trail tabs and shows the version card (kind: code)

## Purpose

The humaniq admin page at /settings/admin/humaniq (board HuSettings): one `CnAdminSettingsShell` with a tab per part of the page, as every Conduction admin page (hydra admin-settings-tabs, ADR-004 Settings).

## Requirements

### Requirement: The admin page splits into tabs
The humaniq admin page MUST be one `CnAdminSettingsShell` in the board look that shows the version card and draws an underline tab strip General, Roles and rights, Expense categories and Audit trail (board HuSettings, hydra admin-settings-tabs). It MUST mount only the open tab's sections and MUST keep the open tab in the URL fragment. General holds the version card and the sign-in settings; each other tab holds the section it names.

#### Scenario: An admin opens the Audit trail tab
@e2e tests/e2e/spec-coverage/admin-settings-audit-tab.spec.ts (the address ends in #audit, the newest audit entries are listed, and the General tab's sections are not mounted)
- **GIVEN** an administrator on /settings/admin/humaniq
- **WHEN** they open the Audit trail tab
- **THEN** the address MUST end in `#audit`
- **AND** the page MUST show the newest audit entries
- **AND** the sections of the other tabs MUST NOT be mounted
