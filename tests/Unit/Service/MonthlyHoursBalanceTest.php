<?php

/**
 * MonthlyHoursBalance tests
 *
 * Pins the monthly norm from the contract, overtime as booked hours above it,
 * leave and a public holiday counting as worked, a part-time pattern, and the
 * year view with a running balance.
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

use OCA\Humaniq\Service\EmployeeWorkingTime;
use OCA\Humaniq\Service\MonthlyHoursBalance;
use OCA\Humaniq\Service\MonthlyHoursInput;
use OCA\Humaniq\Service\WorkingHoursService;
use OCA\Humaniq\Service\WorkingTimeSources;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for MonthlyHoursBalance.
 */
class MonthlyHoursBalanceTest extends TestCase {

	/**
	 * Service under test.
	 *
	 * @var MonthlyHoursBalance
	 */
	private MonthlyHoursBalance $balance;

	/**
	 * Build the service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->balance = new MonthlyHoursBalance(workingHours: new WorkingHoursService());
	}//end setUp()

	/**
	 * An employee with the given hours Monday to Friday, open-ended from 2026.
	 *
	 * @param float|int $perDay Hours on each of Monday to Friday.
	 * @param int       $days   How many of Monday to Friday are worked (from Monday).
	 * @param array<int, string>|null $holidays The non-working dates, or null for an unread calendar.
	 *
	 * @return EmployeeWorkingTime
	 */
	private function employee(float|int $perDay, int $days, ?array $holidays = []): EmployeeWorkingTime {
		$names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
		$pattern = ['employeeId' => 'emp-1', 'validFrom' => '2026-01-01', 'validUntil' => null];
		foreach ($names as $index => $name) {
			$pattern['hours' . $name] = ($index < $days) ? $perDay : 0;
		}

		return new EmployeeWorkingTime(
			employeeId: 'emp-1',
			sources: new WorkingTimeSources(workingPatterns: [$pattern], nonWorkingTimes: [], nonWorkingDates: $holidays),
		);
	}//end employee()

	/**
	 * Booked hours spread over the weekdays of June 2026 (22 working days).
	 *
	 * @param float $total The hours to book in all.
	 *
	 * @return array<string, float>
	 */
	private function booked(float $total): array {
		$days = [];
		for ($day = 1; $day <= 30; $day++) {
			$iso = sprintf('2026-06-%02d', $day);
			if ((int)date('N', strtotime($iso)) <= 5) {
				$days[$iso] = $total / 22;
			}
		}

		return $days;
	}//end booked()

	/**
	 * 40 hours a week over 22 working days is a 176 hour norm, and 190 booked
	 * hours is 14 hours of overtime.
	 *
	 * @return void
	 */
	public function testMonthWithOvertime(): void {
		$result = $this->balance->forMonth(request: new MonthlyHoursInput(time: $this->employee(8, 5), year: 2026, bookedByDay: $this->booked(190.0), leaveByDay: []), month: 6);

		$this->assertSame(176.0, $result['norm']);
		$this->assertSame(190.0, $result['worked']);
		$this->assertSame(14.0, $result['overtime']);
		$this->assertSame(0.0, $result['shortfall']);
	}//end testMonthWithOvertime()

	/**
	 * Fewer hours than the norm is a shortfall, never negative overtime.
	 *
	 * @return void
	 */
	public function testMonthBelowTheNormHasNoOvertime(): void {
		$result = $this->balance->forMonth(request: new MonthlyHoursInput(time: $this->employee(8, 5), year: 2026, bookedByDay: $this->booked(170.0), leaveByDay: []), month: 6);

		$this->assertSame(0.0, $result['overtime']);
		$this->assertSame(6.0, $result['shortfall']);
		$this->assertSame(-6.0, $result['balance']);
	}//end testMonthBelowTheNormHasNoOvertime()

