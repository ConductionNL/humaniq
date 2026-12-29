<?php

/**
 * Tests for ManagerChainWalk, the climb from a placement unit to the employee's manager.
 *
 * Pins the first manager found who is not the employee, and each way the walk dead-ends:
 * an unmanaged unit, a manager without an account, a loop in the tree, a dangling parent
 * and every crossing of the boundary administration.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/specs/mss-team-scope/spec.md#Requirement:-The-approval-carrying-schemas-SHALL-gain-an-optional-denormalized-managerUserId-scoping-property-(REQ-MSS-001)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ManagerChainWalk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * ManagerChainWalk finds the first manager up the unit tree who is not the employee.
 */
#[CoversClass(ManagerChainWalk::class)]
class ManagerChainWalkTest extends TestCase {

	/**
	 * A chain for employee e1 (account "ann") over the given units and employees.
	 *
	 * @param array<string, array<string, mixed>> $units     The units by id.
	 * @param array<string, array<string, mixed>> $employees The employees by id.
	 * @param string                              $admin     The employee's own administration.
	 *
	 * @return array<string, mixed>
	 */
	private function chain(array $units, array $employees, string $admin = ''): array {
		return [
			'employeeId'          => 'e1',
			'ownUserId'           => 'ann',
			'ownAdministrationId' => $admin,
			'unitsById'           => $units,
			'employeesById'       => $employees,
		];
	}//end chain()

	/**
	 * The manager of the placement unit is found when that is someone else.
	 *
	 * @return void
	 */
	public function testTheUnitsOwnManagerIsFound(): void {
		$chain = $this->chain(
			['u1' => ['managerId' => 'e2']],
			['e2' => ['nextcloudUserId' => 'bob']]
		);

		$this->assertSame('bob', (new ManagerChainWalk())->managerOf(unitId: 'u1', chain: $chain));
	}//end testTheUnitsOwnManagerIsFound()

	/**
	 * An employee who manages their own unit is skipped: the walk goes on to the parent unit.
	 *
	 * @return void
	 */
	public function testTheEmployeeIsSkippedAndTheParentsManagerIsTaken(): void {
		$chain = $this->chain(
			['u1' => ['managerId' => 'e1', 'parentUnitId' => 'u2'], 'u2' => ['managerId' => 'e3']],
			['e1' => ['nextcloudUserId' => 'ann'], 'e3' => ['nextcloudUserId' => 'cas']]
		);

		$this->assertSame('cas', (new ManagerChainWalk())->managerOf(unitId: 'u1', chain: $chain));
	}//end testTheEmployeeIsSkippedAndTheParentsManagerIsTaken()

	/**
	 * Another employee record with the employee's own account counts as the employee too.
	 *
	 * @return void
	 */
	public function testAnotherRecordWithTheSameAccountIsTheEmployeeToo(): void {
		$chain = $this->chain(
			['u1' => ['managerId' => 'e9', 'parentUnitId' => 'u2'], 'u2' => ['managerId' => 'e3']],
			['e9' => ['nextcloudUserId' => 'ann'], 'e3' => ['nextcloudUserId' => 'cas']]
		);

		$this->assertSame('cas', (new ManagerChainWalk())->managerOf(unitId: 'u1', chain: $chain));
	}//end testAnotherRecordWithTheSameAccountIsTheEmployeeToo()

	/**
	 * The walk dead-ends on a unit without a manager that has no parent, and on a dangling parent.
	 *
	 * @return void
	 */
	public function testAnUnmanagedRootAndADanglingParentFindNobody(): void {
		$walk = new ManagerChainWalk();

		$root = $this->chain(['u1' => ['managerId' => '']], []);
		$this->assertNull($walk->managerOf(unitId: 'u1', chain: $root));

		$dangling = $this->chain(['u1' => ['managerId' => 'e1', 'parentUnitId' => 'gone']], ['e1' => ['nextcloudUserId' => 'ann']]);
		$this->assertNull($walk->managerOf(unitId: 'u1', chain: $dangling));

		$this->assertNull($walk->managerOf(unitId: 'missing', chain: $root));
	}//end testAnUnmanagedRootAndADanglingParentFindNobody()

	/**
	 * A manager who cannot be resolved, or who has no account, gives no account.
	 *
	 * @return void
	 */
	public function testAManagerWithoutAnAccountFindsNobody(): void {
		$walk = new ManagerChainWalk();

		$unresolved = $this->chain(['u1' => ['managerId' => 'e2']], []);
		$this->assertNull($walk->managerOf(unitId: 'u1', chain: $unresolved));

		$noAccount = $this->chain(['u1' => ['managerId' => 'e2']], ['e2' => ['nextcloudUserId' => '  ']]);
		$this->assertNull($walk->managerOf(unitId: 'u1', chain: $noAccount));
	}//end testAManagerWithoutAnAccountFindsNobody()

