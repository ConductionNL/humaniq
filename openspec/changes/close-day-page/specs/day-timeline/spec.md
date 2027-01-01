# Day timeline: close the day

## ADDED Requirements

### Requirement: The close-day page SHALL show the day's proposal per object (REQ-DTL-CD-001)

The close-day page SHALL show one row per object the caller's day timeline proposes time for, with its title, its app, its blocks, the proposed minutes, the minutes already booked on it that day and the remainder, plus the total of the day. Each row SHALL link to its object in its own app.

#### Scenario: the page shows today's proposal
@e2e exclude the rows, their titles, apps and minutes and the day totals are asserted at the endpoint by `tests/Unit/Controller/CloseDayControllerTest.php` (testRowsAreTheCallersOwnProposalLessBooked) and `tests/Unit/Service/DayTimeline/CloseDayProposalTest.php`; the page itself is a decision-list widget over that endpoint and has no browser test yet

- GIVEN an employee whose timeline for today proposes 45 min on case A, 45 min on lead B and 50 min on meeting M
- WHEN they open `/apps/humaniq/mijn/dag-afsluiten`
- THEN they see one row per object with its title, its app, its blocks and the proposed time, and the total for the day

#### Scenario: each row links to its object
@e2e exclude not built yet: the page's decision-list rows declare no link to the object, so there is nothing to run; this stays open in ConductionNL/humaniq#2030

- GIVEN a row for case A
- WHEN the employee opens the row's link
- THEN case A opens in its own app, where notes on it are written

#### Scenario: another day
@e2e exclude the day picker is the library's decision-list `dateParam` (nextcloud-vue#3826, with its own jest tests for the picked day and the route query); `tests/js/closeDayPage.test.mjs` asserts the page sends the day as `?date=`, and `tests/Unit/Controller/CloseDayControllerTest.php` (testRowsAreTheCallersOwnProposalLessBooked) asserts the endpoint answers for that day on the same terms. A Playwright check needs the day timeline switched on, which the test instance cannot do without OpenRegister's feature toggles

- GIVEN the employee did not close yesterday
- WHEN they choose yesterday's date
- THEN they get yesterday's proposal on the same terms

### Requirement: Hours already booked SHALL NOT be proposed twice (REQ-DTL-CD-002)

Time entries of the caller on that day whose `domainObjectType` and `domainObjectRef` name a row's register object SHALL be subtracted from that row's proposal; the row SHALL show the booked minutes and propose only the remainder, never less than zero. A row with nothing left to propose SHALL be left out of the rows, and its booked minutes SHALL still count in the day's booked total.

#### Scenario: hours already booked are not proposed twice
@e2e exclude covered by `tests/Unit/Service/DayTimeline/CloseDayProposalTest.php` (testBookedTimeIsShownAndOnlyTheRestProposed, testMoreBookedThanProposedLeavesNothingToPropose, testAFullyBookedDayHasNoRows) and `tests/Unit/Controller/CloseDayControllerTest.php` (testRowsAreTheCallersOwnProposalLessBooked)

- GIVEN the employee already booked 30 min on case A today
- WHEN the page loads
- THEN the row for A shows the 30 min booked and proposes only the rest

#### Scenario: a row booked in full is left out
@e2e exclude covered by `tests/Unit/Service/DayTimeline/CloseDayProposalTest.php` (testMoreBookedThanProposedLeavesNothingToPropose, testAFullyBookedDayHasNoRows)

- GIVEN the employee already booked all 45 min of lead B today
- WHEN the page loads
- THEN lead B has no row, and the 45 min still count in the day's booked total

### Requirement: Only a confirmed row SHALL be booked (REQ-DTL-CD-003)

Confirming a row, as proposed or with changed minutes or activity, SHALL book one TimeEntry on that object through the hours leaf and its validation. A row that is not confirmed SHALL book nothing. A discarded row SHALL be hidden for that user and day and book nothing.

#### Scenario: confirm a row
@e2e exclude covered by `tests/Unit/Controller/CloseDayControllerTest.php` (testBookingSavesOneEntryOnTheRowsObject, testBookingAsProposedBooksTheRemainder, testRefusedAndFailedBookings)

- GIVEN a proposed row
- WHEN the employee confirms it, as proposed or after changing the minutes or the activity
- THEN one TimeEntry is booked on that object through Humaniq's hours leaf, and the row shows as booked after a reload

#### Scenario: two quick answers on one row do not book it twice
@e2e exclude covered by `tests/Unit/Service/DayTimeline/CloseDayConcurrentBookingTest.php` (testSecondBookingOfTheWholeRowIsRefused, testBookingThatFitsWhatIsLeftIsBooked, testRowHeldByAnotherBookingIsNotBooked)

- GIVEN a register row of 60 proposed minutes and a first answer that books all of them
- WHEN a second answer on the same row books 60 minutes
- THEN nothing is saved and the answer says how many minutes of the row are left

#### Scenario: nothing is booked without confirming
@e2e exclude covered by `tests/Unit/Controller/CloseDayControllerTest.php` (testInvalidAnswersBookNothing, testDiscardAnswerHidesTheRow): reading the rows and every refused or discarded answer leave no save

- GIVEN proposed rows the employee did not confirm
- WHEN they leave the page or the day ends
- THEN no TimeEntry exists for those rows

#### Scenario: discard a row
@e2e exclude covered by `tests/Unit/Controller/CloseDayControllerTest.php` (testDiscardHidesTheRowForThatDayOnly, testDiscardAnswerHidesTheRow)

- GIVEN a proposed row the employee does not want to book
- WHEN they discard it
- THEN it is hidden for that day and books nothing

### Requirement: The close-day page SHALL show only the caller's own day (REQ-DTL-CD-004)

The close-day endpoints SHALL take no user parameter and have no admin path: they read, book and discard only for the signed-in caller.

#### Scenario: only my own day
@e2e exclude covered by `tests/Unit/Controller/CloseDayControllerTest.php` (testNoEndpointTakesAUser, testAnotherUsersDiscardDoesNotTouchTheCaller, testNoCallerIsRefused)

- GIVEN any user other than the employee, a manager or an administrator included
- WHEN they open the page or call its endpoints
- THEN they see only their own day; there is no way to open someone else's
