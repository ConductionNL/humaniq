<?php

/**
 * LeaveApproverStampListener unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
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

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\LeaveApproverStampListener;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\LeaveApproverGroups;
use OCA\Humaniq\Service\OrgLookups;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Humaniq\Service\LeaveApproverQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The approvers of a team group are stamped on a leave request, whatever the client sent.
 */
#[CoversClass(LeaveApproverStampListener::class)]
#[UsesClass(LeaveApproverQuery::class)]
class LeaveApproverStampListenerTest extends TestCase {

	/**
	 * The listener over stubbed lookups.
	 *
	 * @param string               $slug       The slug the gateway gives the saved schema.
	 * @param list<string>|null    $approvers  The approvers the group resolution gives, or null for a failure.
	 * @param bool                 $complete   Whether the org lookups were read to the end.
	 *
	 * @return LeaveApproverStampListener
	 */
	private function listener(string $slug = 'LeaveRequest', ?array $approvers = ['mia', 'mo'], bool $complete = true): LeaveApproverStampListener {
		$gateway = $this->createStub(HoursRegisterGateway::class);
		$gateway->method('resolveSchemaSlug')->willReturn($slug);
		$org = $this->createStub(OrgLookups::class);
		$org->method('readFor')->willReturn(['assignments' => [], 'units' => [], 'employees' => [], 'complete' => $complete]);
		$groups = $this->createStub(LeaveApproverGroups::class);
		if ($approvers === null) {
			$groups->method('approversOf')->willThrowException(new \RuntimeException('group service down'));
		} else {
			$groups->method('approversOf')->willReturn($approvers);
		}

		return new LeaveApproverStampListener(gateway: $gateway, org: $org, groups: $groups, logger: new NullLogger());
	}//end listener()

	/**
	 * An entity with the payload.
	 *
	 * @param array<string, mixed> $data The payload.
	 *
	 * @return ObjectEntity
	 */
	private function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('leave-1');
		$entity->setSchema('12');
		$entity->setObject($data);

		return $entity;
	}//end entity()

	/**
	 * A created request gets its team group's members, and a forged list is replaced.
	 *
	 * @return void
	 */
	public function testACreatedRequestGetsTheGroupMembersAndAForgedListIsReplaced(): void {
		$event = new ObjectCreatingEvent($this->entity(['employeeId' => 'emp-a', 'approverUserIds' => ['mallory']]));
		$this->listener()->handle($event);

		self::assertSame(['mia', 'mo'], $event->getModifiedData()['approverUserIds']);
	}//end testACreatedRequestGetsTheGroupMembersAndAForgedListIsReplaced()

	/**
	 * An update is judged on the stored employee, not on the employee the write names.
	 *
	 * @return void
	 */
	public function testAnUpdateKeepsTheStoredEmployeeAndKeepsOtherModifiedData(): void {
		$gateway = $this->createStub(HoursRegisterGateway::class);
		$gateway->method('resolveSchemaSlug')->willReturn('LeaveRequest');
		$org = $this->createMock(OrgLookups::class);
		$org->method('readFor')->willReturn(['assignments' => [], 'units' => [], 'employees' => [], 'complete' => true]);
		$org->expects(self::once())->method('readFor')->with('emp-stored');
		$groups = $this->createStub(LeaveApproverGroups::class);
		$groups->method('approversOf')->willReturn(['mia']);
		$listener = new LeaveApproverStampListener(gateway: $gateway, org: $org, groups: $groups, logger: new NullLogger());

		$event = new ObjectUpdatingEvent($this->entity(['employeeId' => 'emp-other']), $this->entity(['employeeId' => 'emp-stored']));
		$event->setModifiedData(['status' => 'submitted']);
		$listener->handle($event);

		self::assertSame(['status' => 'submitted', 'approverUserIds' => ['mia']], $event->getModifiedData());
	}//end testAnUpdateKeepsTheStoredEmployeeAndKeepsOtherModifiedData()

	/**
	 * A failed or cut-off resolution stamps nobody, and another schema is left alone.
	 *
	 * @return void
	 */
	public function testFailuresStampNobodyAndOtherSchemasAreLeftAlone(): void {
		$failed = new ObjectCreatingEvent($this->entity(['employeeId' => 'emp-a']));
		$this->listener(approvers: null)->handle($failed);
		self::assertSame([], $failed->getModifiedData()['approverUserIds']);

		$cut = new ObjectCreatingEvent($this->entity(['employeeId' => 'emp-a']));
		$this->listener(complete: false)->handle($cut);
		self::assertSame([], $cut->getModifiedData()['approverUserIds']);

		$other = new ObjectCreatingEvent($this->entity(['employeeId' => 'emp-a']));
		$this->listener(slug: 'Timesheet')->handle($other);
		self::assertArrayNotHasKey('approverUserIds', $other->getModifiedData());
	}//end testFailuresStampNobodyAndOtherSchemasAreLeftAlone()
}//end class
