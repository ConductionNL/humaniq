# Proposal: timesheet-reject-asks-reason

## Why
The `reject` transition of a Timesheet was meant to ask the approver for a
reason (humaniq-timesheet-approval, "Rejection reason is captured when the
approver rejects"). The requirement waited on two dependency items: transition
inputs in OpenRegister (D1) and a prompt dialog in nextcloud-vue (D2). Both
have shipped (SideActivity `afwijzen` and CompAdjustment `refuse` use them), but
the Timesheet never declared the input, so Reject on `TimesheetDetail` still
rejected without asking (found by e2e on 21 Dec 2026).

## What changes
- The Timesheet schema's `reject` transition declares `rejectionReason` as a
  required input (`lib/Settings/register.d/hr-timesheet.json`).
- `TimesheetDetail`'s Reject lifecycle action declares the same input, so the
  page asks for the reason before it posts the transition.
- The e2e test of the reject path fills the dialog and reads the stored reason
  back.

## Impact
A reject without a reason is now refused by OpenRegister ("missing required
input field"). `TimesheetProcessStampListener` already accepts
`rejectionReason` on the submitted-to-rejected edge only, so nothing changes
server-side in humaniq.
