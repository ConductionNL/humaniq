<?php

/**
 * Tests for which records cover a cost allocation period.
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
 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CostAllocationCoverage;
use OCA\Humaniq\Service\CostAllocationSplit;
use OCA\Humaniq\Service\OrgResolutionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A record covers the period when it is active on the first day or starts inside it.
 */
#[CoversClass(CostAllocationCoverage::class)]
#[UsesClass(OrgResolutionService::class)]
class CostAllocationCoverageTest extends TestCase {

	/**
	 * The June 2026 split of employee e-1.
	 *
	 * @param array<string, mixed> $inputs The split inputs.
	 *
	 * @return CostAllocationSplit
	 */
	private static function june(array $inputs=[]): CostAllocationSplit {
		$split             = new CostAllocationSplit();
		$split->employeeId = 'e-1';
		$split->inputs     = $inputs;
		$split->from       = '2026-06-01';
		$split->until      = '2026-06-30';

		return $split;
	}//end june()

	/**
	 * The cases: a placement, and whether it covers June 2026.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function placements(): array {
		return [
			'open-ended since before the period'  => [['employeeId' => 'e-1', 'startDate' => '2025-01-01', 'endDate' => ''], true],
			'no dates at all'                     => [['employeeId' => 'e-1'], true],
			'starting inside the period'          => [['employeeId' => 'e-1', 'startDate' => '2026-06-15', 'endDate' => ''], true],
			'starting on the last day'            => [['employeeId' => 'e-1', 'startDate' => '2026-06-30', 'endDate' => ''], true],
			'starting after the period'           => [['employeeId' => 'e-1', 'startDate' => '2026-07-01', 'endDate' => ''], false],
			'ended before the period'             => [['employeeId' => 'e-1', 'startDate' => '2025-01-01', 'endDate' => '2026-05-31'], false],
			'ending on the first day'             => [['employeeId' => 'e-1', 'startDate' => '2025-01-01', 'endDate' => '2026-06-01'], true],
			'another employee'                    => [['employeeId' => 'e-2', 'startDate' => '2025-01-01', 'endDate' => ''], false],
		];
	}//end placements()

	/**
	 * A placement is in the period only for this employee and only when it covers a day of it.
	 *
	 * @param array<string, mixed> $assignment The OrgAssignment.
	 * @param bool                 $expected   Whether it covers the period.
	 *
	 * @return void
	 */
	#[DataProvider('placements')]
	public function testAPlacementIsInThePeriodOnlyWhenItCoversADayOfIt(array $assignment, bool $expected): void {
		$coverage = new CostAllocationCoverage(orgResolution: new OrgResolutionService());

		$this->assertSame(expected: $expected, actual: $coverage->placedInPeriod(assignment: $assignment, split: self::june()));
	}//end testAPlacementIsInThePeriodOnlyWhenItCoversADayOfIt()

	/**
	 * The allocation returned is this employee's first one covering the period.
	 *
	 * @return void
	 */
	public function testTheFirstCoveringAllocationOfTheEmployeeIsReturned(): void {
		$allocations = [
			['id' => 'a-other', 'employeeId' => 'e-2', 'startDate' => '2025-01-01', 'endDate' => ''],
			['id' => 'a-old', 'employeeId' => 'e-1', 'startDate' => '2024-01-01', 'endDate' => '2025-12-31'],
			['id' => 'a-now', 'employeeId' => 'e-1', 'startDate' => '2026-01-01', 'endDate' => ''],
			['id' => 'a-later', 'employeeId' => 'e-1', 'startDate' => '2026-06-10', 'endDate' => ''],
		];
		$coverage = new CostAllocationCoverage(orgResolution: new OrgResolutionService());

		$found = $coverage->allocationCovering(split: self::june(['allocations' => $allocations]));

		$this->assertSame(expected: 'a-now', actual: $found['id']);
	}//end testTheFirstCoveringAllocationOfTheEmployeeIsReturned()

	/**
	 * Without a covering allocation the answer is null.
	 *
	 * @return void
	 */
	public function testNoCoveringAllocationIsNull(): void {
		$allocations = [['id' => 'a-old', 'employeeId' => 'e-1', 'startDate' => '2024-01-01', 'endDate' => '2025-12-31']];
		$coverage    = new CostAllocationCoverage(orgResolution: new OrgResolutionService());

		$this->assertNull(actual: $coverage->allocationCovering(split: self::june(['allocations' => $allocations])));
	}//end testNoCoveringAllocationIsNull()

}//end class
