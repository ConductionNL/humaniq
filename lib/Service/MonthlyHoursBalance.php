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
	 * @param MonthlyHoursInput $request The employee, the year and the hours by day.
	 * @param int               $month   The month, 1 to 12.
	 *
	 * @return array{month: int, norm: float, worked: float, credited: float, overtime: float, shortfall: float, balance: float, patternOnly: bool}
	 *
	 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md#requirement-monthly-norm-worked-hours-and-overtime-are-calculated-from-the-contract
	 */
	public function forMonth(MonthlyHoursInput $request, int $month): array {
		$first  = new DateTimeImmutable(sprintf('%04d-%02d-01', $request->year, $month));
		$totals = ['norm' => 0.0, 'credited' => 0.0, 'worked' => 0.0];
		for ($day = $first; $day->format('Y-m') === $first->format('Y-m'); $day = $day->modify('+1 day')) {
			foreach ($this->figuresOn(request: $request, day: $day) as $key => $hours) {
				$totals[$key] += $hours;
			}
		}

		return $this->monthRow(month: $month, totals: $totals + ['patternOnly' => ($request->time->sources->nonWorkingDates === null)]);
	}//end forMonth()

	/**
	 * A month's row from its summed hours.
	 *
	 * @param int                  $month  The month, 1 to 12.
	 * @param array<string, mixed> $totals The summed norm, credited and worked hours, and whether only the pattern was read.
	 *
	 * @return array{month: int, norm: float, worked: float, credited: float, overtime: float, shortfall: float, balance: float, patternOnly: bool}
	 */
	private function monthRow(int $month, array $totals): array {
		$difference = ($totals['worked'] + $totals['credited'] - $totals['norm']);

		return [
			'month' => $month,
			'norm' => round(num: $totals['norm'], precision: 4),
			'worked' => round(num: $totals['worked'], precision: 4),
			'credited' => round(num: $totals['credited'], precision: 4),
			'overtime' => round(num: max(0.0, $difference), precision: 4),
			'shortfall' => round(num: max(0.0, -$difference), precision: 4),
			'balance' => round(num: $difference, precision: 4),
			'patternOnly' => $totals['patternOnly'],
		];
	}//end monthRow()

	/**
	 * One day's norm, credited hours and worked hours.
	 *
	 * Credited is the contracted hours a public holiday takes out of the day, plus the
	 * day's leave up to what is still contracted after the calendar.
	 *
	 * @param MonthlyHoursInput $request The employee, the year and the hours by day.
	 * @param DateTimeImmutable $day     The day.
	 *
	 * @return array{norm: float, credited: float, worked: float}
	 */
	private function figuresOn(MonthlyHoursInput $request, DateTimeImmutable $day): array {
		$iso           = $day->format('Y-m-d');
		$contracted    = $this->workingHours->hoursOn(time: $request->patternOnly(), date: $day)['hours'];
		$afterCalendar = $this->workingHours->hoursOn(time: $request->time, date: $day)['hours'];
		$leave         = min($afterCalendar, max(0.0, (float)($request->leaveByDay[$iso] ?? 0.0)));

		return [
			'norm' => $contracted,
			'credited' => (($contracted - $afterCalendar) + $leave),
			'worked' => max(0.0, (float)($request->bookedByDay[$iso] ?? 0.0)),
		];
	}//end figuresOn()

	/**
	 * The months of a year up to the last one that counts, with the running balance and the total of those months.
	 *
	 * @param MonthlyHoursInput $request The employee, the year and the hours by day.
	 *
	 * @return array{year: int, months: list<array<string, mixed>>, total: array{norm: float, worked: float, credited: float, overtime: float, shortfall: float, balance: float}}
	 *
	 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md#requirement-monthly-norm-worked-hours-and-overtime-are-calculated-from-the-contract
	 */
	public function forYear(MonthlyHoursInput $request): array {
		$months  = [];
		$running = 0.0;
		for ($month = 1; $month <= $request->lastMonth; $month++) {
			$row     = $this->forMonth(request: $request, month: $month);
			$running += $row['balance'];
			$months[] = array_merge($row, ['runningBalance' => round(num: $running, precision: 4)]);
		}

		$keys  = ['norm', 'worked', 'credited', 'overtime', 'shortfall', 'balance'];
		$total = array_map(static fn (string $key): float => round(num: array_sum(array_column($months, $key)), precision: 4), $keys);

		return ['year' => $request->year, 'months' => $months, 'total' => array_combine($keys, $total)];
	}//end forYear()

}//end class
