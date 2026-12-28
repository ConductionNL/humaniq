# Proposal: feature-toggle-surface

## Why
Humaniq declares feature toggles (the first is `wbso`, default off, #1907), and
the frontend shows a toggled menu entry only when the toggle is on. Humaniq
serves no initial state `features` and has no settings plane, so a default-off
module can never be switched on in the browser (humaniq#1910).

## What changes
- `FeatureToggleState` (Support) reads the `features` block of the merged
  register configuration, where OpenRegister's settings plane also reads it,
  and asks OpenRegister's `FeatureTogglesInterface::merged()` for the effective
  map, behind `interface_exists()` (ADR-083).
- `PageController::index()` hands that map to the frontend as initial state
  `features`. Without an answer it provides nothing, and the frontend uses each
  toggle's declared default.
- The admin settings offer the toggles through OpenRegister's settings plane,
  as shillinq's `DashboardControllerFactory` does.

## Impact
No schema or route change for the first two parts. Needs an OpenRegister that
publishes `FeatureTogglesInterface`; without it the page behaves as before.
