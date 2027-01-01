# Tasks

- [x] Write the OpenSpec change for this report (proposal, spec delta with these scenarios, tasks)
- [x] Define the template `third-party-payments` in humaniq's register configuration
- [x] Parity test: old third-party payments statement code against the template on a fixture
- [x] Point the screen, route, exports and schedules at the engine: `assemble()` reads the template through `ThirdPartyTemplateRender` and the route answers 503 when the engine cannot render; the screen shows the stored report; exports and schedules are the engine's own for the template
- [ ] Remove the old classes, routes and tests (the per-payee sum is gone; left: name what stays as the IB47 adapter and drop `ThirdPartyReportRun` into it)
- [ ] Feed the adapter from the template's json output
