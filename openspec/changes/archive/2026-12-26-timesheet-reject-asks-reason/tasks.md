# Tasks: timesheet-reject-asks-reason

- [x] 1.1 Timesheet `reject` transition declares `rejectionReason` as a required input
- [x] 1.2 `TimesheetDetail` Reject action declares the input, so the page prompts for it
- [x] 2.1 e2e `timesheet-approval-lifecycle.spec.ts`: Reject opens the reason dialog, the reason is stored, Submit again clears it (mutation-checked: without the manifest input the test fails)
- [x] 2.2 Live check on Nextcloud 35: a reject without a reason is refused, with a reason it is stored and the employee reads it
