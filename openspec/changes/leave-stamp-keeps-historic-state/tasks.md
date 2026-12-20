# Tasks: leave-stamp-keeps-historic-state

- [x] 1.1 `HistoricImportScope` (Support): asks OpenRegister's `LifecycleStatesQueryInterface` behind `interface_exists()`; false when it cannot answer.
- [x] 1.2 `LeaveRequestProcessStampListener` skips the create stamp while `HistoricImportScope::isActive()` is true.
- [x] 1.3 Tests: both listener paths (historic keeps the payload; otherwise draft), and every branch of `HistoricImportScope`.
- [ ] 2.1 After openregister#16508 is released: rerun integriq's live Jira/Tempo run and confirm approved leave stays approved.
