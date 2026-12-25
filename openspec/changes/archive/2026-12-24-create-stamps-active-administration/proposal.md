# Proposal: create-stamps-active-administration

## Why
Every administration-scoped list filters on the active administratie
(REQ-MULTI-004). A record created from a manifest create dialog arrives without
an `administrationId`, because the dialog has no way to fill it. With an
administratie active, the new record is therefore missing from the very list it
was created from (found by e2e on 21 Dec 2026: "An HR adviser adds an employee"
in employee-and-contract-records). The coordinator chose option (a) on
21 Dec 05:15Z: humaniq stamps the creating user's active administratie on the
server, instead of a new create-prefill primitive in nextcloud-vue.

## What changes
- New `ActiveAdministrationStampListener` on `ObjectCreatingEvent`. For a
  record in humaniq's own register whose schema declares `administrationId`,
  and which arrives without one, it sets the creating user's active
  administratie.
- A value the record carries, or one an earlier listener derived (for example
  from the employee), wins. No selection, no signed-in user, internal writes
  and shipped imports: nothing is stamped. Updates are never stamped.

## Impact
No schema, route or lifecycle change. Scoping stays a convenience, not a
security boundary (REQ-MULTI-007); the active selection itself is
access-guarded (REQ-MULTI-003).
