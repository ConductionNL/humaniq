## ADDED Requirements

### Requirement: Monthly norm, worked hours and overtime are calculated from the contract

The monthly norm SHALL be the contracted hours of the working pattern over the month, the worked hours the booked hours, and the overtime the booked hours plus the credited hours above the norm. Approved leave and a public holiday on a working day SHALL count as worked, never more than the day's contracted hours. The norm SHALL follow the employee's working pattern and not five times eight hours.

#### Scenario: Month with overtime
- **GIVEN** a contract of 40 hours a week and a month with 22 working days
- **AND** 190 booked hours in that month
- **WHEN** the month is calculated
- **THEN** the norm is 176 hours, worked 190 and overtime 14

#### Scenario: Leave and public holidays count as worked
- **GIVEN** a month with 16 hours of approved leave and one public holiday on a working day
- **WHEN** the month is calculated
- **THEN** those hours count towards the norm being met

#### Scenario: Working pattern
- **GIVEN** an employee with a working pattern of four days
- **WHEN** the norm is worked out
- **THEN** it follows the pattern, not five times eight

#### Scenario: Year total
- **GIVEN** twelve months of bookings
- **WHEN** the year is requested
- **THEN** the response has the running balance per month and the year total

### Requirement: Sickness, rights and open months

Sickness lines on a timesheet SHALL NOT count as booked hours and are not credited either, so a sick employee's month shows a shortfall until a follow-up credits sickness. The year SHALL count only the months up to the current one for the current year. The employee, their manager, their deputy and HR SHALL read the figures: the employee is resolved as the caller, and the bookings and leave are read as the system once that check has passed.
