# Design: wbso-administration

## D1. One schema per project and quarter
An hours statement is the unit RvO works with: a mededeling covers one S&O
project in one period. `HoursStatement` carries `projectId` and `quarter`
(`YYYY-Qn`), the summed WBSO hours, the projected afdracht and the RvO amount.
The project is a plain string, because it lives in another app's register
(ADR-062 rule 7).

## D2. The approval rule is the lifecycle
"Approved before closed" is declared, not coded (ADR-031): the `close`
transition starts only from `approved`, so OpenRegister refuses it from `draft`.
`reopen` takes an approved statement back to draft; `closed` is terminal.

## D3. The upload is a declared flow over openconnector
The operator sets `notificationRequested` on an approved statement. The flow
filters on that, maps the statement with the `humaniq-wbso-notification` mapping,
calls the `rvo` source, and writes `sent` with RvO's reference and amount, or
`failed` with the reason. It clears the request either way, so a retry is a new
request. The flow ships disabled; the source and mapping are integriq
configuration, the same pattern as the vacancy multiposting flow.

## D4. The comparison is shown, not stored
The detail page shows `projectedAmount` and `rvoAmount` next to each other, and
a warning when both are set and differ. No difference field is stored, so the
two amounts stay the only source.
