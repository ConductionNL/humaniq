<?php

/**
 * The contract and salary writes of an effectuated compensation adjustment.
 *
 * Kept in a trait so the owning class stays under the class-size limits.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The contract and salary writes of an effectuated compensation adjustment.
 *
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-006
 */
trait WritesCompAdjustmentChanges {

	/**
	 * Save the changed EmploymentContract, when the adjustment changes one.
	 *
	 * @param array<string, mixed>|null $contractChange The contract change, or null for none.
	 *
	 * @return string|null The error message, or null on success or when there is nothing to write.
	 */
	private function writeContractChange(?array $contractChange): ?string {
		if ($contractChange === null) {
			return null;
		}

		$error = $this->save(object: $contractChange['contract'], where: ['schema' => 'EmploymentContract', 'uuid' => (string)$contractChange['contractId']]);
		if ($error !== null) {
			$this->logger->error('CompAdjustmentService: kon contract ' . (string)$contractChange['contractId'] . ' niet bijwerken: ' . $error);
		}

		return $error;
	}//end writeContractChange()

	/**
	 * Stamp appliedAt and move the adjustment to `effective`.
	 *
	 * @param array<string, mixed> $adjustment The CompAdjustment.
	 *
	 * @return string|null The error message, or null on success.
	 */
	private function markEffective(array $adjustment): ?string {
		$adjustmentId = self::adjustmentId($adjustment);
		$adjustmentUpdate = $adjustment;
		$adjustmentUpdate['appliedAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$adjustmentUpdate['status'] = 'effective';
		unset($adjustmentUpdate['@self']);

		$error = $this->save(object: $adjustmentUpdate, where: ['schema' => 'CompAdjustment', 'uuid' => $adjustmentId]);
		if ($error !== null) {
			$this->logger->error('CompAdjustmentService: kon aanpassing ' . $adjustmentId . ' niet effectief maken na het bijwerken van het salaris: ' . $error);
		}

		return $error;
	}//end markEffective()

	/**
	 * Write the new salary onto the employee as humaniq's own apply step: the
	 * approved adjustment is the salary approval (its approve transition needs
	 * the salary rule's approver role), so the guarded-field check lets it
	 * through. The marker is the app's shared instance, taken from the
	 * container like the ObjectService.
	 *
	 * @param array<string, mixed> $employee   The employee carrying its new salary.
	 * @param string               $employeeId The employee id.
	 *
	 * @return string|null The error message, or null when written.
	 *
	 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-004
	 * @spec openspec/specs/employee-change-approval/spec.md#REQ-ECR-002
	 */
	private function writeSalary(array $employee, string $employeeId): ?string {
		unset($employee['@self']);

		try {
			$this->container->get(InternalWriteMarker::class)->runInternal(
				fn () => $this->objectService()->saveObject(
					object: $employee,
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(register: $this->register(), schema: 'Employee'),
						uuid: $employeeId
					),
					_rbac: false,
					_multitenancy: false
				)
			);
		} catch (\Throwable $e) {
			$this->logger->error('CompAdjustmentService: kon grossMonthlySalary niet bijwerken voor ' . $employeeId . ': ' . $e->getMessage());
			return $e->getMessage();
		}

		return null;
	}//end writeSalary()

	/**
	 * The contract write a step or hourly adjustment carries: the contract
	 * with `hourlyWage` from `proposedHourlyWage`, and `salaryStep` from
	 * `toStep` with `stepDate` one year on. Null when the adjustment carries
	 * neither; false when it does but the contract cannot be loaded.
	 *
	 * @param array<string, mixed> $adjustment The CompAdjustment.
	 *
	 * @return array{contractId: string, contract: array<string, mixed>, hourlyWage: float|null, salaryStep: int|null}|false|null
	 *
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-003
	 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-004
	 */
	private function contractChange(array $adjustment): array|false|null {
		if ($this->contractChange->touchesContract($adjustment) === false) {
			return null;
		}

		$contractId = trim((string)($adjustment['contractId'] ?? ''));
		$contract = $this->findById('EmploymentContract', $contractId);
		if ($contract === null) {
			return false;
		}

		return [
			'contractId' => $contractId,
			'contract' => $this->contractChange->apply($adjustment, $contract),
			'hourlyWage' => $this->contractChange->hourlyWage($adjustment),
			'salaryStep' => $this->contractChange->toStep($adjustment),
		];
	}//end contractChange()
}//end trait
