<?php

/**
 * Unit test for DecidesOnStoredOwnership.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Lifecycle;

use OCA\Humaniq\Lifecycle\DecidesOnStoredOwnership;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Lifecycle\GuardResult;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use PHPUnit\Framework\TestCase;

/**
 * A transition is checked on the ownership the stored object has, never on what the payload says.
 */
class DecidesOnStoredOwnershipTest extends TestCase {

	/**
	 * A guard that records the object, action and user `check()` was asked about.
	 *
	 * @return object
	 */
	private function guard(): object {
		return new class {
			use DecidesOnStoredOwnership;

			/** @var array<string, mixed>|null */
			public ?array $asked = null;

			protected function storedOwnershipFields(): array
			{
				return ['employeeId', 'ownerId'];
			}

			public function check(array $object, string $action, string $userId): GuardResult
			{
				$this->asked = ['object' => $object, 'action' => $action, 'userId' => $userId];

				return GuardResult::allow();
			}
		};
	}//end guard()

	/**
	 * A transition context.
	 *
	 * @param array<string, mixed> $stored   The stored object data.
	 * @param array<string, mixed> $incoming The payload.
	 *
	 * @return LifecycleGuardContext
	 */
	private function context(array $stored, array $incoming): LifecycleGuardContext {
		$entity = new ObjectEntity();
		$entity->setUuid('obj-1');
		$entity->setObject($stored);

		return new LifecycleGuardContext(object: $incoming, stored: $entity, action: 'approve', userId: 'alice');
	}//end context()

	/**
	 * A payload that swaps the owner is overruled by the stored owner.
	 *
	 * @return void
	 */
	public function testThePayloadCannotSwapTheStoredOwner(): void {
		$guard = $this->guard();

		$result = $guard->checkTransition($this->context(['employeeId' => 'emp-1', 'ownerId' => 'bob'], ['employeeId' => 'emp-9', 'ownerId' => 'alice', 'note' => 'x']));

		$this->assertTrue($result->isAllowed());
		$this->assertEqualsCanonicalizing(['employeeId' => 'emp-1', 'ownerId' => 'bob', 'note' => 'x'], $guard->asked['object']);
		$this->assertSame('approve', $guard->asked['action']);
		$this->assertSame('alice', $guard->asked['userId']);
	}//end testThePayloadCannotSwapTheStoredOwner()

	/**
	 * A payload cannot supply an ownership field the stored object lacks.
	 *
	 * @return void
	 */
	public function testThePayloadCannotSupplyAMissingOwner(): void {
		$guard = $this->guard();

		$guard->checkTransition($this->context(['employeeId' => 'emp-1'], ['employeeId' => 'emp-9', 'ownerId' => 'alice']));

		$this->assertSame(['employeeId' => 'emp-1'], $guard->asked['object'], 'the payload\'s ownerId is dropped because nothing is stored for it');
	}//end testThePayloadCannotSupplyAMissingOwner()
}//end class
