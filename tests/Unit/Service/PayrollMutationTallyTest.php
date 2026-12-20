<?php

/**
 * Unit tests for PayrollMutationTally, the run-to-run mutation summary.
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
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayrollMutationTally;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PayrollMutationTally.
 */
class PayrollMutationTallyTest extends TestCase {

	/**
	 * One employee of each kind: the counts, the per-line classification and the euro rollups.
	 *
	 * @return void
	 */
	public function testEveryEmployeeIsClassifiedAndRolledUp(): void {
		$from = [
			'emp-c' => ['grossPay' => 300000, 'nettoPay' => 200000, 'loonheffing' => 80000, 'employerCost' => 60000],
			'emp-l' => ['grossPay' => 250000, 'nettoPay' => 180000, 'loonheffing' => 50000, 'employerCost' => 40000],
			'emp-u' => ['grossPay' => 100000, 'nettoPay' => 90000, 'loonheffing' => 10000, 'employerCost' => 20000],
		];
		$to   = [
			'emp-c' => ['grossPay' => 310050, 'nettoPay' => 205000, 'loonheffing' => 85050, 'employerCost' => 61000],
			'emp-e' => ['grossPay' => 200000, 'nettoPay' => 150000, 'loonheffing' => 40000, 'employerCost' => 30000],
			'emp-u' => ['grossPay' => '100000', 'nettoPay' => 90000, 'loonheffing' => 10000, 'employerCost' => 20000],
		];

		$summary = PayrollMutationTally::summarise($from, $to);

		self::assertSame(['enteredCount' => 1, 'leftCount' => 1, 'changedCount' => 1, 'unchangedCount' => 1], array_slice($summary, 0, 4, true));
		self::assertSame(['emp-c', 'emp-e', 'emp-l', 'emp-u'], array_column($summary['lines'], 'employeeId'));
		self::assertSame(['changed', 'entered', 'left', 'unchanged'], array_column($summary['lines'], 'classification'));
		self::assertSame(-399.5, $summary['grossDelta']);
		self::assertSame(-250.0, $summary['netDelta']);
		self::assertSame(-49.5, $summary['loonheffingDelta']);
		self::assertSame(-90.0, $summary['employerCostDelta']);
		self::assertSame(-489.5, $summary['totalWageCostDelta']);
	}//end testEveryEmployeeIsClassifiedAndRolledUp()

	/**
	 * A line carries before, after and delta in euros for each of the four components, in a fixed order.
	 *
	 * @return void
	 */
	public function testALineCarriesBeforeAfterAndDeltaPerComponent(): void {
		$summary = PayrollMutationTally::summarise(
			['emp-1' => ['grossPay' => 300000, 'nettoPay' => 200000]],
			['emp-1' => ['grossPay' => 310050, 'nettoPay' => 200000, 'employerCost' => 199]]
		);

		$line = $summary['lines'][0];
		self::assertSame('changed', $line['classification']);
		self::assertSame(
			['employeeId', 'classification', 'grossPayBefore', 'grossPayAfter', 'grossPayDelta', 'nettoPayBefore', 'nettoPayAfter', 'nettoPayDelta', 'loonheffingBefore', 'loonheffingAfter', 'loonheffingDelta', 'employerCostBefore', 'employerCostAfter', 'employerCostDelta'],
			array_keys($line)
		);
		self::assertSame(3000.0, $line['grossPayBefore']);
		self::assertSame(3100.5, $line['grossPayAfter']);
		self::assertSame(100.5, $line['grossPayDelta']);
		self::assertSame(0.0, $line['nettoPayDelta']);
		self::assertSame(0.0, $line['loonheffingBefore']);
		self::assertSame(1.99, $line['employerCostDelta']);
	}//end testALineCarriesBeforeAfterAndDeltaPerComponent()

	/**
	 * Two empty runs give zero counts, zero deltas and no lines.
	 *
	 * @return void
	 */
	public function testTwoEmptyRunsGiveAnEmptySummary(): void {
		self::assertSame(
			[
				'enteredCount' => 0,
				'leftCount' => 0,
				'changedCount' => 0,
				'unchangedCount' => 0,
				'grossDelta' => 0.0,
				'netDelta' => 0.0,
				'loonheffingDelta' => 0.0,
				'employerCostDelta' => 0.0,
				'totalWageCostDelta' => 0.0,
				'lines' => [],
			],
			PayrollMutationTally::summarise([], [])
		);
	}//end testTwoEmptyRunsGiveAnEmptySummary()
}//end class
