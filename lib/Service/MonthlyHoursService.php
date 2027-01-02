<?php

/**
 * Monthly Hours Service
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads what {@see MonthlyHoursBalance} needs for one employee and year. The
 * employee is resolved as the caller first: one the caller may not read answers
 * null, so the employee, their manager, deputy and HR see the figures and nobody
 * else does. Once that check has passed the bookings and leave are read as the
 * system, because the register's TimeEntry and LeaveRequest read rules do not
 * name a manager or deputy.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;
use OCA\Humaniq\Kernel\Contracts\LeaveCostServiceInterface;

/**
 * Composes the monthly hours of one employee for one year.
 *
 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
 */
class MonthlyHoursService {

	/**
	 * Time entries that never count as worked hours: an entry the manager rejected, and
	 * the absence lines, which are costed from the leave and sickness records instead.
	 *
	 * @var list<string>
	 */
	private const NOT_WORKED_ACTIVITIES = [TimesheetWeekService::ACTIVITY_LEAVE, TimesheetWeekService::ACTIVITY_SICKNESS];

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface      $gateway  Reads the records.
	 * @param RbacObjectReader          $rbac     Reads as the caller.
	 * @param WorkingCalendarReader     $calendar openregister's working calendar.
	 * @param LeaveCostServiceInterface $leave    Costs a leave request per day.
	 * @param MonthlyHoursBalance       $balance  The calculation.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly RbacObjectReader $rbac,
		private readonly WorkingCalendarReader $calendar,
		private readonly LeaveCostServiceInterface $leave,
		private readonly MonthlyHoursBalance $balance,
	) {
	}//end __construct()

	/**
	 * The year of one employee, or null when the caller may not read the employee.
	 *
	 * @param string $employeeId The employee.
	 * @param int    $year       The year.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
	 */
	public function forYear(string $employeeId, int $year): ?array {
		if ($this->rbac->findOrNull(id: $employeeId, schema: 'Employee') === null) {
			return null;
		}

		$input = new MonthlyHoursInput(
			time: $this->workingTime(employeeId: $employeeId, year: $year),
			year: $year,
			bookedByDay: $this->bookedByDay(employeeId: $employeeId, year: $year),
			leaveByDay: $this->leaveByDay(employeeId: $employeeId, year: $year),
			lastMonth: self::lastMonthOf(year: $year),
		);

		return array_merge(['employeeId' => $employeeId], $this->balance->forYear(request: $input));
	}//end forYear()

	/**
	 * The last month that counts: all twelve for a past year, up to the current month for this year, none for a future one.
	 *
	 * @param int $year The year.
	 *
	 * @return int
	 */
	private static function lastMonthOf(int $year): int {
		$now = new DateTimeImmutable();
		if ($year === (int)$now->format('Y')) {
			return (int)$now->format('n');
		}

		return ($year < (int)$now->format('Y')) ? 12 : 0;
	}//end lastMonthOf()

	/**
	 * The employee's patterns and non-working times, with the calendar's non-working dates of the year.
	 *
	 * @param string $employeeId The employee.
	 * @param int    $year       The year.
	 *
	 * @return EmployeeWorkingTime
	 */
	private function workingTime(string $employeeId, int $year): EmployeeWorkingTime {
		$dates = $this->calendar->nonWorkingDates(
			new DateTimeImmutable(sprintf('%04d-01-01', $year)),
			new DateTimeImmutable(sprintf('%04d-12-31', $year)),
		)['dates'];

		return new EmployeeWorkingTime(
			employeeId: $employeeId,
			sources: new WorkingTimeSources(
				workingPatterns: $this->gateway->findFiltered('WorkingPattern', ['employeeId' => $employeeId]),
				nonWorkingTimes: $this->gateway->findFiltered('NonWorkingTime', ['employeeId' => $employeeId]),
				nonWorkingDates: $dates,
			),
		);
	}//end workingTime()

	/**
	 * The booked hours of the year by ISO date.
	 *
	 * @param string $employeeId The employee.
	 * @param int    $year       The year.
	 *
	 * @return array<string, float>
	 */
	private function bookedByDay(string $employeeId, int $year): array {
		$entries = array_filter(
			$this->gateway->findFiltered('TimeEntry', ['employeeId' => $employeeId]),
			static fn (array $entry): bool => self::isWorked(entry: $entry) === true,
		);

		return $this->sumByDay(rows: array_map(static fn (array $entry): array => [(string)($entry['date'] ?? ''), (float)($entry['hours'] ?? 0)], $entries), year: $year);
	}//end bookedByDay()

	/**
	 * The approved leave hours of the year by ISO date.
	 *
	 * @param string $employeeId The employee.
	 * @param int    $year       The year.
	 *
	 * @return array<string, float>
	 */
	private function leaveByDay(string $employeeId, int $year): array {
		$rows = [];
		foreach ($this->gateway->findFiltered('LeaveRequest', ['employeeId' => $employeeId, 'status' => 'approved']) as $request) {
			foreach ($this->leave->costOf($request)['days'] as $costed) {
				$rows[] = [(string)$costed['date'], (float)$costed['hours']];
			}
		}

		return $this->sumByDay(rows: $rows, year: $year);
	}//end leaveByDay()

	/**
	 * Hours per ISO date, for the dates inside the year.
	 *
	 * @param list<array{0: string, 1: float}> $rows Date and hours.
	 * @param int                              $year The year.
	 *
	 * @return array<string, float>
	 */
	private function sumByDay(array $rows, int $year): array {
		$byDay = [];
		foreach ($rows as [$date, $hours]) {
			$day = self::dayIn(date: $date, year: $year);
			if ($day !== null) {
				$byDay[$day] = (($byDay[$day] ?? 0.0) + $hours);
			}
		}

		return $byDay;
	}//end sumByDay()

	/**
	 * The ISO date of a date inside the year, or null outside it.
	 *
	 * @param string $date The date, Y-m-d or a timestamp.
	 * @param int    $year The year asked for.
	 *
	 * @return string|null
	 */
	private static function dayIn(string $date, int $year): ?string {
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $parts) !== 1 || (int)$parts[1] !== $year) {
			return null;
		}

		return $parts[1].'-'.$parts[2].'-'.$parts[3];
	}//end dayIn()

	/**
	 * Whether a time entry counts as worked hours.
	 *
	 * @param array<string, mixed> $entry The TimeEntry.
	 *
	 * @return bool
	 */
	private static function isWorked(array $entry): bool {
		return ($entry['approvalState'] ?? '') !== 'rejected'
			&& ($entry['sourceStatus'] ?? 'active') !== 'removed-in-tempo'
			&& in_array(($entry['activityCode'] ?? ''), self::NOT_WORKED_ACTIVITIES, true) === false;
	}//end isWorked()
}//end class
