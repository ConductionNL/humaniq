<?php

/**
 * Unit tests for OpeningBalanceIndex, the opening-balance and first-period index.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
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
 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\OpeningBalanceIndex;
use PHPUnit\Framework\TestCase;

/**
 * Tests for OpeningBalanceIndex.
 */
class OpeningBalanceIndexTest extends TestCase {

	/**
	 * Balances are keyed by trimmed employee id and year; rows without either are dropped, a later row for the same key wins.
	 *
	 * @return void
	 */
	public function testBalancesAreKeyedByEmployeeAndYear(): void {
		$index = (new OpeningBalanceIndex())->build(
			[
				['employeeId' => ' emp-1 ', 'year' => '2026', 'grossPay' => 100],
				['employeeId' => 'emp-1', 'year' => 2025, 'grossPay' => 50],
				['employeeId' => '', 'year' => 2026, 'grossPay' => 1],
				['employeeId' => 'emp-2', 'grossPay' => 2],
				['employeeId' => 'emp-1', 'year' => 2026, 'grossPay' => 120],
			],
			[]
		);

		self::assertSame([2026, 2025], array_keys($index['byEmployeeYear']['emp-1']));
		self::assertSame(120, $index['byEmployeeYear']['emp-1'][2026]['grossPay']);
		self::assertSame(50, $index['byEmployeeYear']['emp-1'][2025]['grossPay']);
		self::assertSame(['emp-1'], array_keys($index['byEmployeeYear']));
		self::assertSame([], $index['firstPeriod']);
	}//end testBalancesAreKeyedByEmployeeAndYear()

	/**
	 * The first period per employee and year is the earliest one, whatever the order or the period kind.
	 *
	 * @return void
	 */
	public function testTheFirstPeriodIsTheEarliestPerYear(): void {
		$index = (new OpeningBalanceIndex())->build(
			[],
			[
				['employeeId' => 'emp-1', 'period' => '2026-05'],
				['employeeId' => 'emp-1', 'period' => '2026-03'],
				['employeeId' => 'emp-1', 'period' => '2026-04'],
				['employeeId' => 'emp-1', 'period' => '2025-12'],
				['employeeId' => 'emp-2', 'period' => '2026-W10'],
				['employeeId' => 'emp-2', 'period' => '2026-P02'],
				['employeeId' => 'emp-2', 'period' => '2026-W03'],
			]
		);

		self::assertSame(['emp-1' => [2026 => '2026-03', 2025 => '2025-12'], 'emp-2' => [2026 => '2026-W03']], $index['firstPeriod']);
	}//end testTheFirstPeriodIsTheEarliestPerYear()

	/**
	 * A payslip with no employee or an unreadable period is skipped, not fatal.
	 *
	 * @return void
	 */
	public function testUnreadablePayslipsAreSkipped(): void {
		$index = (new OpeningBalanceIndex())->build(
			[],
			[
				['employeeId' => 'emp-1', 'period' => 'mei 2026'],
				['employeeId' => '  ', 'period' => '2026-01'],
				['period' => '2026-02'],
				['employeeId' => 'emp-1', 'period' => '2026-06'],
			]
		);

		self::assertSame(['emp-1' => [2026 => '2026-06']], $index['firstPeriod']);
	}//end testUnreadablePayslipsAreSkipped()
}//end class
