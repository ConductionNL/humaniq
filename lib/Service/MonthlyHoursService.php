<?php

/**
 * Monthly Hours Service
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads what {@see MonthlyHoursBalance} needs for one employee and year, as the
 * caller: the working pattern, the booked hours, the approved leave and the
 * working calendar. An employee the caller may not read answers null, so the
 * employee, their manager and HR see the figures and nobody else does.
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

		$dates = $this->calendar->nonWorkingDates(
			new DateTimeImmutable(sprintf('%04d-01-01', $year)),
			new DateTimeImmutable(sprintf('%04d-12-31', $year)),
		)['dates'];
		$time  = new EmployeeWorkingTime(
			employeeId: $employeeId,
			sources: new WorkingTimeSources(
				workingPatterns: $this->gateway->findFiltered('WorkingPattern', ['employeeId' => $employeeId]),
				nonWorkingTimes: $this->gateway->findFiltered('NonWorkingTime', ['employeeId' => $employeeId]),
				nonWorkingDates: $dates,
			),
		);

		[$booked, $leave] = $this->hoursByDay(employeeId: $employeeId, year: $year);
		$answer           = $this->balance->forYear(time: $time, year: $year, bookedByDay: $booked, leaveByDay: $leave);

		return array_merge(['employeeId' => $employeeId], $answer);
	}//end forYear()

	/**
	 * The booked and the approved leave hours of the year, each by ISO date.
	 *
	 * @param string $employeeId The employee.
	 * @param int    $year       The year.
	 *
	 * @return array{0: array<string, float>, 1: array<string, float>} Booked by day, leave by day.
	 */
	private function hoursByDay(string $employeeId, int $year): array {
		$booked = [];
		$leave  = [];
		foreach ($this->gateway->findFiltered('TimeEntry', ['employeeId' => $employeeId], true) as $entry) {
			$day = self::dayIn(date: (string)($entry['date'] ?? ''), year: $year);
			if ($day !== null && self::isWorked(entry: $entry) === true) {
				$booked[$day] = (($booked[$day] ?? 0.0) + (float)($entry['hours'] ?? 0));
			}
		}

		foreach ($this->gateway->findFiltered('LeaveRequest', ['employeeId' => $employeeId, 'status' => 'approved'], true) as $request) {
			foreach ($this->leave->costOf($request)['days'] as $costed) {
				$day = self::dayIn(date: (string)$costed['date'], year: $year);
				if ($day !== null) {
					$leave[$day] = (($leave[$day] ?? 0.0) + (float)$costed['hours']);
				}
			}
		}

		return [$booked, $leave];
	}//end hoursByDay()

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
