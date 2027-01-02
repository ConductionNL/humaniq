## MODIFIED Requirements

### Requirement: Mijn pages have English page ids and routes

Every page under the Mijn HR group SHALL have an English page id and an English route, and the Dutch routes SHALL redirect to them.

#### Scenario: Page ids and routes are English
- GIVEN the personal pages under Mijn, for example the timesheets and the close-day page
- WHEN the manifest is loaded
- THEN each page has an English id and route, for example `MyTimesheets` on `/my/timesheets` and `MyCloseDay` on `/my/close-day`

#### Scenario: An old Dutch route redirects
- GIVEN a bookmark or link to `/mijn/uren?timer=start`
- WHEN it is opened
- THEN the router redirects it to `/my/hours?timer=start`

#### Scenario: The Dutch menu keeps its labels
- GIVEN the Dutch locale
- WHEN the Mijn menu is shown
- THEN the labels read in Dutch as before
