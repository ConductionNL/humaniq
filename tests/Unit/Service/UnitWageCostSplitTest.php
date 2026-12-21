<?php

/**
 * Unit tests for UnitWageCostSplit, the per-unit share of the monthly wage cost.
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
 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\DepartmentComparison;
use OCA\Humaniq\Service\DepartmentFigures;
use OCA\Humaniq\Service\UnitMembership;
use OCA\Humaniq\Service\UnitWageCostSplit;
use PHPUnit\Framework\TestCase;

/**
 * Tests for UnitWageCostSplit.
 */
class UnitWageCostSplitTest extends TestCase {

	/**
	 * Two units over May and June: emp-b sits in both, emp-c works a 0.4 share in u2 only.
	 *
	 * @return void
	 */
	public function testEachUnitGetsItsWeightedShareOfEveryMonth(): void {
		$membership = $this->createMock(UnitMembership::class);
		$membership->method('subtree')->willReturnCallback(static fn (string $unitId, array $units): array => [$unitId]);
		$membership->method('sharesInWindow')->willReturnCallback(
			static function (array $unitIds, array $assignments, DateTimeImmutable $start, DateTimeImmutable $end): array {
				self::assertSame($start->format('Y-m') . '-' . $start->format('t'), $end->format('Y-m-d'));
				return ($unitIds === ['u1']) ? ['emp-a' => 1.0, 'emp-b' => 1.0] : ['emp-b' => 1.0, 'emp-c' => 0.4];
			}
		);

		$calls   = [];
		$figures = $this->createMock(DepartmentFigures::class);
		$figures->method('wageCost')->willReturnCallback(
			static function (array $runs, array $payslips, ?array $weights, string $month) use (&$calls): ?float {
				$calls[] = [$month, $weights];
				if ($month === '2026-06') {
					return (isset($weights['emp-a']) === true) ? 100.123 : null;
				}

				return (array_sum($weights) * 1000.0);
			}
		);

		$run         = new DepartmentComparison();
		$run->window = ['months' => ['2026-05', '2026-06']];
		$run->rows   = [['id' => 'u1'], ['id' => 'u2']];
		$run->data   = ['PayrollRun' => [], 'Payslip' => [], 'OrgUnit' => [], 'OrgAssignment' => []];

		(new UnitWageCostSplit($membership, $figures))->fill($run);

		self::assertSame([1600.12, 900.0], $run->costs);
		self::assertSame(['emp-a' => 1.0, 'emp-b' => 0.5], $calls[0][1]);
		self::assertSame(['emp-b' => 0.5, 'emp-c' => 0.4], $calls[1][1]);
		self::assertSame(['2026-05', '2026-05', '2026-06', '2026-06'], array_column($calls, 0));
	}//end testEachUnitGetsItsWeightedShareOfEveryMonth()

	/**
	 * A unit with no cost in any month stays null rather than zero.
	 *
	 * @return void
	 */
	public function testAUnitWithoutCostStaysNull(): void {
		$membership = $this->createMock(UnitMembership::class);
		$membership->method('subtree')->willReturn([]);
		$membership->method('sharesInWindow')->willReturn([]);
		$figures = $this->createMock(DepartmentFigures::class);
		$figures->method('wageCost')->willReturn(null);

		$run         = new DepartmentComparison();
		$run->window = ['months' => ['2026-05']];
		$run->rows   = [['id' => 'u1']];
		$run->data   = ['PayrollRun' => [], 'Payslip' => [], 'OrgUnit' => [], 'OrgAssignment' => []];

		(new UnitWageCostSplit($membership, $figures))->fill($run);

		self::assertSame([null], $run->costs);
	}//end testAUnitWithoutCostStaysNull()
}//end class
