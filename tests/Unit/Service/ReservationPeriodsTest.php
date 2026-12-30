<?php

/**
 * ReservationPeriods unit tests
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
 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ReservationPayoutService;
use OCA\Humaniq\Service\ReservationPeriods;
use PHPUnit\Framework\TestCase;

/**
 * The period arithmetic behind reservation payouts.
 */
class ReservationPeriodsTest extends TestCase {

	/**
	 * An employee leaves in a period when the end date falls in that month.
	 *
	 * @return void
	 */
	public function testLeavesIn(): void {
		$this->assertTrue(ReservationPeriods::leavesIn(['endDate' => '2026-05-31'], '2026-05'));
		$this->assertFalse(ReservationPeriods::leavesIn(['endDate' => '2026-06-01'], '2026-05'));
		$this->assertFalse(ReservationPeriods::leavesIn([], '2026-05'));
	}//end testLeavesIn()

	/**
	 * The basis starts the month after the latest payout of the same kind.
	 *
	 * @return void
	 */
	public function testAfterLastPayout(): void {
		$payouts = [
			['kind' => 'vakantiegeld', 'basisTo' => '2025-05-31'],
			['kind' => 'vakantiegeld', 'basisTo' => '2025-12-31'],
			['kind' => 'vakantiegeld', 'basisTo' => '2025-08-31'],
			['kind' => 'eindejaarsuitkering', 'basisTo' => '2026-03-31'],
		];

		$this->assertSame('2026-01', ReservationPeriods::afterLastPayout('vakantiegeld', $payouts));
		$this->assertSame('2026-04', ReservationPeriods::afterLastPayout('eindejaarsuitkering', $payouts));
		$this->assertSame('', ReservationPeriods::afterLastPayout('ikb', $payouts));
		$this->assertSame('', ReservationPeriods::afterLastPayout('vakantiegeld', []));
	}//end testAfterLastPayout()

	/**
	 * Later picks the later of two periods; previous steps back one month across a year.
	 *
	 * @return void
	 */
	public function testLaterAndPrevious(): void {
		$this->assertSame('2026-03', ReservationPeriods::later('2026-03', '2026-02'));
		$this->assertSame('2026-03', ReservationPeriods::later('2026-02', '2026-03'));
		$this->assertSame('2026-02', ReservationPeriods::later('', '2026-02'));
		$this->assertSame('2025-12', ReservationPeriods::previous('2026-01'));
		$this->assertSame('2026-02', ReservationPeriods::previous('2026-03'));
	}//end testLaterAndPrevious()

	/**
	 * A month outside one to twelve, or not numeric, falls back to the default.
	 *
	 * @return void
	 */
	public function testMonth(): void {
		$this->assertSame(6, ReservationPeriods::month('6', 5));
		$this->assertSame(12, ReservationPeriods::month(12, 5));
		$this->assertSame(5, ReservationPeriods::month(13, 5));
		$this->assertSame(5, ReservationPeriods::month(0, 5));
		$this->assertSame(5, ReservationPeriods::month('may', 5));
		$this->assertSame(5, ReservationPeriods::month(null, 5));
	}//end testMonth()

	/**
	 * The scheduled end is the payout month of the year, or the leaving period.
	 *
	 * @return void
	 */
	public function testScheduledEnd(): void {
		$this->assertSame('2026-05', ReservationPeriods::scheduledEnd('2026-02', 5, false));
		$this->assertSame('2026-02', ReservationPeriods::scheduledEnd('2026-02', 5, true));
		$this->assertSame('2026-05', ReservationPeriods::scheduledEnd('2026-05', 5, true));
	}//end testScheduledEnd()

	/**
	 * The administration's own row overrides the default schedule; other rows do not.
	 *
	 * @return void
	 */
	public function testSchedule(): void {
		$rows = [
			['administrationId' => 'other', 'holidayAllowanceMonth' => 7],
			[
				'administrationId'       => 'adm-1',
				'holidayAllowancePayout' => 'per-period',
				'holidayAllowanceMonth'  => '6',
				'endOfYearMonth'         => 14,
				'ikbPayOutRemainder'     => true,
			],
		];

		$this->assertSame(
			['holidayAllowancePayout' => 'per-period', 'holidayAllowanceMonth' => 6, 'endOfYearMonth' => 12, 'ikbPayOutRemainder' => true],
			ReservationPeriods::schedule($rows, 'adm-1')
		);
		$this->assertSame(
			['holidayAllowancePayout' => 'yearly', 'holidayAllowanceMonth' => 5, 'endOfYearMonth' => 12, 'ikbPayOutRemainder' => false],
			ReservationPeriods::schedule($rows, 'adm-2')
		);
		// An unknown payout mode falls back to yearly.
		$this->assertSame(
			'yearly',
			ReservationPeriods::schedule([['administrationId' => 'adm-1', 'holidayAllowancePayout' => 'weekly']], 'adm-1')['holidayAllowancePayout']
		);
	}//end testSchedule()

	/**
	 * The end-of-year payment uses its own month; every other kind the holiday allowance month.
	 *
	 * @return void
	 */
	public function testPayoutMonth(): void {
		$schedule = ['holidayAllowanceMonth' => 5, 'endOfYearMonth' => 11];

		$this->assertSame(11, ReservationPeriods::payoutMonth(ReservationPayoutService::KIND_END_OF_YEAR, $schedule));
		$this->assertSame(5, ReservationPeriods::payoutMonth('vakantiegeld', $schedule));
	}//end testPayoutMonth()

	/**
	 * A payout key joins employee, kind, reason and spend request.
	 *
	 * @return void
	 */
	public function testPayoutKey(): void {
		$this->assertSame(
			'emp-1|ikb|leaving|req-9',
			ReservationPeriods::payoutKey(['employeeId' => 'emp-1', 'kind' => 'ikb', 'reason' => 'leaving', 'ikbSpendRequestId' => 'req-9'])
		);
		$this->assertSame('emp-1|ikb||', ReservationPeriods::payoutKey(['employeeId' => 'emp-1', 'kind' => 'ikb']));
	}//end testPayoutKey()
}//end class
