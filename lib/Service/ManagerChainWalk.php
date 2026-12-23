<?php

/**
 * Humaniq ManagerChainWalk
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The climb from a placement unit to its manager, one unit per step, for
 * {@see OrgResolutionService::resolveManagerUserIds()}. Pure: it reads only
 * the indexes in the chain it is given.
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
 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Walks from a placement unit up to the first manager who is not the employee.
 *
 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
 *
 * @psalm-type Chain = array{employeeId: string, ownUserId: string, ownAdministrationId: string, unitsById: array<string, array<string, mixed>>, employeesById: array<string, array<string, mixed>>}
 * @psalm-type Walk = array{employeeId: string, ownUserId: string, ownAdministrationId: string, unitsById: array<string, array<string, mixed>>, employeesById: array<string, array<string, mixed>>, boundary: string, visited: array<string, bool>}
 */
final class ManagerChainWalk {

	/**
	 * The Nextcloud user id of the first manager up the tree from a
	 * placement unit who is not the employee.
	 *
	 * Null when the walk dead-ends: an unmanaged unit, an unresolvable
	 * manager Employee, a manager without an account, a root or dangling
	 * parent, a unit already visited (a loop in the tree), a placement
	 * unit in another administration than the employee's, a unit above the
	 * placement unit outside the boundary administration, or a manager
	 * whose own Employee record lies outside it.
	 *
	 * @param string $unitId The placement's unit.
	 * @param Chain  $chain  The employee and the indexes.
	 *
	 * @return string|null The manager's Nextcloud user id, or null.
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	public function managerOf(string $unitId, array $chain): string|null {
		$boundary = $this->boundaryOf(unit: ($chain['unitsById'][$unitId] ?? null), chain: $chain);
		if ($boundary === null) {
			return null;
		}

		return $this->climb(unitId: $unitId, walk: ($chain + ['boundary' => $boundary, 'visited' => []]));
	}//end managerOf()

	/**
	 * One step of the climb: the unit's manager when that is someone else,
	 * otherwise the same step on the parent unit.
	 *
	 * @param string $unitId The unit the walk reached.
	 * @param Walk   $walk   The chain, the boundary administration and the units already visited.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	private function climb(string $unitId, array $walk): string|null {
		if ($this->deadEnd(unitId: $unitId, walk: $walk) === true) {
			return null;
		}

		$unit = $walk['unitsById'][$unitId];
		$walk['visited'][$unitId] = true;
		$managerId = trim((string)($unit['managerId'] ?? ''));
		if ($this->isSelf(managerId: $managerId, chain: $walk) === false) {
			return $this->managerAccount(managerId: $managerId, walk: $walk);
		}

		return $this->climb(unitId: trim((string)($unit['parentUnitId'] ?? '')), walk: $walk);
	}//end climb()

	/**
	 * Whether the walk stops at this unit: no unit id, a unit already
	 * visited, a unit that does not resolve, or a unit above the placement
	 * outside the boundary administration.
	 *
	 * @param string $unitId The unit the walk reached.
	 * @param Walk   $walk   The chain, the boundary administration and the units already visited.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/manager-climb-stays-in-administration/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	private function deadEnd(string $unitId, array $walk): bool {
		if ($unitId === '' || isset($walk['visited'][$unitId]) === true) {
			return true;
		}

		$unit = ($walk['unitsById'][$unitId] ?? null);

		return is_array($unit) === false || ($walk['visited'] !== [] && $this->leavesAdministration(row: $unit, administrationId: $walk['boundary']) === true);
	}//end deadEnd()

	/**
	 * The account of the manager the walk found, or null when that
	 * manager's Employee lies outside the boundary administration.
	 *
	 * @param string $managerId The unit's manager Employee id.
	 * @param Walk   $walk      The chain, the boundary administration and the units already visited.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/approver-in-employee-administration/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	private function managerAccount(string $managerId, array $walk): string|null {
		$manager = ($walk['employeesById'][$managerId] ?? null);
		if ($this->leavesAdministration(row: $manager, administrationId: $walk['boundary']) === true) {
			return null;
		}

		return $this->accountOf(employeeId: $managerId, chain: $walk);
	}//end managerAccount()

	/**
	 * The boundary administration of a placement: the placement unit's, or
	 * the employee's own when the unit has none ('' when neither has one).
	 * Null when the unit and the employee name different administrations,
	 * so that placement resolves no manager.
	 *
	 * @param mixed $unit  The placement unit row.
	 * @param Chain $chain The employee and the indexes.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/approver-in-employee-administration/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	private function boundaryOf(mixed $unit, array $chain): string|null {
		$unitAdministration = $this->administrationOf($unit);
		if ($unitAdministration === '') {
			return $chain['ownAdministrationId'];
		}

		if ($chain['ownAdministrationId'] !== '' && $chain['ownAdministrationId'] !== $unitAdministration) {
			return null;
		}

		return $unitAdministration;
	}//end boundaryOf()

	/**
	 * Whether a unit or an Employee lies outside the boundary
	 * administration. An empty boundary admits every row; otherwise a row
	 * in another administration, without one, or not resolving is outside
	 * it.
	 *
	 * @param mixed  $row              The unit the walk reached, or the manager Employee.
	 * @param string $administrationId The boundary administration, '' for none.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/approver-in-employee-administration/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	public function leavesAdministration(mixed $row, string $administrationId): bool {
		return $administrationId !== '' && $this->administrationOf($row) !== $administrationId;
	}//end leavesAdministration()

	/**
	 * A row's administration, '' when the row does not resolve or has none.
	 *
	 * @param mixed $row The unit or Employee row.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/manager-climb-stays-in-administration/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	public function administrationOf(mixed $row): string {
		if (is_array($row) === false) {
			return '';
		}

		return trim((string)($row['administrationId'] ?? ''));
	}//end administrationOf()

	/**
	 * Whether a unit manager is the employee themself: the same Employee
	 * record, or another one with the same Nextcloud account.
	 *
	 * @param string     $managerId The unit's manager Employee id.
	 * @param Chain|Walk $chain     The employee and the indexes.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	private function isSelf(string $managerId, array $chain): bool {
		if ($managerId === $chain['employeeId']) {
			return true;
		}

		$account = $this->accountOf(employeeId: $managerId, chain: $chain);

		return $account !== null && $account === $chain['ownUserId'];
	}//end isSelf()

	/**
	 * The Nextcloud account of an Employee in the index, or null when the
	 * Employee does not resolve or has no account.
	 *
	 * @param string     $employeeId The Employee id.
	 * @param Chain|Walk $chain      The employee and the indexes.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	private function accountOf(string $employeeId, array $chain): string|null {
		$employee = ($chain['employeesById'][$employeeId] ?? null);
		if (is_array($employee) === false) {
			return null;
		}

		$account = trim((string)($employee['nextcloudUserId'] ?? ''));

		return $account === '' ? null : $account;
	}//end accountOf()
}//end class
