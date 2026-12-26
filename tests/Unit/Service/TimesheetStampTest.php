<?php

/**
 * TimesheetStamp unit tests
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
 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\TimesheetStamp;
use PHPUnit\Framework\TestCase;

/**
 * The stamp that names the run which paid a timesheet.
 */
class TimesheetStampTest extends TestCase {

	/**
	 * A paid timesheet is stamped with the run, its period and the credit paid.
	 *
	 * @return void
	 */
	public function testAPaidTimesheetCarriesTheRunAndTheCredit(): void {
		$stamp = (new TimesheetStamp())->wanted(credit: 2.5, run: ['run-1', '2026-11']);

		self::assertSame(
			expected: ['payrollRunId' => 'run-1', 'paidInPeriod' => '2026-11', 'overtimeCreditHours' => 2.5],
			actual: $stamp
		);
	}//end testAPaidTimesheetCarriesTheRunAndTheCredit()

	/**
	 * A timesheet paid without overtime names the run but carries no credit.
	 *
	 * @return void
	 */
	public function testAZeroCreditIsLeftEmpty(): void {
		$stamp = (new TimesheetStamp())->wanted(credit: 0.0, run: ['run-1', '2026-11']);

		self::assertSame(expected: 'run-1', actual: $stamp['payrollRunId']);
		self::assertSame(expected: '2026-11', actual: $stamp['paidInPeriod']);
		self::assertNull(actual: $stamp['overtimeCreditHours']);
	}//end testAZeroCreditIsLeftEmpty()

	/**
	 * A timesheet the run did not pay has its stamp cleared.
	 *
	 * @return void
	 */
	public function testAnUnpaidTimesheetIsCleared(): void {
		$stamp = (new TimesheetStamp())->wanted(credit: null, run: ['run-1', '2026-11']);

		self::assertSame(
			expected: ['payrollRunId' => null, 'paidInPeriod' => null, 'overtimeCreditHours' => null],
			actual: $stamp
		);
	}//end testAnUnpaidTimesheetIsCleared()

	/**
	 * A timesheet that already carries the stamp needs no write; any difference does.
	 *
	 * @return void
	 */
	public function testCarriedByComparesRunPeriodAndCredit(): void {
		$subject = new TimesheetStamp();
		$stamp   = $subject->wanted(credit: 2.5, run: ['run-1', '2026-11']);

		self::assertTrue(condition: $subject->carriedBy(timesheet: ['id' => 't-1'] + $stamp, stamp: $stamp));
		self::assertFalse(condition: $subject->carriedBy(timesheet: ['payrollRunId' => 'run-2'] + $stamp, stamp: $stamp));
		self::assertFalse(condition: $subject->carriedBy(timesheet: ['paidInPeriod' => '2026-10'] + $stamp, stamp: $stamp));
		self::assertFalse(condition: $subject->carriedBy(timesheet: ['overtimeCreditHours' => 3.0] + $stamp, stamp: $stamp));
	}//end testCarriedByComparesRunPeriodAndCredit()

	/**
	 * An unstamped timesheet carries the cleared stamp, and a credit stored as a
	 * whole number still matches the same credit as a float.
	 *
	 * @return void
	 */
	public function testCarriedByReadsMissingFieldsAsEmpty(): void {
		$subject = new TimesheetStamp();

		self::assertTrue(condition: $subject->carriedBy(timesheet: [], stamp: $subject->wanted(credit: null, run: ['run-1', '2026-11'])));
		self::assertFalse(condition: $subject->carriedBy(timesheet: [], stamp: $subject->wanted(credit: 1.0, run: ['run-1', '2026-11'])));
		self::assertTrue(
			condition: $subject->carriedBy(
				timesheet: ['payrollRunId' => 'run-1', 'paidInPeriod' => '2026-11', 'overtimeCreditHours' => 2],
				stamp: $subject->wanted(credit: 2.0, run: ['run-1', '2026-11'])
			)
		);
	}//end testCarriedByReadsMissingFieldsAsEmpty()

}//end class
