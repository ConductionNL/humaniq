<?php

/**
 * HoursRegisterOrgLookups unit tests
 *
 * The organisation lookups of the hours register gateway: the unique manager,
 * the unique cost centre and the employee behind a Nextcloud user id, run on a
 * small host class whose record reads come from a fixture.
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
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\HoursRegisterOrgLookups;
use OCA\Humaniq\Service\ManagerChainWalk;
use OCA\Humaniq\Service\OrgLookupInterface;
use OCA\Humaniq\Service\OrgResolutionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

// PHPUnit covers a trait through the class that uses it, not on its own.
#[CoversClass(HoursRegisterGateway::class)]
#[UsesClass(OrgResolutionService::class)]
#[UsesClass(ManagerChainWalk::class)]
class HoursRegisterOrgLookupsTest extends TestCase {

	/**
	 * A host that mixes the trait in and serves its records from a fixture.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $records The records per schema name.
	 *
	 * @return OrgLookupInterface
	 */
	private function lookups(array $records): OrgLookupInterface {
		return new class ($records) implements OrgLookupInterface {
			use HoursRegisterOrgLookups;

			/**
			 * The shared resolver.
			 *
			 * @var OrgResolutionService
			 */
			private OrgResolutionService $orgResolution;

			/**
			 * Build the host.
			 *
			 * @param array<string, array<int, array<string, mixed>>> $records The records per schema name.
			 */
			public function __construct(private array $records) {
				$this->orgResolution = new OrgResolutionService();
			}

			/**
			 * The records of a schema.
			 *
			 * @param string $schema The schema name.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function loadAll(string $schema): array {
				return ($this->records[$schema] ?? []);
			}

			/**
			 * Not under test.
			 *
			 * @param string $schemaId The schema id.
			 *
			 * @return string
			 */
			public function resolveSchemaSlug(string $schemaId): string {
				return $schemaId;
			}
		};
	}//end lookups()

	/**
	 * One placement in one unit resolves its manager's account and its cost centre.
	 *
	 * @return void
	 */
	public function testAPlacementResolvesItsManagerAndCostCentre(): void {
		$lookups = $this->lookups(
			[
				'OrgAssignment' => [['employeeId' => 'emp-1', 'orgUnitId' => 'unit-1', 'endDate' => '']],
				'OrgUnit'       => [['id' => 'unit-1', 'managerId' => 'emp-mgr', 'costCenter' => 'CC-100']],
				'Employee'      => [['id' => 'emp-mgr', 'nextcloudUserId' => 'admin']],
			]
		);

		$this->assertSame('admin', $lookups->uniqueManagerUserIdFor('emp-1', '2026-08-21'));
		$this->assertSame('CC-100', $lookups->uniqueCostCenterFor('emp-1', '2026-08-21'));
	}//end testAPlacementResolvesItsManagerAndCostCentre()

	/**
	 * Another employee's placements never count for the asked employee.
	 *
	 * @return void
	 */
	public function testOnlyTheAskedEmployeesPlacementsCount(): void {
		$lookups = $this->lookups(
			[
				'OrgAssignment' => [
					['employeeId' => 'emp-2', 'orgUnitId' => 'unit-2', 'endDate' => ''],
					['employeeId' => ' emp-1 ', 'orgUnitId' => 'unit-1', 'endDate' => ''],
				],
				'OrgUnit'       => [
					['id' => 'unit-1', 'managerId' => 'emp-a', 'costCenter' => 'CC-1'],
					['id' => 'unit-2', 'managerId' => 'emp-b', 'costCenter' => 'CC-2'],
				],
				'Employee'      => [
					['id' => 'emp-a', 'nextcloudUserId' => 'alice'],
					['id' => 'emp-b', 'nextcloudUserId' => 'bob'],
				],
			]
		);

		$this->assertSame('alice', $lookups->uniqueManagerUserIdFor('emp-1', '2026-08-21'));
		$this->assertSame('CC-1', $lookups->uniqueCostCenterFor('emp-1', '2026-08-21'));
		$this->assertSame('bob', $lookups->uniqueManagerUserIdFor('emp-2', '2026-08-21'));
	}//end testOnlyTheAskedEmployeesPlacementsCount()

	/**
	 * Two placements that lead to different managers are ambiguous, so nothing is guessed.
	 *
	 * @return void
	 */
	public function testAnAmbiguousChainResolvesToNothing(): void {
		$lookups = $this->lookups(
			[
				'OrgAssignment' => [
					['employeeId' => 'emp-1', 'orgUnitId' => 'unit-1', 'endDate' => ''],
					['employeeId' => 'emp-1', 'orgUnitId' => 'unit-2', 'endDate' => ''],
				],
				'OrgUnit'       => [
					['id' => 'unit-1', 'managerId' => 'emp-a', 'costCenter' => 'CC-1'],
					['id' => 'unit-2', 'managerId' => 'emp-b', 'costCenter' => 'CC-2'],
				],
				'Employee'      => [
					['id' => 'emp-a', 'nextcloudUserId' => 'alice'],
					['id' => 'emp-b', 'nextcloudUserId' => 'bob'],
				],
			]
		);

		$this->assertNull($lookups->uniqueManagerUserIdFor('emp-1', '2026-08-21'));
		$this->assertNull($lookups->uniqueCostCenterFor('emp-1', '2026-08-21'));
	}//end testAnAmbiguousChainResolvesToNothing()

	/**
	 * An employee with no placement resolves to nothing.
	 *
	 * @return void
	 */
	public function testAnEmployeeWithoutPlacementResolvesToNothing(): void {
		$lookups = $this->lookups(['OrgUnit' => [['id' => 'unit-1', 'managerId' => 'emp-a', 'costCenter' => 'CC-1']]]);

		$this->assertNull($lookups->uniqueManagerUserIdFor('emp-1', '2026-08-21'));
		$this->assertNull($lookups->uniqueCostCenterFor('emp-1', '2026-08-21'));
	}//end testAnEmployeeWithoutPlacementResolvesToNothing()

	/**
	 * The employee behind a Nextcloud user id is found by its account link.
	 *
	 * @return void
	 */
	public function testTheEmployeeIsFoundByItsNextcloudUserId(): void {
		$lookups = $this->lookups(
			[
				'Employee' => [
					['id' => 'emp-1', 'nextcloudUserId' => 'alice'],
					['id' => 'emp-2', 'nextcloudUserId' => ' bob '],
				],
			]
		);

		$this->assertSame(['id' => 'emp-1', 'nextcloudUserId' => 'alice'], $lookups->findEmployeeByUserId('alice'));
		$this->assertSame('emp-2', ($lookups->findEmployeeByUserId('bob')['id'] ?? null));
		$this->assertNull($lookups->findEmployeeByUserId('carol'));
	}//end testTheEmployeeIsFoundByItsNextcloudUserId()

	/**
	 * A blank user id never matches an employee without an account link.
	 *
	 * @return void
	 */
	public function testABlankUserIdFindsNoEmployee(): void {
		$lookups = $this->lookups(['Employee' => [['id' => 'emp-1']]]);

		$this->assertNull($lookups->findEmployeeByUserId(''));
		$this->assertNull($lookups->findEmployeeByUserId('   '));
	}//end testABlankUserIdFindsNoEmployee()
}//end class
