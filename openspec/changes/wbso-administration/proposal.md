# Proposal: wbso-administration

## Why
Ruben decided on 27 Dec 2026 that the WBSO administration lives with the hours in
humaniq, and shillinq only books the deduction (shillinq#4611, re-homed as
humaniq#1907). Humaniq already tags an hour as WBSO (REQ-TEC-019), but nothing
holds the hours statement of an S&O project, sends the mededeling to RvO, or
compares the afdracht humaniq projects with the amount RvO confirms. Shillinq's
spec described all of this, and no code did it.

## What changes
- New `HoursStatement` schema (`lib/Settings/register.d/hr-wbso.json`): the WBSO
  hours of one S&O project in one quarter, the projected afdracht, the RvO
  amount and the mededeling outcome. Its lifecycle is draft, approved, closed:
  only an approved statement can be closed or sent.
- A declared flow, "WBSO mededeling versturen", sends the mededeling of an
  approved statement through an openconnector source (`rvo`) when the operator
  asks for it, and records RvO's reference and amount, or the reason it failed.
  It arrives disabled, like every shipped flow.
- Manifest pages under Leave & absence (Uren): the hours statements list and detail, with the
  projected and RvO amounts side by side and a reconciliation warning when they
  differ (board humaniq/HuWbsoAdministration, design-system#1609).
- A `wbso` feature toggle, default off, that hides the WBSO menu entries.

## Impact
New schema and flow, no change to existing schemas. Names are English: the old
spec's `SoUrenStaat`, `goedgekeurd` and `afgesloten` become `HoursStatement`,
`approved` and `closed`; Dutch stays in labels. Shillinq's
`bookkeeping-wbso-sno-administratie` spec keeps only the deduction booking once
this lands.
