<?php

/**
 * Unit tests for RecurringAllowanceStampListener.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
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
 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\RecurringAllowanceStampListener;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The drafter, the employee's account and the administration on a recurring allowance.
 */
#[CoversClass(\OCA\Humaniq\Listener\RecurringAllowanceStampListener::class)]
final class RecurringAllowanceStampListenerTest extends TestCase {

	/**
	 * The listener, signed in as the user, reading emp-1 (emp-broken throws).
	 *
	 * @param string $uid The signed-in user.
	 *
	 * @return RecurringAllowanceStampListener
	 */
	private function listener(string $uid = 'hr1'): RecurringAllowanceStampListener {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->method('findObjectData')->willReturnCallback(
			static function (string $id): ?array {
				if ($id === 'emp-broken') {
					throw new RuntimeException('read failed');
				}

				return ($id === 'emp-1') ? ['nextcloudUserId' => 'jansen', 'administrationId' => 'adm-1'] : ['nextcloudUserId' => ''];
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new RecurringAllowanceStampListener($gateway, $session, new NullLogger());
	}//end listener()

	/**
	 * An allowance entity.
	 *
	 * @param array<string, mixed> $payload The allowance.
	 *
	 * @return ObjectEntity
	 */
	private static function entity(array $payload): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setSchema('RecurringAllowance');
		$entity->setObject($payload);
		$entity->setUuid('ra-1');
		return $entity;
	}//end entity()

	/**
	 * A new allowance gets the signed-in drafter, the employee's account and administration.
	 *
	 * @return void
	 */
	public function testANewAllowanceIsStamped(): void {
		$event = new ObjectCreatingEvent(self::entity(['employeeId' => 'emp-1', 'proposedBy' => 'someone-else']));
		$this->listener()->handle($event);

		self::assertSame(['proposedBy' => 'hr1', 'userId' => 'jansen', 'administrationId' => 'adm-1'], $event->getModifiedData());
	}//end testANewAllowanceIsStamped()

	/**
	 * An unreadable or unknown employee stamps only the drafter.
	 *
	 * @return void
	 */
	public function testAnUnreadableEmployeeStampsOnlyTheDrafter(): void {
		foreach (['emp-broken', 'emp-unknown', ''] as $employeeId) {
			$event = new ObjectCreatingEvent(self::entity(['employeeId' => $employeeId]));
			$this->listener()->handle($event);

			self::assertSame(['proposedBy' => 'hr1'], $event->getModifiedData(), $employeeId);
		}
	}//end testAnUnreadableEmployeeStampsOnlyTheDrafter()

	/**
	 * An update keeps the original drafter and writes only what changed.
	 *
	 * @return void
	 */
	public function testAnUpdateKeepsTheDrafterAndWritesOnlyChanges(): void {
		$event = new ObjectUpdatingEvent(
			self::entity(['employeeId' => 'emp-1', 'proposedBy' => 'attacker', 'userId' => 'jansen', 'administrationId' => 'adm-old']),
			self::entity(['employeeId' => 'emp-1', 'proposedBy' => 'hr0'])
		);
		$this->listener()->handle($event);

		self::assertSame(['administrationId' => 'adm-1', 'proposedBy' => 'hr0'], $event->getModifiedData());
	}//end testAnUpdateKeepsTheDrafterAndWritesOnlyChanges()

	/**
	 * An update that already carries every stamp writes nothing; a stored
	 * allowance without a drafter leaves proposedBy alone.
	 *
	 * @return void
	 */
	public function testAnUnchangedUpdateWritesNothing(): void {
		$event = new ObjectUpdatingEvent(
			self::entity(['employeeId' => 'emp-1', 'proposedBy' => 'hr7', 'userId' => 'jansen', 'administrationId' => 'adm-1']),
			self::entity(['employeeId' => 'emp-1'])
		);
		$this->listener()->handle($event);

		self::assertSame([], $event->getModifiedData());
	}//end testAnUnchangedUpdateWritesNothing()

}//end class
