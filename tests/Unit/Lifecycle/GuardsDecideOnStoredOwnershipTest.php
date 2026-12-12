<?php

/**
 * Humaniq lifecycle guards decide on the stored object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Lifecycle;

use OCA\Humaniq\Lifecycle\HandoffReleaseGuard;
use OCA\Humaniq\Lifecycle\NoSelfApprovalGuard;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Lifecycle\LifecycleGuardContext;
use PHPUnit\Framework\TestCase;

/**
 * A payload cannot change who an object belongs to in order to pass a guard.
 *
 * @spec openregister:openspec/changes/lifecycle-guards-see-the-stored-object/tasks.md#2.1
 */
class GuardsDecideOnStoredOwnershipTest extends TestCase {

	/**
	 * Build a guard context.
	 *
	 * @param array<string, mixed> $stored   The stored object.
	 * @param array<string, mixed> $incoming The incoming payload.
	 * @param string               $action   The transition.
	 * @param string               $userId   The acting user.
	 *
	 * @return LifecycleGuardContext
	 */
	private static function transition(array $stored, array $incoming, string $action, string $userId): LifecycleGuardContext {
		$entity = new ObjectEntity();
		$entity->setUuid('obj-1');
		$entity->setObject($stored);

		return new LifecycleGuardContext(object: $incoming, stored: $entity, action: $action, userId: $userId);
	}//end transition()

	/**
	 * An employee cannot approve their own claim by blanking or renaming the claimant.
	 *
	 * @return void
	 */
	public function testAClaimantCannotRenameThemselvesOutOfTheirOwnClaim(): void {
		$stored = ['employeeId' => 'emp-anna', 'userId' => 'anna', 'status' => 'submitted'];
		$incoming = ['employeeId' => 'emp-bob', 'userId' => 'bob', 'status' => 'approved'];

		$guard = new NoSelfApprovalGuard();
		$this->assertTrue($guard->check($incoming, 'approve', 'anna')->isAllowed(), 'the payload alone would pass');
		$this->assertFalse($guard->checkTransition(self::transition($stored, $incoming, 'approve', 'anna'))->isAllowed());
		$this->assertTrue($guard->checkTransition(self::transition($stored, $incoming, 'approve', 'manager1'))->isAllowed());
	}//end testAClaimantCannotRenameThemselvesOutOfTheirOwnClaim()

	/**
	 * A proposer cannot drop their own name from a pay change to approve it.
	 *
	 * @return void
	 */
	public function testAProposerCannotDropThemselvesFromTheProposal(): void {
		$stored = ['employeeId' => 'emp-1', 'employeeUserId' => 'carla', 'proposedBy' => 'dirk'];
		$incoming = ['employeeId' => 'emp-1', 'status' => 'approved'];

		$guard = new NoSelfApprovalGuard();
		$this->assertFalse($guard->checkTransition(self::transition($stored, $incoming, 'approve', 'dirk'))->isAllowed());
	}//end testAProposerCannotDropThemselvesFromTheProposal()

	/**
	 * The compiler of a handoff cannot release it by naming someone else as compiler.
	 *
	 * @return void
	 */
	public function testTheCompilerCannotReleaseTheirOwnHandoff(): void {
		$stored = ['compiledBy' => 'erik'];
		$incoming = ['compiledBy' => 'fatima', 'status' => 'released'];

		$guard = new HandoffReleaseGuard();
		$this->assertFalse($guard->checkTransition(self::transition($stored, $incoming, 'release', 'erik'))->isAllowed());
		$this->assertTrue($guard->checkTransition(self::transition($stored, $incoming, 'release', 'fatima'))->isAllowed());
	}//end testTheCompilerCannotReleaseTheirOwnHandoff()
}//end class
