<?php

/**
 * Unit tests for WorkingPatternAnswer.
 *
 * The window ends where the pattern in force ends, and only approved leave
 * with real dates is an absence.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\EmployeeWorkingTime;
use OCA\Humaniq\Service\WorkingHoursService;
use OCA\Humaniq\Service\WorkingPatternAnswer;
use OCA\Humaniq\Service\WorkingTimeSources;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Absences inside the pattern's own period, from approved, dated leave.
 */
#[CoversClass(\OCA\Humaniq\Service\WorkingPatternAnswer::class)]
#[UsesClass(\OCA\Humaniq\Service\EmployeeWorkingTime::class)]
#[UsesClass(\OCA\Humaniq\Service\WorkingDay::class)]
#[UsesClass(\OCA\Humaniq\Service\WorkingHoursService::class)]
#[UsesClass(\OCA\Humaniq\Service\WorkingTimeSources::class)]
class WorkingPatternAnswerTest extends TestCase {

	/**
	 * Leave after the pattern ends is no absence, because no pattern schedules
	 * that day; leave that is not approved or has no real start date is
	 * skipped.
	 *
	 * @return void
	 */
	public function testOnlyApprovedDatedLeaveInsideThePatternIsAnAbsence(): void {
		$time = new EmployeeWorkingTime(
			employeeId: 'emp-1',
			sources: new WorkingTimeSources(
				workingPatterns: [[
					'employeeId' => 'emp-1',
					'validFrom' => '2026-01-01',
					'validUntil' => '2026-12-31',
					'hoursMonday' => 8,
					'hoursTuesday' => 8,
					'hoursWednesday' => 8,
					'hoursThursday' => 8,
					'hoursFriday' => 8,
				],
				]
			)
		);
		$leave = [
			['status' => 'approved', 'startDate' => '2026-12-14'],
			['status' => 'approved', 'startDate' => '2027-01-04', 'endDate' => '2027-01-05'],
			['status' => 'submitted', 'startDate' => '2026-12-15', 'endDate' => '2026-12-15'],
			['status' => 'approved', 'startDate' => 'soon', 'endDate' => '2026-12-17'],
			['status' => 'approved', 'startDate' => '2026-12-18', 'endDate' => 'later'],
		];

		$answer = (new WorkingPatternAnswer(new WorkingHoursService()))->answer($time, $leave, new DateTimeImmutable('2026-12-08 15:30:00'));

		$this->assertSame([1, 2, 3, 4, 5], $answer['workingWeekdays']);
		$this->assertSame(8.0, $answer['hoursPerWorkingDay']);
		$this->assertSame([['date' => '2026-12-14', 'name' => 'leave']], $answer['absences']);
	}//end testOnlyApprovedDatedLeaveInsideThePatternIsAnAbsence()

	/**
	 * Uneven days average to four decimals over the working days only; a
	 * pattern without a working day answers zero hours.
	 *
	 * @return void
	 */
	public function testTheHoursPerWorkingDayAverageOverWorkingDaysOnly(): void {
		$pattern = ['employeeId' => 'emp-1', 'validFrom' => '2026-01-01', 'validUntil' => '2026-12-31', 'hoursMonday' => 8, 'hoursTuesday' => 7.5, 'hoursWednesday' => 0, 'hoursThursday' => 7.75];
		$answer  = (new WorkingPatternAnswer(new WorkingHoursService()))->answer(
			new EmployeeWorkingTime(employeeId: 'emp-1', sources: new WorkingTimeSources(workingPatterns: [$pattern])),
			[],
			new DateTimeImmutable('2026-12-08')
		);

		$this->assertSame([1, 2, 4], $answer['workingWeekdays']);
		$this->assertSame(7.75, $answer['hoursPerWorkingDay']);

		$idle   = ['employeeId' => 'emp-1', 'validFrom' => '2026-01-01', 'validUntil' => '2026-12-31', 'hoursMonday' => 0];
		$answer = (new WorkingPatternAnswer(new WorkingHoursService()))->answer(
			new EmployeeWorkingTime(employeeId: 'emp-1', sources: new WorkingTimeSources(workingPatterns: [$idle])),
			[],
			new DateTimeImmutable('2026-12-08')
		);

		$this->assertSame(0.0, $answer['hoursPerWorkingDay']);
	}//end testTheHoursPerWorkingDayAverageOverWorkingDaysOnly()
}//end class
