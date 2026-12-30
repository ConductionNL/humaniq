<?php

/**
 * CostAllocationSplit: one employee's cost split in one period.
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

use OCA\Humaniq\Service\CostAllocationSplit;
use PHPUnit\Framework\TestCase;

/**
 * A split starts with no employee, period or allocation, and keeps what the
 * cost allocation writes into it.
 *
 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
 */
class CostAllocationSplitTest extends TestCase {

	/**
	 * A fresh split has no allocation (null, not an empty one) and no placements.
	 *
	 * @return void
	 */
	public function testStartsWithoutAllocation(): void {
		$split = new CostAllocationSplit();

		self::assertSame('', $split->employeeId);
		self::assertSame([], $split->inputs);
		self::assertSame('', $split->from);
		self::assertSame('', $split->until);
		self::assertNull($split->allocation);
		self::assertSame([], $split->placement);
	}//end testStartsWithoutAllocation()

	/**
	 * The employee, period, allocation and placement cost centres stay as written.
	 *
	 * @return void
	 */
	public function testKeepsWhatTheAllocationWrites(): void {
		$split = new CostAllocationSplit();
		$split->employeeId = 'emp-4';
		$split->inputs = ['runId' => 'run-2'];
		$split->from = '2026-11-01';
		$split->until = '2026-11-30';
		$split->allocation = ['lines' => [['costCentre' => 'CC-10', 'percentage' => 60], ['costCentre' => 'CC-20', 'percentage' => 40]]];
		$split->placement = ['CC-10', 'CC-30'];

		self::assertSame('emp-4', $split->employeeId);
		self::assertSame('run-2', $split->inputs['runId']);
		self::assertSame('2026-11-01', $split->from);
		self::assertSame('2026-11-30', $split->until);
		self::assertSame(['CC-10', 'CC-20'], array_column($split->allocation['lines'], 'costCentre'));
		self::assertSame(['CC-10', 'CC-30'], $split->placement);
	}//end testKeepsWhatTheAllocationWrites()

	/**
	 * An allocation can be cleared again when none covers the period.
	 *
	 * @return void
	 */
	public function testAnAllocationCanBeCleared(): void {
		$split = new CostAllocationSplit();
		$split->allocation = ['lines' => []];
		$split->allocation = null;

		self::assertNull($split->allocation);
	}//end testAnAllocationCanBeCleared()
}//end class
