# Tasks

- [x] Admin setting "Day timeline" (default off) that gates the service, endpoint and page
- [x] OpenSpec change: day-timeline capability, with the block and division rule and the privacy requirement
- [x] Block builder and division rule as a pure class, with the worked examples as tests
- [ ] OpenRegister audit source (reads and writes of the caller), with an OpenRegister addition if needed (humaniq side done and matched to the contract of openregister PR #21614: entriesOf(user, AuditWindow); waits on that PR merging)
- [x] Files activity source
- [x] Calendar source (organised or accepted, no all-day, no declined or cancelled)
- [x] Optional source seam for integriq code activity
- [x] Caller-only endpoint with route and auth attribute; no user parameter, no admin path
- [ ] Tests (PHPUnit)
