<?php

/**
 * Humaniq LeaveApproverGroups
 *
 * The accounts that may approve an employee's leave requests through their team's
 * approver group: the members of the Nextcloud group named by `leaveApproverGroup`
 * on the nearest team at or above the employee's current placements. The employee's
 * own account is left out, so nobody approves their own request.
 *
 * Works on the same index arrays as OrgResolutionService. Fails closed: a unit, a
 * group or a lookup that cannot be read contributes no approvers.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/leave-approver-group-per-team/specs/leave-approval-steps/spec.md#requirement-a-team-shall-name-the-group-whose-members-approve-its-leave-requests-req-las-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCP\IGroupManager;
use Throwable;

/**
 * Resolves the approver accounts of a team's leave approver group.
 *
 * @spec openspec/changes/leave-approver-group-per-team/specs/leave-approval-steps/spec.md#requirement-a-team-shall-name-the-group-whose-members-approve-its-leave-requests-req-las-010
 */
class LeaveApproverGroups {

	/**
	 * How many parent units are followed looking for a team.
	 *
	 * @var int
	 */
	private const MAX_DEPTH = 20;

	/**
	 * Constructor.
	 *
	 * @param OrgResolutionService $org    Tells whether a placement is active on a day.
	 * @param IGroupManager        $groups Reads the members of a group.
	 */
	public function __construct(
		private readonly OrgResolutionService $org,
		private readonly IGroupManager $groups,
	) {
	}//end __construct()

	/**
	 * The accounts that may approve the employee's leave requests through a team group, sorted.
	 *
	 * @param string $employeeId The employee.
	 * @param string $onDate     The day, YYYY-MM-DD.
	 * @param array{assignments: array<string, array<int, array<string, mixed>>>, units: array<string, array<string, mixed>>, employees: array<string, array<string, mixed>>, complete?: bool} $indexes The org lookups.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/leave-approver-group-per-team/specs/leave-approval-steps/spec.md#requirement-a-team-shall-name-the-group-whose-members-approve-its-leave-requests-req-las-010
	 */
	public function approversOf(string $employeeId, string $onDate, array $indexes): array {
		$employeeId = trim($employeeId);
		$own        = trim((string)($indexes['employees'][$employeeId]['nextcloudUserId'] ?? ''));
		$approvers  = [];
		foreach ($this->groupIdsOf(employeeId: $employeeId, onDate: $onDate, units: $indexes['units'], assignments: $indexes['assignments']) as $groupId) {
			foreach ($this->membersOf(groupId: $groupId) as $uid) {
				if ($uid !== '' && $uid !== $own) {
					$approvers[$uid] = $uid;
				}
			}
		}

		$list = array_values($approvers);
		sort($list);

		return $list;
	}//end approversOf()

	/**
	 * The approver groups of the teams the employee is placed in today.
	 *
	 * @param string                                   $employeeId  The employee.
	 * @param string                                   $onDate      The day.
	 * @param array<string, array<string, mixed>>      $units       OrgUnit index by id.
	 * @param array<string, array<int, array<string, mixed>>> $assignments OrgAssignment index by employee id.
	 *
	 * @return list<string>
	 */
	private function groupIdsOf(string $employeeId, string $onDate, array $units, array $assignments): array {
		$groupIds = [];
		foreach (($assignments[$employeeId] ?? []) as $assignment) {
			if (is_array($assignment) === false || $this->org->isActiveOn($assignment, $onDate) === false) {
				continue;
			}

			$groupId = self::teamGroupAbove(unitId: trim((string)($assignment['orgUnitId'] ?? '')), units: $units);
			if ($groupId !== '') {
				$groupIds[$groupId] = $groupId;
			}
		}

		return array_values($groupIds);
	}//end groupIdsOf()

	/**
	 * The approver group of the nearest team at or above a unit, or '' when there is none.
	 *
	 * @param string                              $unitId The unit the walk starts at.
	 * @param array<string, array<string, mixed>> $units  OrgUnit index by id.
	 *
	 * @return string
	 */
	private static function teamGroupAbove(string $unitId, array $units): string {
		$seen = [];
		for ($depth = 0; $depth < self::MAX_DEPTH && $unitId !== '' && isset($seen[$unitId]) === false; $depth++) {
			$seen[$unitId] = true;
			$unit          = ($units[$unitId] ?? null);
			if (is_array($unit) === false) {
				return '';
			}

			if (($unit['type'] ?? '') === 'team') {
				return trim((string)($unit['leaveApproverGroup'] ?? ''));
			}

			$unitId = trim((string)($unit['parentUnitId'] ?? ''));
		}

		return '';
	}//end teamGroupAbove()

	/**
	 * The accounts in a Nextcloud group; none when it does not exist or cannot be read.
	 *
	 * @param string $groupId The group id.
	 *
	 * @return list<string>
	 */
	private function membersOf(string $groupId): array {
		try {
			$group = $this->groups->get($groupId);
			if ($group === null) {
				return [];
			}

			return array_values(array_map(static fn ($user): string => (string)$user->getUID(), $group->getUsers()));
		} catch (Throwable) {
			return [];
		}
	}//end membersOf()
}//end class
