# Proposal: admin-settings-tabs

## Why

The admin page at /settings/admin/humaniq draws four sections on one page with the version card hidden. The fleet change admin-settings-tabs (hydra, ADR-004 Settings amended; decision 29 Nov 2026) makes every Conduction admin page with more than one section one `CnAdminSettingsShell` with tabs: the board look, the underline strip, the open tab in the URL fragment, only the open tab mounted, and the version card first. hydra's adoption table (row 18) gives humaniq four tabs; board HuInstellingen draws them.

## What changes

- The shell draws a tab strip (`tabsVariant="underline"`, `lazyTabs`, `tabInFragment`) and shows the version card again.
- **General**: version card, Sign-in. **Roles and rights**, **Expense categories** and **Audit trail** each hold their section.
- The sections themselves are unchanged.
- `@conduction/nextcloud-vue` ^2.259.0, the first release whose shell takes `tabInFragment`.
