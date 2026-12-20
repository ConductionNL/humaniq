<?php

/**
 * Unit tests for OpeningBalanceIndex.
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
 * Opening balances by employee and year, and each employee's first period of a year.
 *
 * @covers \OCA\Humaniq\Payroll\OpeningBalanceIndex
 * @uses   \OCA\Humaniq\Payroll\PayPeriod
 */
final class OpeningBalanceIndexTest extends TestCase {

	/**
	 * Balances index by employee and year; a balance without either is left out.
	 *
	 * @return void
	 */
	public function testBalancesIndexByEmployeeAndYear(): void {
		$balances = [
			['employeeId' => ' emp-1 ', 'year' => 2026, 'id' => 'b1'],
			['employeeId' => '', 'year' => 2026, 'id' => 'no-employee'],
			['employeeId' => 'emp-2', 'id' => 'no-year'],
		];

		$index = (new OpeningBalanceIndex())->build($balances, []);

		self::assertSame(['emp-1' => [2026 => $balances[0]]], $index['byEmployeeYear']);
	}//end testBalancesIndexByEmployeeAndYear()

	/**
	 * The first period of a year is the earliest one, whatever order the
	 * payslips arrive in; payslips without an employee or a readable period
	 * are skipped.
	 *
	 * @return void
	 */
	public function testTheFirstPeriodIsTheEarliestOfTheYear(): void {
		$payslips = [
			['employeeId' => 'emp-1', 'period' => '2026-05'],
			['employeeId' => 'emp-1', 'period' => '2026-03'],
			['employeeId' => 'emp-1', 'period' => '2026-04'],
			['employeeId' => 'emp-1', 'period' => '2025-11'],
			['employeeId' => 'emp-2', 'period' => 'not a period'],
			['employeeId' => '', 'period' => '2026-01'],
		];

		$index = (new OpeningBalanceIndex())->build([], $payslips);

		self::assertSame(['emp-1' => [2026 => '2026-03', 2025 => '2025-11']], $index['firstPeriod']);
	}//end testTheFirstPeriodIsTheEarliestOfTheYear()

}//end class
