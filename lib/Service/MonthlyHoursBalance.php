<?php

/**
 * Monthly Hours Balance
 *
 * Works out the monthly norm, the hours worked and the overtime of one
 * employee from their contract, so overtime is calculated and not ticked.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;

/**
 * Pure calculator: the caller supplies the booked and leave hours per day, the
 * contract comes from {@see WorkingHoursService}, and nothing is read here.
 *
 * The norm is what the working pattern asks for in the month, public holidays
 * included. A public holiday on a working day and approved leave count as
 * worked, so a month with leave or a holiday is not short. Leave on a day
 * never credits more than that day's contracted hours (a holiday is credited
 * once, not twice).
 *
 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
 */
class MonthlyHoursBalance {

	/**
	 * @param WorkingHoursService $workingHours The one answer to the contracted hours of a day.
	 */
	public function __construct(
		private readonly WorkingHoursService $workingHours,
	) {

	}//end __construct()

	/**
	 * The balance of one month.
	 *
	 * @param EmployeeWorkingTime  $time        The employee and the records that say when they work.
	 * @param int                  $year        The year.
	 * @param int                  $month       The month, 1 to 12.
	 * @param array<string, float> $bookedByDay Booked hours by ISO date.
	 * @param array<string, float> $leaveByDay  Approved leave hours by ISO date.
	 *
	 * @return array{month: int, norm: float, worked: float, credited: float, overtime: float, shortfall: float, balance: float, patternOnly: bool}
	 *
	 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md#requirement-monthly-norm-worked-hours-and-overtime-are-calculated-from-the-contract
	 */
	public function forMonth(EmployeeWorkingTime $time, int $year, int $month, array $bookedByDay, array $leaveByDay): array {
		$first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
		$last = $first->modify('last day of this month');
		$patternOnlyTime = new EmployeeWorkingTime(
			employeeId: $time->employeeId,
			sources: new WorkingTimeSources(
				workingPatterns: $time->sources->workingPatterns,
				nonWorkingTimes: $time->sources->nonWorkingTimes,
				nonWorkingDates: [],
			),
		);

		$norm = 0.0;
		$credited = 0.0;
		$worked = 0.0;
		for ($day = $first; $day <= $last; $day = $day->modify('+1 day')) {
			$iso = $day->format('Y-m-d');
			$contracted = $this->workingHours->hoursOn(time: $patternOnlyTime, date: $day)['hours'];
			$afterCalendar = $this->workingHours->hoursOn(time: $time, date: $day)['hours'];
			$norm += $contracted;
			$credited += ($contracted - $afterCalendar) + min($afterCalendar, max(0.0, (float)($leaveByDay[$iso] ?? 0.0)));
			$worked += max(0.0, (float)($bookedByDay[$iso] ?? 0.0));
		}

		$difference = ($worked + $credited - $norm);

		return [
			'month' => $month,
			'norm' => round(num: $norm, precision: 4),
			'worked' => round(num: $worked, precision: 4),
			'credited' => round(num: $credited, precision: 4),
			'overtime' => round(num: max(0.0, $difference), precision: 4),
			'shortfall' => round(num: max(0.0, -$difference), precision: 4),
			'balance' => round(num: $difference, precision: 4),
			'patternOnly' => ($time->sources->nonWorkingDates === null),
		];
	}//end forMonth()

	/**
	 * The twelve months of a year with the running balance and the year total.
	 *
	 * @param EmployeeWorkingTime  $time        The employee and the records that say when they work.
	 * @param int                  $year        The year.
	 * @param array<string, float> $bookedByDay Booked hours by ISO date.
	 * @param array<string, float> $leaveByDay  Approved leave hours by ISO date.
	 *
	 * @return array{year: int, months: list<array<string, mixed>>, total: array{norm: float, worked: float, credited: float, overtime: float, shortfall: float, balance: float}}
	 *
	 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md#requirement-monthly-norm-worked-hours-and-overtime-are-calculated-from-the-contract
	 */
	public function forYear(EmployeeWorkingTime $time, int $year, array $bookedByDay, array $leaveByDay): array {
		$months = [];
		$total = ['norm' => 0.0, 'worked' => 0.0, 'credited' => 0.0, 'overtime' => 0.0, 'shortfall' => 0.0, 'balance' => 0.0];
		$running = 0.0;
		for ($month = 1; $month <= 12; $month++) {
			$row = $this->forMonth(time: $time, year: $year, month: $month, bookedByDay: $bookedByDay, leaveByDay: $leaveByDay);
			$running += $row['balance'];
			$row['runningBalance'] = round(num: $running, precision: 4);
			$months[] = $row;
			foreach (array_keys($total) as $key) {
				$total[$key] += $row[$key];
			}
		}

		return [
			'year' => $year,
			'months' => $months,
			'total' => array_map(static fn (float $value): float => round(num: $value, precision: 4), $total),
		];
	}//end forYear()

}//end class
