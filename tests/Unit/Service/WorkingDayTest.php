<?php

/**
 * WorkingDay unit tests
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
 *
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\EmployeeWorkingTime;
use OCA\Humaniq\Service\WorkingDay;
use OCA\Humaniq\Service\WorkingTimeSources;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One employee's date: weekday name, ISO date and the working calendar flags.
 */
#[CoversClass(WorkingDay::class)]
#[UsesClass(EmployeeWorkingTime::class)]
#[UsesClass(WorkingTimeSources::class)]
class WorkingDayTest extends TestCase {

	/**
	 * Build a day for an employee whose calendar lists the given non-working dates.
	 *
	 * @param string            $date  The date asked about.
	 * @param array<int,string>|null $dates The non-working dates, or null when the calendar was not read.
	 *
	 * @return WorkingDay
	 */
	private function day(string $date, ?array $dates): WorkingDay {
		$time = new EmployeeWorkingTime(
			employeeId: 'emp-1',
			sources: new WorkingTimeSources(nonWorkingDates: $dates),
		);

		return new WorkingDay($time, new DateTimeImmutable($date));
	}//end day()

	/**
	 * The weekday is the lowercase English name of the date.
	 *
	 * @return void
	 */
	public function testWeekdayIsLowercaseEnglishName(): void {
		$this->assertSame('monday', $this->day('2026-12-28', [])->weekday());
		$this->assertSame('sunday', $this->day('2026-12-27', [])->weekday());
	}//end testWeekdayIsLowercaseEnglishName()

	/**
	 * The ISO date drops the time of day.
	 *
	 * @return void
	 */
	public function testIsoDateDropsTime(): void {
		$this->assertSame('2026-03-05', $this->day('2026-03-05 17:45:00', [])->isoDate());
	}//end testIsoDateDropsTime()

	/**
	 * Pattern-only means the calendar was never read.
	 *
	 * @return void
	 */
	public function testIsPatternOnlyWhenCalendarNotRead(): void {
		$this->assertTrue($this->day('2026-12-25', null)->isPatternOnly());
		$this->assertFalse($this->day('2026-12-25', [])->isPatternOnly());
	}//end testIsPatternOnlyWhenCalendarNotRead()

	/**
	 * A date on the calendar's non-working list is non-working; others are not.
	 *
	 * @return void
	 */
	public function testIsCalendarNonWorkingFollowsTheList(): void {
		$dates = ['2026-12-25', '2026-12-26'];

		$this->assertTrue($this->day('2026-12-25', $dates)->isCalendarNonWorking());
		$this->assertFalse($this->day('2026-12-28', $dates)->isCalendarNonWorking());
	}//end testIsCalendarNonWorkingFollowsTheList()

	/**
	 * Without a calendar no date is reported non-working.
	 *
	 * @return void
	 */
	public function testIsCalendarNonWorkingFalseWithoutCalendar(): void {
		$this->assertFalse($this->day('2026-12-25', null)->isCalendarNonWorking());
	}//end testIsCalendarNonWorkingFalseWithoutCalendar()
}//end class
