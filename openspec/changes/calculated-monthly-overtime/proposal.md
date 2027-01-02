## Why
Overtime is ticked by hand. The monthly norm, the worked hours and the overtime follow from the contract and the bookings, so they are calculated, and payroll pays the calculated overtime (decision of 1 January 2027).

## What changes
- `MonthlyHoursBalance` works out, per month, the norm from the working pattern (`WorkingHoursService`), the worked hours, the hours credited (approved leave and public holidays on a working day) and the overtime, and for a year the running balance and the total.
- A later step in this change adds the endpoint `GET /api/hours/monthly?employee=&year=` (readable by the employee, their manager and HR) and replaces the overtime tick box.

Story: ConductionNL/humaniq#2279.
