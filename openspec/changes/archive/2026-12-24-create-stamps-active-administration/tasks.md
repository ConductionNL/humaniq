# Tasks: create-stamps-active-administration

- [x] 1.1 `ActiveAdministrationStampListener` stamps the active administratie on a new scoped record without one
- [x] 1.2 Registered on `ObjectCreatingEvent` in `Application::boot()`
- [x] 2.1 PHPUnit `ActiveAdministrationStampListenerTest` (stamp, own value wins, derived value wins, out of scope, internal and import writes, update, schema read once)
- [x] 2.2 Live check on Nextcloud 35: an employee created through the API with an active administratie gets it; one with its own keeps it; none without a selection
