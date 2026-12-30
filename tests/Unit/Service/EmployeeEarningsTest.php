<?php

/**
 * EmployeeEarnings unit tests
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
 * @spec openspec/specs/pay-transparency/spec.md#REQ-PTR-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\EmployeeEarnings;
use PHPUnit\Framework\TestCase;

/**
 * The earnings of one employee in a reporting period start at zero and keep what the report adds.
 *
 * @covers \OCA\Humaniq\Service\EmployeeEarnings
 */
class EmployeeEarningsTest extends TestCase {

	/**
	 * A new record has no employee, no contract, no slips and zero gross, hours and variable pay.
	 *
	 * @return void
	 */
	public function testANewRecordStartsAtZero(): void {
		$earnings = new EmployeeEarnings();

		self::assertSame([], $earnings->employee);
		self::assertNull($earnings->contract);
		self::assertSame([], $earnings->slips);
		self::assertSame(0.0, $earnings->gross);
		self::assertSame(0.0, $earnings->hours);
		self::assertSame(0.0, $earnings->variable);
	}

	/**
	 * Every field keeps what the pay-transparency report sets, and the totals can be added to.
	 *
	 * @return void
	 */
	public function testTheFieldsKeepWhatTheReportSetsAndAddUp(): void {
		$earnings           = new EmployeeEarnings();
		$earnings->employee = ['id' => 'e1'];
		$earnings->contract = ['id' => 'c1'];
		$earnings->slips    = [['id' => 's1'], ['id' => 's2']];
		$earnings->gross    += 3000.5;
		$earnings->gross    += 1000.25;
		$earnings->hours    += 160.0;
		$earnings->variable += 250.0;

		self::assertSame(['id' => 'e1'], $earnings->employee);
		self::assertSame(['id' => 'c1'], $earnings->contract);
		self::assertCount(2, $earnings->slips);
		self::assertSame(4000.75, $earnings->gross);
		self::assertSame(160.0, $earnings->hours);
		self::assertSame(250.0, $earnings->variable);
	}

	/**
	 * Two records do not share state.
	 *
	 * @return void
	 */
	public function testTwoRecordsDoNotShareState(): void {
		$first        = new EmployeeEarnings();
		$first->gross = 100.0;

		self::assertSame(0.0, (new EmployeeEarnings())->gross);
	}
}
