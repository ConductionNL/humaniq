<?php

/**
 * Cost Allocation Coverage
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Decides which dated allocation and placement records cover a wage period:
 * active on its first day, or starting within it. Split out of
 * `CostAllocationService`, which keeps the split and the lines.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Which records cover the period of one split.
 *
 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
 */
final class CostAllocationCoverage {

	/**
	 * Constructor.
	 *
	 * @param OrgResolutionService $orgResolution The placement date rule.
	 */
	public function __construct(
		private readonly OrgResolutionService $orgResolution,
	) {

	}//end __construct()

	/**
	 * The employee's allocation covering any day of the period, or null.
	 *
	 * @param CostAllocationSplit $split The split: the employee, every CostAllocation and the period.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
	 */
	public function allocationCovering(CostAllocationSplit $split): ?array {
		foreach ($split->inputs['allocations'] as $allocation) {
			if ((string)($allocation['employeeId'] ?? '') === $split->employeeId && $this->overlaps(record: $allocation, split: $split) === true) {
				return $allocation;
			}
		}

		return null;
	}//end allocationCovering()

	/**
	 * Whether a placement is the employee's and covers any day of the period.
	 *
	 * @param array<string, mixed> $assignment The OrgAssignment.
	 * @param CostAllocationSplit  $split      The split: the employee and the period.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-001
	 */
	public function placedInPeriod(array $assignment, CostAllocationSplit $split): bool {
		return (string)($assignment['employeeId'] ?? '') === $split->employeeId && $this->overlaps(record: $assignment, split: $split) === true;
	}//end placedInPeriod()

	/**
	 * Whether a dated record covers any day of the period: active on its
	 * first day, or starting within it.
	 *
	 * @param array<string, mixed> $record The record: its startDate ('' for always) and endDate ('' for open-ended).
	 * @param CostAllocationSplit  $split  The split: the period's first and last day.
	 *
	 * @return bool
	 */
	private function overlaps(array $record, CostAllocationSplit $split): bool {
		$start = (string)($record['startDate'] ?? '');
		if ($this->orgResolution->isActiveOn(['startDate' => $start, 'endDate' => (string)($record['endDate'] ?? '')], $split->from) === true) {
			return true;
		}

		return (trim($start) !== '' && $start > $split->from && $start <= $split->until);
	}//end overlaps()

}//end class