	/**
	 * A loop in the unit tree ends the walk instead of running for ever.
	 *
	 * @return void
	 */
	public function testALoopInTheTreeEndsTheWalk(): void {
		$chain = $this->chain(
			['u1' => ['managerId' => 'e1', 'parentUnitId' => 'u2'], 'u2' => ['managerId' => 'e1', 'parentUnitId' => 'u1']],
			['e1' => ['nextcloudUserId' => 'ann']]
		);

		$this->assertNull((new ManagerChainWalk())->managerOf(unitId: 'u1', chain: $chain));
	}//end testALoopInTheTreeEndsTheWalk()

	/**
	 * A placement unit in another administration than the employee's resolves no manager.
	 *
	 * @return void
	 */
	public function testAPlacementInAnotherAdministrationResolvesNoManager(): void {
		$chain = $this->chain(
			['u1' => ['managerId' => 'e2', 'administrationId' => 'adm-b']],
			['e2' => ['nextcloudUserId' => 'bob', 'administrationId' => 'adm-b']],
			'adm-a'
		);

		$this->assertNull((new ManagerChainWalk())->managerOf(unitId: 'u1', chain: $chain));
	}//end testAPlacementInAnotherAdministrationResolvesNoManager()

	/**
	 * The climb stops at a unit above the placement that lies outside the boundary administration.
	 *
	 * @return void
	 */
	public function testTheClimbStopsAtAUnitOutsideTheBoundary(): void {
		$chain = $this->chain(
			[
				'u1' => ['managerId' => 'e1', 'parentUnitId' => 'u2', 'administrationId' => 'adm-a'],
				'u2' => ['managerId' => 'e3', 'administrationId' => 'adm-b'],
			],
			['e1' => ['nextcloudUserId' => 'ann'], 'e3' => ['nextcloudUserId' => 'cas', 'administrationId' => 'adm-a']],
			'adm-a'
		);

		// The parent's manager sits inside the boundary, so only the unit's own administration stops the climb.
		$this->assertNull((new ManagerChainWalk())->managerOf(unitId: 'u1', chain: $chain));
	}//end testTheClimbStopsAtAUnitOutsideTheBoundary()

	/**
	 * A manager whose own record lies outside the boundary administration is not taken.
	 *
	 * @return void
	 */
	public function testAManagerOutsideTheBoundaryIsNotTaken(): void {
		$inside  = $this->chain(
			['u1' => ['managerId' => 'e2', 'administrationId' => 'adm-a']],
			['e2' => ['nextcloudUserId' => 'bob', 'administrationId' => 'adm-a']],
			'adm-a'
		);
		$outside = $this->chain(
			['u1' => ['managerId' => 'e2', 'administrationId' => 'adm-a']],
			['e2' => ['nextcloudUserId' => 'bob', 'administrationId' => 'adm-b']],
			'adm-a'
		);

		$walk = new ManagerChainWalk();
		$this->assertSame('bob', $walk->managerOf(unitId: 'u1', chain: $inside));
		$this->assertNull($walk->managerOf(unitId: 'u1', chain: $outside));
	}//end testAManagerOutsideTheBoundaryIsNotTaken()

	/**
	 * A unit without an administration takes the employee's own as the boundary.
	 *
	 * @return void
	 */
	public function testAUnitWithoutAnAdministrationTakesTheEmployeesOwn(): void {
		$chain = $this->chain(
			['u1' => ['managerId' => 'e2']],
			['e2' => ['nextcloudUserId' => 'bob', 'administrationId' => 'adm-b']],
			'adm-a'
		);

		$this->assertNull((new ManagerChainWalk())->managerOf(unitId: 'u1', chain: $chain));
	}//end testAUnitWithoutAnAdministrationTakesTheEmployeesOwn()

	/**
	 * The administration of a row is trimmed, and empty for a row that does not resolve.
	 *
	 * @return void
	 */
	public function testAdministrationOfAndLeavesAdministration(): void {
		$walk = new ManagerChainWalk();

		$this->assertSame('adm-a', $walk->administrationOf(['administrationId' => ' adm-a ']));
		$this->assertSame('', $walk->administrationOf(null));
		$this->assertSame('', $walk->administrationOf(['name' => 'no administration']));

		$this->assertFalse($walk->leavesAdministration(row: null, administrationId: ''));
		$this->assertFalse($walk->leavesAdministration(row: ['administrationId' => 'adm-a'], administrationId: 'adm-a'));
		$this->assertTrue($walk->leavesAdministration(row: ['administrationId' => 'adm-b'], administrationId: 'adm-a'));
		$this->assertTrue($walk->leavesAdministration(row: null, administrationId: 'adm-a'));
	}//end testAdministrationOfAndLeavesAdministration()
}//end class
