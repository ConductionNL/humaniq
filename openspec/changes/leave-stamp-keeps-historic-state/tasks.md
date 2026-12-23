# Tasks: leave-stamp-keeps-historic-state

- [x] 1.1 `HistoricImportScope` (Support): asks OpenRegister's `LifecycleStatesQueryInterface` behind `interface_exists()`; false when it cannot answer.
- [x] 1.2 `LeaveRequestProcessStampListener` skips the create stamp while `HistoricImportScope::isActive()` is true.
- [x] 1.3 Tests: both listener paths (historic keeps the payload; otherwise draft), and every branch of `HistoricImportScope`.
- [ ] 2.1 After openregister#16508 is released: rerun integriq's live Jira/Tempo run and confirm approved leave stays approved.
- [x] REQ-LVM-H02: inside the historic-import scope an update keeps the stored process fields (no approver, time or decision for the acting user); tests for the import update and the UI approval.
- [x] One-off repair `occ humaniq:leave:clear-import-approvals [--by=admin] [--apply]` (dry run by default): clears approvedBy/approvedAt and the one matching decision only where the request was never submitted, is approved by that account, and carries an approved decision by it at exactly approvedAt; it writes inside ProcessFieldRepairScope so the stamp listener leaves the write alone.
