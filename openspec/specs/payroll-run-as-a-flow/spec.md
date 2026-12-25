# payroll-run-as-a-flow Specification

## Purpose
The fleet audit's wave-5 line for humaniq reads "payroll flow + waits + date timers": the monthly payroll run is flow-shaped orchestration living outside any engine. Today the pipeline is a manually stepped occ chain — `occ humaniq:payroll:run` computes the draft run and payslips (`PayrollRunService`), an accountant reads the mutation diff (`PayrollMutationService`), a human flips `PayrollRun.status` from `draft` to `approved` by editing the object (the schema keeps the enum deliberately lifecycle-less), `occ humaniq:glpost:run` posts the journal to shillinq and stamps `posted`, and `occ humaniq:netpay:run` raises the SEPA batch. The ORDER and the TIMING of those steps live entirely in the operator's head: nothing records that a run is waiting on review, nothing carries the reviewer's decision, and a forgotten glpost is invisible until the books do not reconcile.

## Requirements

### Requirement: humaniq contributes the payroll orchestration steps as flow nodes (REQ-PRF-001)

humaniq SHALL contribute four flow node types to OpenRegister's node catalogue, registered
through `RegisterFlowNodesEvent`: `humaniq.payroll-calculate`, `humaniq.payroll-approve`,
`humaniq.payroll-glpost` and `humaniq.payroll-netpay`. Each node SHALL be a thin adapter over
the existing domain service (`PayrollRunService`, ObjectService for the approve write,
`PayrollGLPostService`, `PayrollNetPayService`) and SHALL NOT re-implement any payroll
computation. Registration SHALL happen at boot behind a `class_exists()` guard so an instance
without OpenRegister still boots, and a node that cannot be constructed SHALL be logged and
skipped without costing the other nodes their registration.

#### Scenario: nodes register when OpenRegister is present
@e2e exclude covered by HumaniqFlowNodeListenerTest::testRegistersAllFourNodes (phpunit)

- **GIVEN** OpenRegister is installed and dispatches `RegisterFlowNodesEvent`
- **WHEN** humaniq's listener handles the event
- **THEN** all four `humaniq.payroll-*` node types are registered on the catalogue

#### Scenario: a failing node does not silence its siblings

- **GIVEN** one node class cannot be resolved from the container
- **WHEN** the listener handles the event
- **THEN** the failure is logged and the remaining nodes are still registered

@e2e exclude backend flow-node registration; exercised by unit tests against the vendored engine event stubs, no browser surface

### Requirement: the calculate node drives the existing idempotent run generation (REQ-PRF-002)

`humaniq.payroll-calculate` SHALL call `PayrollRunService::runFor()` with a period resolved
from its config (`{{ }}` templated against the item, defaulting to the current month UTC), an
optional administration id, and `recalculate` defaulting to true. Outcomes `calculated` and
`exists` SHALL be placed on each outgoing item under the `payroll` key; outcomes `failed` and
`refused-not-draft` SHALL throw so the engine's `onError` policy decides. The node SHALL NOT
write any object itself.

#### Scenario: a draft run is calculated and the outcome travels with the item
@e2e exclude covered by PayrollCalculateNodeTest::testConfiguredPeriodAndOutcomePassThrough (runFor once, payroll.status and payroll.runId on the item) (phpunit)

- **GIVEN** a flow item and a period with computable employees
- **WHEN** the calculate node executes
- **THEN** `PayrollRunService::runFor()` is called once and the outgoing item's `payroll` key
  carries the outcome including `runId`

#### Scenario: an already committed run refuses loudly

- **GIVEN** the period's run is already `approved`
- **WHEN** the calculate node executes
- **THEN** it throws instead of returning a success-shaped item

@e2e exclude backend node adapter; behaviour pinned by unit tests over a service double built from the real outcome vocabulary

### Requirement: approval is a recorded human decision and the only new write (REQ-PRF-003)

The shipped flow SHALL place an `openregister.user-task` review step between calculation and
approval, with outcomes `approved` and `rejected` landing under the `review` key.
`humaniq.payroll-approve` SHALL load the run named by its config (default
`{{ payroll.runId }}`), SHALL refuse (throw) when the run's status is not `draft`, and SHALL
write `status: approved` and no other field. On any review outcome other than `approved` the
flow SHALL end with the run still `draft`.

#### Scenario: an approved review commits the run
@e2e exclude covered by PayrollApproveNodeTest::testApprovesDraftRunStatusOnly (status approved, every other field unchanged) (phpunit)

- **GIVEN** a draft run and a review task completed with outcome `approved`
- **WHEN** the approve node executes
- **THEN** the run is saved with `status: approved` and every other field unchanged

#### Scenario: a non-draft run cannot be approved twice

- **GIVEN** a run whose status is already `approved` or `posted`
- **WHEN** the approve node executes
- **THEN** it throws and writes nothing

@e2e exclude backend node adapter over ObjectService; pinned by unit tests against the ObjectService stub signatures

### Requirement: the downstream commit steps reuse the shillinq handoff services unchanged (REQ-PRF-004)

`humaniq.payroll-glpost` SHALL call `PayrollGLPostService::postRun()` and
`humaniq.payroll-netpay` SHALL call `PayrollNetPayService::processRun()` on the run named by
their config. The services' duck-typed shillinq degradation (`skipped-no-shillinq`) and their
idempotency outcomes SHALL pass through as item data under `glpost` / `netpay`; only the
services' `failed` outcome SHALL throw.

