<?php

/**
 * HoursRegisterGateway unit tests
 *
 * The shared plumbing the hours-process listeners stand on: object load
 * (with id echo), filtered queries, the org-chain index shapes, the
 * account-link Employee lookup, and slug resolution — including the
 * unresolvable/'' degradations the listeners' no-op paths depend on.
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

use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeSchemaMapper;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * Reads, writes, index shapes and degradations of the gateway.
 */
class HoursRegisterGatewayTest extends TestCase {

	/**
	 * The in-memory register.
	 *
	 * @var FakeObjectStore
	 */
	private FakeObjectStore $store;

	/**
	 * The subject.
	 *
	 * @var HoursRegisterGateway
	 */
	private HoursRegisterGateway $gateway;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new FakeObjectStore();

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');

		$this->gateway = new HoursRegisterGateway(
			container: new FakeContainer([
				'OCA\OpenRegister\Service\ObjectService' => $this->store,
				'OCA\OpenRegister\Db\SchemaMapper' => new FakeSchemaMapper(),
			]),
			settingsService: $settings,
			orgResolution: new OrgResolutionService()
		);
	}//end setUp()

	/**
	 * findObjectData returns the payload with the uuid echoed as id, and
	 * null for a missing object.
	 *
	 * @return void
	 */
	public function testFindObjectDataEchoesIdAndDegradesToNull(): void {
		$this->store->seed('Timesheet', 'ts-1', ['period' => '2026-05']);

		$data = $this->gateway->findObjectData('ts-1', 'Timesheet');
		$this->assertSame('2026-05', $data['period']);
		$this->assertSame('ts-1', $data['id']);

		$this->assertNull($this->gateway->findObjectData('ts-gone', 'Timesheet'));
	}//end testFindObjectDataEchoesIdAndDegradesToNull()

	/**
	 * findFiltered applies top-level equality and save() round-trips.
	 *
	 * @return void
	 */
	public function testFindFilteredAndSaveRoundTrip(): void {
		$this->gateway->save(['employeeId' => 'e1', 'period' => '2026-05'], 'Timesheet', 'ts-1');
		$this->gateway->save(['employeeId' => 'e1', 'period' => '2026-06'], 'Timesheet', 'ts-2');
		$this->gateway->save(['employeeId' => 'e2', 'period' => '2026-05'], 'Timesheet', 'ts-3');

		$matches = $this->gateway->findFiltered('Timesheet', ['employeeId' => 'e1', 'period' => '2026-05']);
		$this->assertCount(1, $matches);
		$this->assertSame('ts-1', $matches[0]['id']);
	}//end testFindFilteredAndSaveRoundTrip()

	/**
	 * A read as the caller pages through every row, so a busy object is not
	 * cut off at the lookup limit of one page.
	 *
	 * @return void
	 */
	public function testACallerScopedReadPagesPastTheLookupLimit(): void {
		for ($i = 0; $i < 1203; $i++) {
			$this->store->seed('TimeEntry', 'te-'.$i, ['domainObjectRef' => 'case-1', 'hours' => 1]);
		}

		$this->store->seed('TimeEntry', 'te-other', ['domainObjectRef' => 'case-2', 'hours' => 1]);

		$this->assertCount(1203, $this->gateway->findFiltered('TimeEntry', ['domainObjectRef' => 'case-1'], true));
	}//end testACallerScopedReadPagesPastTheLookupLimit()

	/**
	 * A whole-register read pages through every row too, and stops at
	 * MAX_ROWS.
	 *
	 * @return void
	 */
	public function testAWholeRegisterReadPagesPastTheLookupLimit(): void {
		for ($i = 0; $i < 1203; $i++) {
			$this->store->seed('OrgAssignment', 'as-'.$i, ['employeeId' => 'emp-'.$i]);
		}

		$rows = $this->gateway->loadAll('OrgAssignment');

		$this->assertCount(1203, $rows);
		$this->assertSame('as-1202', $rows[1202]['id']);
		$this->assertCount(1203, $this->gateway->findFiltered('OrgAssignment', []));
		$this->assertSame(100000, HoursRegisterGateway::MAX_ROWS);
	}//end testAWholeRegisterReadPagesPastTheLookupLimit()

	/**
	 * A row that converts to nothing is left out of a page, a real row is kept.
	 *
	 * @return void
	 */
	public function testARowThatConvertsToNothingIsLeftOutOfAPage(): void {
		$method = new \ReflectionMethod(HoursRegisterGateway::class, 'nonEmptyRows');
		$rows = $method->invoke($this->gateway, ['not a row', ['id' => 'a', 'hours' => 2]]);

		$this->assertSame([['id' => 'a', 'hours' => 2]], $rows);
	}//end testARowThatConvertsToNothingIsLeftOutOfAPage()

	/**
	 * delete() removes the object from the register.
	 *
	 * @return void
	 */
	public function testDeleteRemovesTheObject(): void {
		$this->gateway->save(['payrollRunId' => 'run-5', 'kind' => 'skipped'], 'PayrollRunFinding', 'f-1');
		$this->gateway->delete('f-1', 'PayrollRunFinding');

		$this->assertNull($this->gateway->findObjectData('f-1', 'PayrollRunFinding'));
	}//end testDeleteRemovesTheObject()

	/**
	 * The chain lookups resolve manager / cost centre through the SAME
	 * OrgResolutionService the audit uses, with the never-guessed
	 * unique-or-null posture; the account-link lookup finds the matching
	 * Employee (or null).
	 *
	 * @return void
	 */
	public function testChainLookupsAndAccountLinkLookup(): void {
		$this->store->seed('Employee', 'emp-1', ['nextcloudUserId' => 'admin']);
		$this->store->seed('Employee', 'emp-9', ['nextcloudUserId' => 'manager1']);
		$this->store->seed('OrgAssignment', 'as-1', ['employeeId' => 'emp-1', 'orgUnitId' => 'unit-1', 'endDate' => '']);
		$this->store->seed('OrgAssignment', 'as-2', ['employeeId' => 'emp-2', 'orgUnitId' => 'unit-2', 'endDate' => '']);
		$this->store->seed('OrgUnit', 'unit-1', ['managerId' => 'emp-9', 'costCenter' => 'CC-100']);

		$this->assertSame('manager1', $this->gateway->uniqueManagerUserIdFor('emp-1', '2026-08-21'));
		$this->assertSame('CC-100', $this->gateway->uniqueCostCenterFor('emp-1', '2026-08-21'));
		$this->assertNull($this->gateway->uniqueManagerUserIdFor('emp-2', '2026-08-21'), 'A dead-end chain stamps nothing.');
		$this->assertNull($this->gateway->uniqueCostCenterFor('emp-unknown', '2026-08-21'));

		$this->assertSame('emp-1', $this->gateway->findEmployeeByUserId('admin')['id']);
		$this->assertNull($this->gateway->findEmployeeByUserId('nobody'));
		$this->assertNull($this->gateway->findEmployeeByUserId(''));
	}//end testChainLookupsAndAccountLinkLookup()

	/**
	 * Slug resolution echoes the mapper's slug and degrades to '' for an
	 * empty id — the listeners' schema gates depend on both.
	 *
	 * @return void
	 */
	public function testSlugResolutionAndDegradation(): void {
		$this->assertSame('TimeEntry', $this->gateway->resolveSchemaSlug('TimeEntry'));
		$this->assertSame('', $this->gateway->resolveSchemaSlug(''));
	}//end testSlugResolutionAndDegradation()

	/**
	 * Build a gateway over an arbitrary ObjectService double, WITHOUT a
	 * SchemaMapper registration (its absence is one of the degradations
	 * under test).
	 *
	 * @param object $store The ObjectService double.
	 *
	 * @return HoursRegisterGateway The subject.
	 */
	private function gatewayWith(object $store): HoursRegisterGateway {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');

		return new HoursRegisterGateway(
			container: new FakeContainer(['OCA\OpenRegister\Service\ObjectService' => $store]),
			settingsService: $settings,
			orgResolution: new OrgResolutionService()
		);
	}//end gatewayWith()

	/**
	 * findObjectData degrades a THROWING find to null, and echoes the uuid
	 * ONLY when the payload does not already carry an id. (An entity whose
	 * payload is not an array cannot be produced through the real
	 * ObjectEntity — its getObject() always answers an array — so that
	 * defensive branch is deliberately not fabricated here.)
	 *
	 * @return void
	 */
	public function testFindObjectDataDegradationAndIdEcho(): void {
		$store = new class extends FakeObjectStore {

			/**
			 * {@inheritDoc}
			 */
			public function find(
				int|string $id,
				?ObjectFindOptions $options = null,
				bool $_rbac = true,
				bool $_multitenancy = true
			): ?\OCA\OpenRegister\Db\ObjectEntity {
				$_extend = $options?->extend ?? [];
				$files = $options?->files ?? false;
				$register = $options?->register;
				$schema = $options?->schema;
				if ((string)$id === 'ts-throw') {
					throw new \RuntimeException('register down');
				}

				$entity = new \OCA\OpenRegister\Db\ObjectEntity();
				$entity->setUuid((string)$id);
				$entity->setSchema((string)$schema);
				$entity->setObject(['period' => '2026-05']);

				return $entity;
			}//end find()

		};
		$gateway = $this->gatewayWith($store);

		$this->assertNull($gateway->findObjectData('ts-throw', 'Timesheet'), 'A throwing find degrades to null.');

		$data = $gateway->findObjectData('ts-noid', 'Timesheet');
		$this->assertSame('ts-noid', $data['id'], 'The uuid is echoed into a payload that lacks an id.');
	}//end testFindObjectDataDegradationAndIdEcho()

	/**
	 * A missing SchemaMapper degrades slug resolution to '' — the listeners
	 * then treat the object as a foreign schema rather than crashing.
	 *
	 * @return void
	 */
	public function testMissingSchemaMapperDegradesSlugToEmpty(): void {
		$gateway = $this->gatewayWith(new FakeObjectStore());

		$this->assertSame('', $gateway->resolveSchemaSlug('Timesheet'));
	}//end testMissingSchemaMapperDegradesSlugToEmpty()

	/**
	 * findFiltered RE-CHECKS the filters in PHP: a store whose pushed-down
	 * filter grammar drifted (returns everything) is caught by the belt-and-
	 * braces re-check, and rows arriving as jsonSerializable objects or
	 * garbage are unwrapped/dropped by toArray().
	 *
	 * @return void
	 */
	public function testFindFilteredReChecksInPhpAndUnwrapsObjectRows(): void {
		$store = new class extends FakeObjectStore {

			/**
			 * {@inheritDoc}
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				// A drifted filter grammar: the filters are IGNORED.
				return [
					['id' => 'ts-1', 'employeeId' => 'e1', 'period' => '2026-05'],
					['id' => 'ts-2', 'employeeId' => 'e2', 'period' => '2026-05'],
					new class implements \JsonSerializable {

						/**
						 * @return array<string, mixed>
						 */
						public function jsonSerialize(): array {
							return ['id' => 'ts-3', 'employeeId' => 'e1', 'period' => '2026-05'];
						}//end jsonSerialize()

					},
					17,
				];
			}//end findAll()

		};
		$gateway = $this->gatewayWith($store);

		$matches = $gateway->findFiltered('Timesheet', ['employeeId' => 'e1']);

		$ids = array_map(static fn (array $row): string => (string)$row['id'], $matches);
		$this->assertSame(['ts-1', 'ts-3'], $ids, 'e2 is dropped by the PHP re-check; the object row is unwrapped; the garbage row is dropped.');
	}//end testFindFilteredReChecksInPhpAndUnwrapsObjectRows()

	/**
	 * A unit manager placed in their own unit is stamped with the manager
	 * of the unit above, never with their own account.
	 *
	 * @return void
	 */
	public function testTheStampOfAUnitManagerNamesTheManagerAboveThem(): void {
		$this->store->seed('Employee', 'emp-sanne', ['nextcloudUserId' => 'sanne']);
		$this->store->seed('Employee', 'emp-pieter', ['nextcloudUserId' => 'pieter']);
		$this->store->seed('OrgUnit', 'unit-consultancy', ['managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie']);
		$this->store->seed('OrgUnit', 'unit-directie', ['managerId' => 'emp-pieter']);
		$this->store->seed('OrgAssignment', 'as-sanne', ['employeeId' => 'emp-sanne', 'orgUnitId' => 'unit-consultancy', 'endDate' => '']);

		$this->assertSame('pieter', $this->gateway->uniqueManagerUserIdFor('emp-sanne', '2026-11-02'));
	}//end testTheStampOfAUnitManagerNamesTheManagerAboveThem()

	/**
	 * The stamp never names a manager from another administration: the
	 * climb stops at the placement unit's administration.
	 *
	 * @return void
	 */
	public function testTheStampDoesNotClimbIntoAnotherAdministration(): void {
		$this->store->seed('Employee', 'emp-sanne', ['nextcloudUserId' => 'sanne']);
		$this->store->seed('Employee', 'emp-pieter', ['nextcloudUserId' => 'pieter']);
		$this->store->seed('OrgUnit', 'unit-consultancy', ['managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie', 'administrationId' => 'ADM-1']);
		$this->store->seed('OrgUnit', 'unit-directie', ['managerId' => 'emp-pieter', 'administrationId' => 'ADM-2']);
		$this->store->seed('OrgAssignment', 'as-sanne', ['employeeId' => 'emp-sanne', 'orgUnitId' => 'unit-consultancy', 'endDate' => '']);

		$this->assertNull($this->gateway->uniqueManagerUserIdFor('emp-sanne', '2026-11-02'));
	}//end testTheStampDoesNotClimbIntoAnotherAdministration()

	/**
	 * A placement unit without an administration takes the employee's own
	 * administration as the boundary, so the stamp stays empty.
	 *
	 * @return void
	 */
	public function testTheStampUsesTheEmployeeAdministrationWhenTheUnitHasNone(): void {
		$this->store->seed('Employee', 'emp-sanne', ['nextcloudUserId' => 'sanne', 'administrationId' => 'ADM-1']);
		$this->store->seed('Employee', 'emp-pieter', ['nextcloudUserId' => 'pieter', 'administrationId' => 'ADM-2']);
		$this->store->seed('OrgUnit', 'unit-consultancy', ['managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie']);
		$this->store->seed('OrgUnit', 'unit-directie', ['managerId' => 'emp-pieter', 'administrationId' => 'ADM-2']);
		$this->store->seed('OrgAssignment', 'as-sanne', ['employeeId' => 'emp-sanne', 'orgUnitId' => 'unit-consultancy', 'endDate' => '']);

		$this->assertNull($this->gateway->uniqueManagerUserIdFor('emp-sanne', '2026-11-02'));
	}//end testTheStampUsesTheEmployeeAdministrationWhenTheUnitHasNone()

	/**
	 * The stamp names only a manager whose own Employee record is in the
	 * employee's administration, and no manager from a unit of another
	 * administration.
	 *
	 * @return void
	 */
	public function testTheStampNamesOnlyAManagerInTheEmployeeAdministration(): void {
		$this->store->seed('Employee', 'emp-sanne', ['nextcloudUserId' => 'sanne', 'administrationId' => 'ADM-1']);
		$this->store->seed('Employee', 'emp-pieter', ['nextcloudUserId' => 'pieter', 'administrationId' => 'ADM-2']);
		$this->store->seed('OrgUnit', 'unit-consultancy', ['managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie', 'administrationId' => 'ADM-1']);
		$this->store->seed('OrgUnit', 'unit-directie', ['managerId' => 'emp-pieter', 'administrationId' => 'ADM-1']);
		$this->store->seed('OrgUnit', 'unit-extern', ['managerId' => 'emp-pieter', 'administrationId' => 'ADM-2']);
		$this->store->seed('OrgAssignment', 'as-sanne', ['employeeId' => 'emp-sanne', 'orgUnitId' => 'unit-consultancy', 'endDate' => '']);
		$this->store->seed('OrgAssignment', 'as-tim', ['employeeId' => 'emp-tim', 'orgUnitId' => 'unit-extern', 'endDate' => '']);
		$this->store->seed('Employee', 'emp-tim', ['nextcloudUserId' => 'tim', 'administrationId' => 'ADM-1']);

		$this->assertNull($this->gateway->uniqueManagerUserIdFor('emp-sanne', '2026-11-03'));
		$this->assertNull($this->gateway->uniqueManagerUserIdFor('emp-tim', '2026-11-03'));
	}//end testTheStampNamesOnlyAManagerInTheEmployeeAdministration()

}//end class
