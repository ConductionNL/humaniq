<?php

/**
 * Monthly Hours Input
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What {@see MonthlyHoursBalance} works out a year from: the employee and the
 * records that say when they work, the year, and the hours booked and taken as
 * approved leave per day.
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

/**
 * The inputs of one employee's year.
 *
 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
 */
final class MonthlyHoursInput {

	/**
	 * @param EmployeeWorkingTime  $time        The employee and the records that say when they work.
	 * @param int                  $year        The year.
	 * @param array<string, float> $bookedByDay Booked hours by ISO date.
	 * @param array<string, float> $leaveByDay  Approved leave hours by ISO date.
	 * @param int                  $lastMonth   The last month that counts, 12 for a past year.
	 */
	public function __construct(
		public readonly EmployeeWorkingTime $time,
		public readonly int $year,
		public readonly array $bookedByDay,
		public readonly array $leaveByDay,
		public readonly int $lastMonth=12,
	) {

	}//end __construct()

	/**
	 * The same employee with the working calendar left out, so public holidays stay in the norm.
	 *
	 * @return EmployeeWorkingTime
	 *
	 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
	 */
	public function patternOnly(): EmployeeWorkingTime {
		return new EmployeeWorkingTime(
			employeeId: $this->time->employeeId,
			sources: new WorkingTimeSources(
				workingPatterns: $this->time->sources->workingPatterns,
				nonWorkingTimes: $this->time->sources->nonWorkingTimes,
				nonWorkingDates: [],
			),
		);
	}//end patternOnly()
}//end class
