## MODIFIED Requirements

### Requirement: Rejection reason is captured when the approver rejects

The `reject` transition SHALL capture a `rejectionReason` from the approver at rejection time,
never via the object's edit form. The Timesheet schema SHALL declare the reason as a required
transition input (`x-openregister-lifecycle.transitions.reject.inputs`), `TimesheetDetail`'s
Reject action SHALL declare the same input so the page prompts for it before posting the
transition, and OpenRegister SHALL refuse a reject without it. The reject-edge stamping accepts
`rejectionReason` as the single allowlisted client-supplied process value.

#### Scenario: Rejecting prompts for and records the reason

- **GIVEN** a submitted Timesheet and a manager on `TimesheetDetail`
- **WHEN** the manager chooses Reject and enters "Uren komen niet overeen met aanwezigheid"
- **THEN** the timesheet moves to `rejected` with that `rejectionReason` persisted on the
  carrying write
- **AND** the employee sees the reason on their read-only Goedkeuring panel

#### Scenario: A reject without a reason is refused
@e2e exclude an API path with no screen of its own; the page cannot send it because the dialog requires the field

- **GIVEN** a submitted Timesheet
- **WHEN** a client posts the `reject` transition without a `rejectionReason`
- **THEN** OpenRegister refuses it and the timesheet stays `submitted`

#### Scenario: The reason cannot ride any other write

@e2e exclude API-tamper path has no UI surface; verified by the stamping listener unit tests
- **WHEN** a client supplies `rejectionReason` on a write that is not a submitted→rejected edge
- **THEN** the supplied value is discarded and the stored value persists
