<?php

/**
 * HoursRegisterOrgLookups
 *
 * The organisation lookups of HoursRegisterGateway (unique manager, unique cost
 * centre, employee by user id), kept in a trait so the gateway stays within the
 * public-method limit.
 *
 * @category  Service
 * @package   OCA\Humaniq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction b.v.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT:auto
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use Override;

/**
 * Resolves managers, cost centres and employees for HoursRegisterGateway, which
 * supplies the record reads (loadAll, findFiltered) these lookups rely on.
 */
trait HoursRegisterOrgLookups {

	/**
	 * The employee's UNIQUE resolved manager Nextcloud user id on a date, or
	 * null (chain unresolved, or ambiguous — never guessed). The chain
	 * itself is {@see OrgResolutionService} — the exact code path the
	 * nl-mss-manager-consistency audit evaluates, fed with live indexes.
	 *
	 * @param string $employeeId The employee id.
	 * @param string $onDate The reference date, `YYYY-MM-DD`.
	 *
	 * @return string|null The manager's Nextcloud user id, or null.
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
	 */
	#[Override]
	public function uniqueManagerUserIdFor(string $employeeId, string $onDate): ?string {
		return $this->orgResolution->uniqueOrNull(
			$this->orgResolution->resolveManagerUserIds(employeeId: $employeeId, onDate: $onDate, indexes: ['assignments' => $this->assignmentsIndexFor($employeeId), 'units' => $this->indexById($this->loadAll('OrgUnit')), 'employees' => $this->indexById($this->loadAll('Employee'))])
		);
	}//end uniqueManagerUserIdFor()

	/**
	 * The employee's UNIQUE resolved cost centre on a date, or null (chain
	 * unresolved, or ambiguous — never guessed).
	 *
	 * @param string $employeeId The employee id.
	 * @param string $onDate The reference date, `YYYY-MM-DD`.
	 *
	 * @return string|null The cost centre, or null.
	 *
	 * @spec openspec/specs/employer-hourly-cost-rate/spec.md#Requirement:-Cost-allocation-references-live-on-the-time-entry-and-are-never-employee-typed
	 */
	#[Override]
	public function uniqueCostCenterFor(string $employeeId, string $onDate): ?string {
		return $this->orgResolution->uniqueOrNull(
			$this->orgResolution->resolveCostCenters(
				employeeId: $employeeId,
				assignmentsByEmployeeId: $this->assignmentsIndexFor($employeeId),
				unitsById: $this->indexById($this->loadAll('OrgUnit')),
				onDate: $onDate
			)
		);
	}//end uniqueCostCenterFor()

	/**
	 * The employee's OrgAssignment rows, in the shared byEmployeeId shape.
	 *
	 * @param string $employeeId The employee id.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The index.
	 */
	private function assignmentsIndexFor(string $employeeId): array {
		$index = [];
		foreach ($this->loadAll('OrgAssignment') as $assignment) {
			if (trim((string)($assignment['employeeId'] ?? '')) === $employeeId) {
				$index[$employeeId][] = $assignment;
			}
		}

		return $index;
	}//end assignmentsIndexFor()

	/**
	 * The Employee whose `nextcloudUserId` equals the given uid, or null —
	 * the mijn-hr account link (the PayrollController::resolveOwnEmployee()
	 * precedent: findAll-then-filter).
	 *
	 * @param string $uid The Nextcloud user id.
	 *
	 * @return array<string, mixed>|null The Employee payload, or null.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	#[Override]
	public function findEmployeeByUserId(string $uid): ?array {
		if (trim($uid) === '') {
			return null;
		}

		foreach ($this->loadAll('Employee') as $employee) {
			if (trim((string)($employee['nextcloudUserId'] ?? '')) === $uid) {
				return $employee;
			}
		}

		return null;
	}//end findEmployeeByUserId()

	/**
	 * Key rows by their id.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, array<string, mixed>> The byId index.
	 */
	private function indexById(array $rows): array {
		$index = [];
		foreach ($rows as $row) {
			$id = trim((string)($row['id'] ?? $row['@self']['id'] ?? ''));
			if ($id !== '') {
				$index[$id] = $row;
			}
		}

		return $index;
	}//end indexById()
}//end trait