#### Scenario: absent shillinq degrades without failing the flow

- **GIVEN** shillinq is not installed
- **WHEN** the glpost node executes on an approved run
- **THEN** the item carries the `skipped-no-shillinq` outcome and the flow continues

@e2e exclude backend node adapters; outcome routing pinned by unit tests

### Requirement: the Loonrun flow ships declaratively and arrives inert (REQ-PRF-005)

humaniq SHALL declare one flow named `Loonrun` in `x-openregister-flows` on the `PayrollRun`
schema: manual trigger, calculate, the review user task, an `openregister.switch` gate whose
`approved` exit is conditioned on `json.review.outcome` with an unconditioned else, then approve,
glpost, netpay and end nodes. Every declared `humaniq.*` node type SHALL be a type the
listener registers, every edge endpoint SHALL resolve to a declared node, every `fromExit`
SHALL name a declared exit on its source node, and the conditioned gate SHALL carry an
unconditioned else. The declaration SHALL NOT set an owner, an enabled state or a schedule
trigger.

#### Scenario: the declaration and the code cannot drift apart

- **GIVEN** the shipped register fragment and the listener's node list
- **WHEN** the declaration test runs
- **THEN** it fails on any `humaniq.*` type the listener does not register, any dangling edge
  endpoint, any `fromExit` naming an undeclared exit, and any conditioned node without an else

@e2e exclude declarative register fragment; structural pinning is a unit-level concern (the dossiq CaseFlowDeclarationTest precedent)

### Requirement: contributed nodes rely on the dispatcher's runAs scoping (REQ-PRF-006)

The humaniq flow nodes SHALL NOT resolve or impersonate an acting identity themselves: no
`runAs()` calls, no `IFlowSelfScopedNode` declaration, no app-local scope wrapper. The engine's
`RegistryStepDispatcher` applies `FlowRunAsScope` to every contributed node.

#### Scenario: no self-scoping ships

- **GIVEN** the four node classes
- **WHEN** they are inspected
- **THEN** none references `runAs`, `runAsSystem` or `IFlowSelfScopedNode`

@e2e exclude structural constraint on backend classes; asserted by a unit test scanning the node sources

### Requirement: gate conditions read a user task's outcome under the item's record (REQ-PRF-007)

`UserTaskNode::placeOutcome()` writes the outcome bag INTO the item's record — under
`json.<outcomeKey>` — and the engine's `FlowExpression::dataFor()` hands a condition the record
under the `json` key of its data document. A condition reading `{"var": "review.outcome"}`
therefore resolves to null, null is false, and every approval takes the rejected exit — the
exact defect the v1 declaration shipped (rig-reproduced twice: approve → end-rejected on v1,
approve → glpost → netpay → end on the corrected v2). Every shipped gate condition that
references a user task's outcome SHALL read it through the `json.`-prefixed keypath, and the
declaration test SHALL evaluate the shipped condition against an engine-shaped item — outcome
bag under `json.<outcomeKey>`, modelled from OpenRegister's `UserTaskNode` and
`FlowTaskBridge::outcomeBagFor()` — so a keypath regression fails as a routing assertion, not
as a string comparison that rots.

Instances that imported the v1 declaration keep the broken graph in their PUBLISHED flow
version: a schema re-import updates the flow's editable head in place but never republishes.
humaniq SHALL therefore ship an idempotent repair step that finds the shipped flow by its
import identity — (`app`, `name`, trigger schema), the `SchemaFlowImportListener` upsert key —
and republishes the corrected head, ONLY when the published graph still equals the v1
declaration (gate keypath defect included). A published graph that differs was modified or
republished by a person; the step SHALL leave it alone and say so, and it SHALL also leave a
flow with an open draft head alone rather than publishing somebody's unfinished edit.

#### Scenario: an approved review takes the approved exit

- **GIVEN** the shipped gate condition and an item shaped as the engine hands it to the gate
  (outcome bag under `json.review`)
- **WHEN** the condition is evaluated with `outcome: "approved"`, with `outcome: "rejected"`,
  and against an item that never met the user task
- **THEN** only the approved outcome satisfies the condition

@e2e exclude condition-evaluation pin against the engine's documented data-document shape; unit-level (the REQ-PRF-005 precedent), rig-verified end to end on HQ#291

#### Scenario: the published v1 graph is republished, a modified one is left alone

- **GIVEN** an instance whose Loonrun flow was imported from the v1 declaration
- **WHEN** the repair step runs
- **THEN** an unmodified published v1 graph is republished with the corrected gate keypath,
  a modified published graph is reported and left untouched, and a second run changes nothing

@e2e exclude repair step over OpenRegister's flow store; exercised against the pure graph helpers in unit tests, needs an OR instance for the store round trip

#### Scenario: no user-task outcome is read beside the record

- **GIVEN** every condition in the shipped declaration
- **WHEN** the declaration test collects their `var` keypaths
- **THEN** every keypath referencing a user task's `outcomeKey` starts with `json.`, and at
  least one condition reads an outcome at all, so the guard cannot pass vacuously

@e2e exclude structural pin on the shipped register fragment; unit-level (the REQ-PRF-005 precedent)
