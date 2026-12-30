<?php

/**
 * HoursPayRun: the state of paying one employee's hours in a period.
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

use OCA\Humaniq\Service\HoursPayRun;
use PHPUnit\Framework\TestCase;

/**
 * A run starts with no contract, entries or rate and with zero pay, and keeps
 * what the hours pay steps write into it.
 *
 * @spec openspec/specs/time-hours-and-overtime-to-payroll/spec.md#REQ-HTP-001
 */
class HoursPayRunTest extends TestCase {

	/**
	 * A fresh run pays nothing yet, has no rate and has not read the calendar.
	 *
	 * @return void
	 */
	public function testStartsWithZeroPay(): void {
		$run = new HoursPayRun();

		self::assertSame([], $run->contract);
		self::assertSame([], $run->entries);
		self::assertNull($run->nonWorkingDates);
		self::assertNull($run->rate);
		self::assertFalse($run->salaried);
		self::assertSame(0, $run->pay['hourlyCents']);
		self::assertSame(0, $run->pay['overtimeCents']);
		self::assertSame(0.0, $run->pay['hoursPaid']);
		self::assertSame(0.0, $run->pay['overtimeHours']);
		self::assertNull($run->pay['hourlyRate']);
		self::assertFalse($run->pay['surchargeUnresolved']);
		self::assertSame([], $run->pay['timesheetIds']);
		self::assertSame([], $run->pay['timeCredits']);
	}//end testStartsWithZeroPay()

	/**
	 * The contract, entries, calendar, rate and the pay so far stay as written.
	 *
	 * @return void
	 */
	public function testKeepsWhatTheStepsWrite(): void {
		$run = new HoursPayRun();
		$run->contract = ['id' => 'contract-1'];
		$run->entries = [['hours' => 8.0], ['hours' => 4.5]];
		$run->nonWorkingDates = ['2026-12-25', '2026-12-26'];
		$run->rate = 21.5;
		$run->salaried = true;
		$run->pay['hourlyCents'] = 27950;
		$run->pay['hoursPaid'] = 12.5;
		$run->pay['timesheetIds'][] = 'ts-1';
		$run->pay['timeCredits'][] = ['timesheetId' => 'ts-1', 'hours' => 1.5];

		self::assertSame('contract-1', $run->contract['id']);
		self::assertSame([8.0, 4.5], array_column($run->entries, 'hours'));
		self::assertSame(['2026-12-25', '2026-12-26'], $run->nonWorkingDates);
		self::assertSame(21.5, $run->rate);
		self::assertTrue($run->salaried);
		self::assertSame(27950, $run->pay['hourlyCents']);
		self::assertSame(12.5, $run->pay['hoursPaid']);
		self::assertSame(['ts-1'], $run->pay['timesheetIds']);
		self::assertSame(1.5, $run->pay['timeCredits'][0]['hours']);
	}//end testKeepsWhatTheStepsWrite()

	/**
	 * Two runs do not share their pay.
	 *
	 * @return void
	 */
	public function testRunsDoNotSharePay(): void {
		$first = new HoursPayRun();
		$second = new HoursPayRun();
		$first->pay['overtimeCents'] = 500;
		$first->pay['timesheetIds'][] = 'ts-9';

		self::assertSame(0, $second->pay['overtimeCents']);
		self::assertSame([], $second->pay['timesheetIds']);
	}//end testRunsDoNotSharePay()
}//end class