	/**
	 * Two days of approved leave and a public holiday on a working day count
	 * towards the norm: with those 24 hours credited, 152 booked hours meet
	 * the 176 hour norm with nothing over and nothing short.
	 *
	 * @return void
	 */
	public function testLeaveAndPublicHolidayCountAsWorked(): void {
		$time = $this->employee(8, 5, ['2026-06-01']);
		$booked = $this->booked(176.0);
		unset($booked['2026-06-01'], $booked['2026-06-10'], $booked['2026-06-11']);
		$result = $this->balance->forMonth(request: new MonthlyHoursInput(time: $time, year: 2026, bookedByDay: $booked, leaveByDay: ['2026-06-10' => 8.0, '2026-06-11' => 8.0]), month: 6);

		$this->assertSame(176.0, $result['norm']);
		$this->assertSame(152.0, $result['worked']);
		$this->assertSame(24.0, $result['credited']);
		$this->assertSame(0.0, $result['overtime']);
		$this->assertSame(0.0, $result['shortfall']);
	}//end testLeaveAndPublicHolidayCountAsWorked()

	/**
	 * Leave booked on a public holiday is not credited twice.
	 *
	 * @return void
	 */
	public function testLeaveOnAHolidayIsCreditedOnce(): void {
		$result = $this->balance->forMonth(request: new MonthlyHoursInput(time: $this->employee(8, 5, ['2026-06-01']), year: 2026, bookedByDay: [], leaveByDay: ['2026-06-01' => 8.0]), month: 6);

		$this->assertSame(8.0, $result['credited']);
	}//end testLeaveOnAHolidayIsCreditedOnce()

	/**
	 * A four day working pattern gives a shorter norm than five times eight.
	 *
	 * @return void
	 */
	public function testNormFollowsTheWorkingPattern(): void {
		$result = $this->balance->forMonth(request: new MonthlyHoursInput(time: $this->employee(8, 4), year: 2026, bookedByDay: [], leaveByDay: []), month: 6);

		// Counted from the calendar: the Mondays to Thursdays of June 2026, eight hours each.
		$expected = 0.0;
		for ($day = 1; $day <= 30; $day++) {
			$weekday = (int)date('N', strtotime(sprintf('2026-06-%02d', $day)));
			$expected += ($weekday <= 4) ? 8.0 : 0.0;
		}

		$this->assertSame($expected, $result['norm']);
		$this->assertLessThan(176.0, $result['norm']);
	}//end testNormFollowsTheWorkingPattern()

	/**
	 * A calendar that could not be read is said, and credits no holiday.
	 *
	 * @return void
	 */
	public function testAnUnreadCalendarIsReported(): void {
		$result = $this->balance->forMonth(request: new MonthlyHoursInput(time: $this->employee(8, 5, null), year: 2026, bookedByDay: [], leaveByDay: []), month: 6);

		$this->assertTrue($result['patternOnly']);
		$this->assertSame(0.0, $result['credited']);
	}//end testAnUnreadCalendarIsReported()

	/**
	 * The year has twelve months, a running balance and a total equal to the
	 * sum of the months.
	 *
	 * @return void
	 */
	public function testYearHasARunningBalanceAndATotal(): void {
		$booked = $this->booked(190.0);
		$year = $this->balance->forYear(request: new MonthlyHoursInput(time: $this->employee(8, 5), year: 2026, bookedByDay: $booked, leaveByDay: []));

		$this->assertCount(12, $year['months']);
		$june = $year['months'][5];
		$this->assertSame(14.0, $june['overtime']);
		$this->assertSame($year['months'][4]['runningBalance'] + 14.0, $june['runningBalance']);
		$this->assertSame(round(array_sum(array_column($year['months'], 'norm')), 4), $year['total']['norm']);
		$this->assertSame(190.0, $year['total']['worked']);
		$this->assertSame($year['months'][11]['runningBalance'], $year['total']['balance']);
	}//end testYearHasARunningBalanceAndATotal()

}//end class
