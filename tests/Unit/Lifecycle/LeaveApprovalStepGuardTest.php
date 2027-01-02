<?php

/**
 * LeaveApprovalStepGuard: which step a leave request is at, and who may take it.
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Lifecycle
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
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Lifecycle;

use OCA\Humaniq\Lifecycle\LeaveApprovalStepGuard;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Humaniq\Lifecycle\LeaveApprovalStepGuard::class)]
#[UsesClass(\OCA\Humaniq\Lifecycle\NoSelfApprovalGuard::class)]
#[UsesClass(\OCA\Humaniq\Service\LeaveTypeResolver::class)]
#[UsesClass(\OCA\Humaniq\Service\HumaniqRoles::class)]
class LeaveApprovalStepGuardTest extends TestCase {

	private const TYPES = [
		['id' => 't-unpaid', 'code' => 'unpaid', 'requiresHrApproval' => true],
		['id' => 't-holiday', 'code' => 'holiday', 'hrApprovalAboveHours' => 80],
		['id' => 't-special', 'code' => 'special'],
	];

	private function guard(bool $typesThrow = false): LeaveApprovalStepGuard {
		$gateway = $this->getMockBuilder(HoursRegisterGateway::class)->disableOriginalConstructor()->onlyMethods(['loadAll'])->getMock();
		if ($typesThrow === true) {
			$gateway->method('loadAll')->willThrowException(new RuntimeException('register unavailable'));
		} else {
			$gateway->method('loadAll')->willReturn(self::TYPES);
		}

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => in_array($uid, ['hr-ellen', 'manager-hr'], true));
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $group): bool => $group === 'humaniq-hr' && $uid === 'hr-group-member');

		return new LeaveApprovalStepGuard(gateway: $gateway, groupManager: $groups);
	}

	private static function request(string $type, string $status = 'submitted', ?float $hours = null, array $decisions = []): array {
		return ['employeeId' => 'emp-1', 'userId' => 'anna', 'leaveType' => $type, 'status' => $status, 'hours' => $hours, 'decisions' => $decisions];
	}

	/**
	 * A type that needs HR goes through the manager step; a short holiday skips it (scenarios: Unpaid leave waits for HR, A short holiday skips the HR step).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-approval-steps/spec.md#REQ-LAS-002
	 */
	public function testATypeNeedingHrGoesThroughTheManagerStep(): void {
		$guard = $this->guard();

		$this->assertFalse($guard->check(self::request('unpaid'), 'approve', 'manager1')->isAllowed());
		$this->assertTrue($guard->check(self::request('unpaid'), 'approve-manager', 'manager1')->isAllowed());
		$this->assertFalse($guard->check(self::request('holiday', hours: 120.0), 'approve', 'manager1')->isAllowed(), 'more hours than the threshold need HR');
		$this->assertTrue($guard->check(self::request('holiday', hours: 40.0), 'approve', 'manager1')->isAllowed());
	}

	/**
	 * A member of the team's approver group approves a request without a manager, and the employee who is
	 * also in that group still cannot approve their own (scenarios: group member approves, no self-approval).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/leave-approver-group-per-team/specs/leave-approval-steps/spec.md#requirement-a-team-shall-name-the-group-whose-members-approve-its-leave-requests-req-las-010
	 */
	public function testATeamGroupMemberApprovesButNotTheirOwnRequest(): void {
		$guard   = $this->guard();
		$request = self::request('special') + ['approverUserIds' => ['mia', 'anna']];

		$this->assertTrue($guard->check($request, 'approve', 'mia')->isAllowed());
		$this->assertFalse($guard->check($request, 'approve', 'anna')->isAllowed());
	}

	public function testATypeWithoutAnHrStepRefusesTheManagerStep(): void {
		$guard = $this->guard();

		$this->assertFalse($guard->check(self::request('special'), 'approve-manager', 'manager1')->isAllowed());
		$this->assertTrue($guard->check(self::request('special'), 'approve', 'manager1')->isAllowed());
		$this->assertTrue($guard->check(self::request('special'), 'reject', 'manager1')->isAllowed());
	}

	/**
	 * Only HR, and not the approving manager, takes the HR step (scenario: HR completes the approval).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-approval-steps/spec.md#REQ-LAS-002
	 */
	public function testOnlyHrAndNotTheApprovingManagerTakesTheHrStep(): void {
		$guard = $this->guard();
		$waiting = self::request('unpaid', 'manager-approved', decisions: [['step' => 'manager', 'decision' => 'approved', 'by' => 'manager-hr']]);

		$this->assertFalse($guard->check($waiting, 'approve', 'manager1')->isAllowed(), 'not HR');
		$this->assertFalse($guard->check($waiting, 'approve', 'manager-hr')->isAllowed(), 'HR, but the approving manager');
		$this->assertTrue($guard->check($waiting, 'approve', 'hr-ellen')->isAllowed());
		$this->assertTrue($guard->check($waiting, 'reject', 'hr-ellen')->isAllowed());
		$this->assertFalse($guard->check($waiting, 'reject', 'manager1')->isAllowed());
		$this->assertFalse($guard->check($waiting, 'approve-manager', 'hr-ellen')->isAllowed());
	}

	public function testAMemberOfTheHrGroupTakesTheHrStepAndAPlainEmployeeDoesNot(): void {
		$guard   = $this->guard();
		$waiting = self::request('unpaid', 'manager-approved', decisions: [['step' => 'manager', 'decision' => 'approved', 'by' => 'manager1']]);

		$this->assertTrue($guard->check($waiting, 'approve', 'hr-group-member')->isAllowed(), 'humaniq-hr member, not an administrator');
		$this->assertTrue($guard->check($waiting, 'reject', 'hr-group-member')->isAllowed());
		$refused = $guard->check($waiting, 'approve', 'employee1');
		$this->assertFalse($refused->isAllowed(), 'neither HR nor an administrator');
		$this->assertSame('Alleen HR mag deze stap nemen.', $refused->getMessage());
		$this->assertFalse($guard->check($waiting, 'reject', 'employee1')->isAllowed());
	}

	public function testNobodyDecidesOnTheirOwnRequest(): void {
		$this->assertFalse($this->guard()->check(self::request('special'), 'approve', 'anna')->isAllowed());
	}

	public function testUnreadableTypesApproveNothing(): void {
		$guard = $this->guard(typesThrow: true);

		$this->assertFalse($guard->check(self::request('special'), 'approve', 'manager1')->isAllowed());
		$this->assertFalse($guard->check(self::request('unpaid'), 'approve-manager', 'manager1')->isAllowed());
		$this->assertTrue($guard->check(self::request('special'), 'reject', 'manager1')->isAllowed(), 'a rejection needs no type');
	}

	public function testAnUnknownTypeNeedsNoHrStep(): void {
		$guard = $this->guard();

		$this->assertTrue($guard->check(self::request('no-such-type'), 'approve', 'manager1')->isAllowed());
		$this->assertFalse($guard->check(self::request('no-such-type'), 'approve-manager', 'manager1')->isAllowed());
	}

	public function testUnreadableDecisionsNameNoApprovingManager(): void {
		$waiting = self::request('unpaid', 'manager-approved');
		$waiting['decisions'] = 'garbled';

		$this->assertTrue($this->guard()->check($waiting, 'approve', 'manager-hr')->isAllowed());
	}
}
