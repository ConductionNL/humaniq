<?php

/**
 * LeaveApproverGroups unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveApproverGroups;
use OCA\Humaniq\Service\LeaveApproverQuery;
use OCA\Humaniq\Service\OrgResolutionService;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A team's approver group gives the approvers of its employees' leave requests.
 */
#[CoversClass(LeaveApproverGroups::class)]
#[UsesClass(OrgResolutionService::class)]
#[UsesClass(LeaveApproverQuery::class)]
class LeaveApproverGroupsTest extends TestCase {

	/**
	 * Group id => member account ids.
	 *
	 * @var array<string, list<string>>
	 */
	private array $groups = [];

	/**
	 * The subject.
	 *
	 * @return LeaveApproverGroups
	 */
	private function subject(): LeaveApproverGroups {
		$manager = $this->createStub(IGroupManager::class);
		$manager->method('get')->willReturnCallback(
			function (string $id): ?IGroup {
				if (isset($this->groups[$id]) === false) {
					return null;
				}

				$group = $this->createStub(IGroup::class);
				$group->method('getUsers')->willReturn(
					array_map(
						function (string $uid): IUser {
							$user = $this->createStub(IUser::class);
							$user->method('getUID')->willReturn($uid);
							return $user;
						},
						$this->groups[$id]
					)
				);
				return $group;
			}
		);

		return new LeaveApproverGroups(org: new OrgResolutionService(), groups: $manager);
	}//end subject()

	/**
	 * The org lookups: two teams with their own groups, and employees placed in them.
	 *
	 * @return array<string, mixed>
	 */
	private function indexes(): array {
		return [
			'units' => [
				'team-a' => ['type' => 'team', 'leaveApproverGroup' => 'mt-a'],
				'team-b' => ['type' => 'team', 'leaveApproverGroup' => 'mt-b'],
				'team-none' => ['type' => 'team'],
				'dept' => ['type' => 'afdeling', 'parentUnitId' => 'team-a'],
			],
			'assignments' => [
				'emp-a' => [['orgUnitId' => 'team-a']],
				'emp-b' => [['orgUnitId' => 'team-b']],
				'emp-none' => [['orgUnitId' => 'team-none']],
				'emp-dept' => [['orgUnitId' => 'dept']],
				'emp-ended' => [['orgUnitId' => 'team-a', 'endDate' => '2020-01-01']],
			],
			'employees' => ['emp-a' => ['nextcloudUserId' => 'anna']],
		];
	}//end indexes()

	/**
	 * Each team has its own group: only that group's members approve.
	 *
	 * @return void
	 */
	public function testEachTeamHasItsOwnGroup(): void {
		$this->groups = ['mt-a' => ['mia', 'mo'], 'mt-b' => ['bram']];
		$subject      = $this->subject();

		self::assertSame(['mia', 'mo'], $subject->approversOf(new LeaveApproverQuery(employeeId: 'emp-a', onDate: '2027-01-01', indexes: $this->indexes())));
		self::assertSame(['bram'], $subject->approversOf(new LeaveApproverQuery(employeeId: 'emp-b', onDate: '2027-01-01', indexes: $this->indexes())));
	}//end testEachTeamHasItsOwnGroup()

	/**
	 * The employee's own account is never an approver of their own request.
	 *
	 * @return void
	 */
	public function testTheEmployeeIsLeftOut(): void {
		$this->groups = ['mt-a' => ['anna', 'mia']];

		self::assertSame(['mia'], $this->subject()->approversOf(new LeaveApproverQuery(employeeId: 'emp-a', onDate: '2027-01-01', indexes: $this->indexes())));
	}//end testTheEmployeeIsLeftOut()

	/**
	 * A unit below a team uses the team's group; a team without a group, a missing group,
	 * an ended placement and an unknown employee give nobody.
	 *
	 * @return void
	 */
	public function testTheNearestTeamAboveDecidesAndGapsGiveNobody(): void {
		$this->groups = ['mt-a' => ['mia']];
		$subject      = $this->subject();

		self::assertSame(['mia'], $subject->approversOf(new LeaveApproverQuery(employeeId: 'emp-dept', onDate: '2027-01-01', indexes: $this->indexes())));
		self::assertSame([], $subject->approversOf(new LeaveApproverQuery(employeeId: 'emp-none', onDate: '2027-01-01', indexes: $this->indexes())));
		self::assertSame([], $subject->approversOf(new LeaveApproverQuery(employeeId: 'emp-b', onDate: '2027-01-01', indexes: $this->indexes())));
		self::assertSame([], $subject->approversOf(new LeaveApproverQuery(employeeId: 'emp-ended', onDate: '2027-01-01', indexes: $this->indexes())));
		self::assertSame([], $subject->approversOf(new LeaveApproverQuery(employeeId: 'nobody', onDate: '2027-01-01', indexes: $this->indexes())));
	}//end testTheNearestTeamAboveDecidesAndGapsGiveNobody()

	/**
	 * A parent loop between units ends without an approver instead of running forever.
	 *
	 * @return void
	 */
	public function testAParentLoopGivesNobody(): void {
		$this->groups = ['mt-a' => ['mia']];
		$indexes      = ['units' => ['x' => ['type' => 'afdeling', 'parentUnitId' => 'y'], 'y' => ['type' => 'afdeling', 'parentUnitId' => 'x']], 'assignments' => ['e' => [['orgUnitId' => 'x']]], 'employees' => []];

		self::assertSame([], $this->subject()->approversOf(new LeaveApproverQuery(employeeId: 'e', onDate: '2027-01-01', indexes: $indexes)));
	}//end testAParentLoopGivesNobody()
}//end class
