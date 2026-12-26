<?php

/**
 * Unit tests for TimesheetStamp.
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

use OCA\Humaniq\Service\TimesheetStamp;
use PHPUnit\Framework\TestCase;

/**
 * The payroll-run stamp a timesheet should carry, and whether it carries it.
 */
class TimesheetStampTest extends TestCase {

	/**
	 * No credit means the stamp is cleared.
	 *
	 * @return void
	 */
	public function testNoCreditClearsTheStamp(): void {
		$stamp = (new TimesheetStamp())->wanted(null, ['run-1', '2026-06']);

		$this->assertSame(['payrollRunId' => null, 'paidInPeriod' => null, 'overtimeCreditHours' => null], $stamp);
	}//end testNoCreditClearsTheStamp()

	/**
	 * A positive credit stamps the run, the period and the hours.
	 *
	 * @return void
	 */
	public function testPositiveCreditStampsTheRun(): void {
		$stamp = (new TimesheetStamp())->wanted(2.5, ['run-1', '2026-06']);

		$this->assertSame(['payrollRunId' => 'run-1', 'paidInPeriod' => '2026-06', 'overtimeCreditHours' => 2.5], $stamp);
	}//end testPositiveCreditStampsTheRun()

	/**
	 * A zero credit still stamps the run but records no hours.
	 *
	 * @return void
	 */
	public function testZeroCreditRecordsNoHours(): void {
		$stamp = (new TimesheetStamp())->wanted(0.0, ['run-1', '2026-06']);

		$this->assertSame('run-1', $stamp['payrollRunId']);
		$this->assertNull($stamp['overtimeCreditHours']);
	}//end testZeroCreditRecordsNoHours()

	/**
	 * A timesheet carries a stamp only when all three fields agree.
	 *
	 * @return void
	 */
	public function testCarriedByComparesAllThreeFields(): void {
		$sut   = new TimesheetStamp();
		$stamp = $sut->wanted(2.5, ['run-1', '2026-06']);

		$this->assertTrue($sut->carriedBy(['payrollRunId' => 'run-1', 'paidInPeriod' => '2026-06', 'overtimeCreditHours' => 2.5], $stamp));
		$this->assertFalse($sut->carriedBy(['payrollRunId' => 'run-2', 'paidInPeriod' => '2026-06', 'overtimeCreditHours' => 2.5], $stamp));
		$this->assertFalse($sut->carriedBy(['payrollRunId' => 'run-1', 'paidInPeriod' => '2026-07', 'overtimeCreditHours' => 2.5], $stamp));
		$this->assertFalse($sut->carriedBy(['payrollRunId' => 'run-1', 'paidInPeriod' => '2026-06', 'overtimeCreditHours' => 1.0], $stamp));
	}//end testCarriedByComparesAllThreeFields()

	/**
	 * A timesheet with no stamp fields carries the cleared stamp.
	 *
	 * @return void
	 */
	public function testAnUnstampedTimesheetCarriesTheClearedStamp(): void {
		$sut = new TimesheetStamp();

		$this->assertTrue($sut->carriedBy([], $sut->wanted(null, ['run-1', '2026-06'])));
	}//end testAnUnstampedTimesheetCarriesTheClearedStamp()
}//end class
