<?php

/**
 * AbsenceWindow: an employee's working time over a range of days.
 *
 * @category Tests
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
use Error;
use OCA\Humaniq\Service\AbsenceWindow;
use OCA\Humaniq\Service\EmployeeWorkingTime;
use OCA\Humaniq\Service\WorkingTimeSources;
use PHPUnit\Framework\TestCase;

/**
 * A window keeps the employee's working time, the day range and the
 * contracted hours per day it was built with, and cannot be changed.
 *
 * @spec openspec/specs/time-activities/spec.md#requirement-leave-and-sickness-shall-show-on-the-weekly-timesheet-from-their-own-records-req-tac-002
 */
class AbsenceWindowTest extends TestCase {

	/**
	 * The working time, range and contracted hours come back as given.
	 *
	 * @return void
	 */
	public function testKeepsWhatItIsBuiltWith(): void {
		$time = new EmployeeWorkingTime(employeeId: 'emp-1', sources: new WorkingTimeSources());
		$first = new DateTimeImmutable('2026-05-04');
		$last = new DateTimeImmutable('2026-05-08');
		$contract = ['2026-05-04' => 8.0, '2026-05-05' => 4.5];

		$window = new AbsenceWindow(time: $time, range: [$first, $last], contract: $contract);

		self::assertSame($time, $window->time);
		self::assertSame('emp-1', $window->time->employeeId);
		self::assertSame($first, $window->range[0]);
		self::assertSame($last, $window->range[1]);
		self::assertSame(4.5, $window->contract['2026-05-05']);
	}//end testKeepsWhatItIsBuiltWith()

	/**
	 * The contracted hours are read-only once the window exists.
	 *
	 * @return void
	 */
	public function testIsReadOnly(): void {
		$window = new AbsenceWindow(
			time: new EmployeeWorkingTime(employeeId: 'emp-1', sources: new WorkingTimeSources()),
			range: [new DateTimeImmutable('2026-05-04'), new DateTimeImmutable('2026-05-04')],
			contract: [],
		);

		$this->expectException(Error::class);
		$window->contract = ['2026-05-04' => 8.0];
	}//end testIsReadOnly()
}//end class
