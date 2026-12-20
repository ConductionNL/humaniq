# Proposal: leave-stamp-keeps-historic-state

## Why
`LeaveRequestProcessStampListener` stamps every new leave request `draft` with
empty process fields. That is right for a request a user files, and wrong for a
historic import: integriq's Jira/Tempo sync writes approved leave inside
OpenRegister's historic-import scope, and the stamp turned every imported
leave back into a draft (live run, 20 Dec 2026). The coordinator decided
(20 Dec, 19:50Z): OpenRegister answers whether a create keeps its state, and
humaniq skips the create stamp only while it answers true.

## What changes
- New `HistoricImportScope` asks OpenRegister's read-only
  `LifecycleStatesQueryInterface::isKeepingStates()` (openregister#16508),
  behind `interface_exists()` (ADR-083). An OpenRegister without the contract,
  or one that cannot answer, reads as "not a historic import".
- `LeaveRequestProcessStampListener::stampCreating()` leaves the create alone
  while it answers true. Updates are stamped as before.

## Impact
No schema, route or lifecycle change. Needs openregister#16508 released for
the skip to take effect; until then behaviour is unchanged.
