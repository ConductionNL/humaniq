<?php

/**
 * OrgResolutionService unit tests
 *
 * The shared employee → active-assignment → unit chain (hours-process-
 * redesign Decision 5): manager resolution, cost-centre resolution, the
 * activeness window, and the never-guessed stamp reduction. These are the
 * SAME index shapes RuleAuditService::buildRelatedContext() feeds the
 * nl-mss-manager-consistency audit, so a behaviour drift here is a
 * stamp/audit disagreement.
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

use OCA\Humaniq\Service\OrgResolutionService;
use PHPUnit\Framework\TestCase;

/**
 * Chain resolution, vacuous hops, activeness and the stamp reduction.
 */
class OrgResolutionServiceTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var OrgResolutionService
	 */
	private OrgResolutionService $service;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->service = new OrgResolutionService();
	}//end setUp()

	/**
	 * A complete, single-placement chain: assignment → unit → manager
	 * Employee → nextcloudUserId, plus the unit's cost centre.
	 *
	 * @return void
	 */
	public function testResolvesManagerAndCostCenterThroughFullChain(): void {
		$assignments = ['emp-1' => [['orgUnitId' => 'unit-1', 'endDate' => '']]];
		$units = ['unit-1' => ['id' => 'unit-1', 'managerId' => 'emp-mgr', 'costCenter' => 'CC-100']];
		$employees = ['emp-mgr' => ['id' => 'emp-mgr', 'nextcloudUserId' => 'admin']];

		$managers = $this->service->resolveManagerUserIds('emp-1', '2026-08-21', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]);
		$this->assertSame(['admin'], $managers);
		$this->assertSame('admin', $this->service->uniqueOrNull($managers));

		$costCenters = $this->service->resolveCostCenters('emp-1', $assignments, $units, '2026-08-21');
		$this->assertSame(['CC-100'], $costCenters);
		$this->assertSame('CC-100', $this->service->uniqueOrNull($costCenters));
	}//end testResolvesManagerAndCostCenterThroughFullChain()

	/**
	 * Every missing hop resolves to NOTHING, never to an error or a guess:
	 * no assignments, dangling unit, unmanaged unit, unresolvable manager,
	 * manager without an account.
	 *
	 * @return void
	 */
	public function testVacuousWhenAnyHopIsMissing(): void {
		$date = '2026-08-21';

		// No assignments at all.
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-1', $date, ['assignments' => [], 'units' => [], 'employees' => []]));

		// Dangling unit.
		$assignments = ['emp-1' => [['orgUnitId' => 'unit-gone', 'endDate' => '']]];
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-1', $date, ['assignments' => $assignments, 'units' => [], 'employees' => []]));

		// Unmanaged unit.
		$units = ['unit-1' => ['id' => 'unit-1', 'managerId' => '']];
		$assignments = ['emp-1' => [['orgUnitId' => 'unit-1', 'endDate' => '']]];
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-1', $date, ['assignments' => $assignments, 'units' => $units, 'employees' => []]));

		// Manager Employee unresolvable.
		$units = ['unit-1' => ['id' => 'unit-1', 'managerId' => 'emp-mgr']];
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-1', $date, ['assignments' => $assignments, 'units' => $units, 'employees' => []]));

		// Manager without a Nextcloud account.
		$employees = ['emp-mgr' => ['id' => 'emp-mgr', 'nextcloudUserId' => '']];
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-1', $date, ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// Unit without a cost centre.
		$this->assertSame([], $this->service->resolveCostCenters('emp-1', $assignments, $units, $date));
	}//end testVacuousWhenAnyHopIsMissing()

	/**
	 * An expired placement contributes nothing; an open-ended or future-
	 * ending one does. A placement that has not started yet is inactive.
	 *
	 * @return void
	 */
	public function testActivenessWindowFiltersPlacements(): void {
		$units = [
			'unit-old' => ['id' => 'unit-old', 'managerId' => 'emp-old-mgr', 'costCenter' => 'CC-OLD'],
			'unit-new' => ['id' => 'unit-new', 'managerId' => 'emp-new-mgr', 'costCenter' => 'CC-NEW'],
		];
		$employees = [
			'emp-old-mgr' => ['id' => 'emp-old-mgr', 'nextcloudUserId' => 'old-manager'],
			'emp-new-mgr' => ['id' => 'emp-new-mgr', 'nextcloudUserId' => 'new-manager'],
		];
		$assignments = [
			'emp-1' => [
				['orgUnitId' => 'unit-old', 'startDate' => '2020-01-01', 'endDate' => '2024-12-31'],
				['orgUnitId' => 'unit-new', 'startDate' => '2025-01-01', 'endDate' => ''],
			],
		];

		$this->assertSame(
			['new-manager'],
			$this->service->resolveManagerUserIds('emp-1', '2026-08-21', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]),
			'An expired placement must not resolve a manager.'
		);

		// On a date inside the OLD placement, the old chain resolves instead
		// (the new one has not started).
		$this->assertSame(
			['old-manager'],
			$this->service->resolveManagerUserIds('emp-1', '2024-06-01', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]),
			'A placement that has not started yet must not resolve.'
		);

		$this->assertSame(
			['CC-NEW'],
			$this->service->resolveCostCenters('emp-1', $assignments, $units, '2026-08-21')
		);
	}//end testActivenessWindowFiltersPlacements()

	/**
	 * Two concurrent placements with two managers: the audit keeps the full
	 * any-match list; the stamp reduction refuses to guess (null).
	 *
	 * @return void
	 */
	public function testMultiplePlacementsResolveAllButStampNothing(): void {
		$units = [
			'unit-a' => ['id' => 'unit-a', 'managerId' => 'emp-a', 'costCenter' => 'CC-A'],
			'unit-b' => ['id' => 'unit-b', 'managerId' => 'emp-b', 'costCenter' => 'CC-B'],
		];
		$employees = [
			'emp-a' => ['id' => 'emp-a', 'nextcloudUserId' => 'manager-a'],
			'emp-b' => ['id' => 'emp-b', 'nextcloudUserId' => 'manager-b'],
		];
		$assignments = [
			'emp-1' => [
				['orgUnitId' => 'unit-a', 'endDate' => ''],
				['orgUnitId' => 'unit-b', 'endDate' => ''],
			],
		];

		$managers = $this->service->resolveManagerUserIds('emp-1', '2026-08-21', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]);
		$this->assertSame(['manager-a', 'manager-b'], $managers);
		$this->assertNull($this->service->uniqueOrNull($managers), 'Two distinct managers must stamp NOTHING (never guessed).');
		$this->assertNull($this->service->uniqueOrNull([]), 'An empty resolution must stamp nothing (fail-closed).');

		// Two placements in the SAME unit collapse to one distinct manager —
		// that IS stampable.
		$assignments = [
			'emp-1' => [
				['orgUnitId' => 'unit-a', 'endDate' => ''],
				['orgUnitId' => 'unit-a', 'endDate' => ''],
			],
		];
		$managers = $this->service->resolveManagerUserIds('emp-1', '2026-08-21', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]);
		$this->assertSame('manager-a', $this->service->uniqueOrNull($managers));
	}//end testMultiplePlacementsResolveAllButStampNothing()

	/**
	 * A start or end date that is set but cannot be read makes a placement
	 * inactive; a missing date still means no bound.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#REQ-MSS-008
	 */
	public function testAnUnreadablePlacementDateCountsAsNotActive(): void {
		$this->assertFalse($this->service->isActiveOn(['startDate' => 'not-a-date', 'endDate' => 'also-not'], '2026-08-21'));
		$this->assertFalse($this->service->isActiveOn(['startDate' => 'sinds kort'], '2026-08-21'));
		$this->assertFalse($this->service->isActiveOn(['startDate' => '2020-01-01', 'endDate' => 'tot nader order'], '2026-08-21'));
		$this->assertTrue($this->service->isActiveOn([], '2026-08-21'));
		$this->assertTrue($this->service->isActiveOn(['startDate' => '', 'endDate' => '  '], '2026-08-21'));
		$this->assertTrue($this->service->isActiveOn(['startDate' => '2020-01-01', 'endDate' => ''], '2026-08-21'));
		$this->assertFalse($this->service->isActiveOn(['endDate' => '2020-01-01'], '2026-08-21'));
	}//end testAnUnreadablePlacementDateCountsAsNotActive()

	/**
	 * A placement with an unreadable date gives no manager and no cost
	 * centre, so no approval is routed through it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mss-team-scope/spec.md#REQ-MSS-008
	 */
	public function testAPlacementWithAnUnreadableDateRoutesNoApproval(): void {
		$units = ['unit-1' => ['id' => 'unit-1', 'managerId' => 'emp-mgr', 'costCenter' => 'CC-100']];
		$employees = ['emp-mgr' => ['id' => 'emp-mgr', 'nextcloudUserId' => 'admin']];
		foreach ([['startDate' => 'sinds kort'], ['startDate' => '2020-01-01', 'endDate' => 'tot nader order']] as $dates) {
			$assignments = ['emp-1' => [['orgUnitId' => 'unit-1'] + $dates]];
			$this->assertSame([], $this->service->resolveManagerUserIds('emp-1', '2026-08-21', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
			$this->assertSame([], $this->service->resolveCostCenters('emp-1', $assignments, $units, '2026-08-21'));
		}
	}//end testAPlacementWithAnUnreadableDateRoutesNoApproval()

	/**
	 * A placement is active on its first and on its last day, and not the
	 * day before or after.
	 *
	 * @return void
	 */
	public function testAPlacementIsActiveOnItsFirstAndLastDay(): void {
		$placement = ['startDate' => '2026-03-01', 'endDate' => '2026-03-31'];
		$this->assertTrue($this->service->isActiveOn($placement, '2026-03-01'));
		$this->assertTrue($this->service->isActiveOn($placement, '2026-03-31'));
		$this->assertFalse($this->service->isActiveOn($placement, '2026-02-28'));
		$this->assertFalse($this->service->isActiveOn($placement, '2026-04-01'));
	}//end testAPlacementIsActiveOnItsFirstAndLastDay()

	/**
	 * An unparseable REFERENCE date falls back to today — a caller handing a
	 * malformed onDate gets today's activeness, never a crash or vacuous no.
	 *
	 * @return void
	 */
	public function testUnparseableReferenceDateFallsBackToToday(): void {
		$this->assertTrue($this->service->isActiveOn(['startDate' => '2020-01-01', 'endDate' => ''], 'geen-datum'));
		$this->assertFalse($this->service->isActiveOn(['endDate' => '2020-01-01'], 'geen-datum'), 'A long-ended placement is inactive against today.');
	}//end testUnparseableReferenceDateFallsBackToToday()

	/**
	 * Malformed index shapes resolve to nothing, never to an error: an empty
	 * employeeId, a non-array assignments entry, and a placement without an
	 * orgUnitId all contribute zero hops.
	 *
	 * @return void
	 */
	public function testMalformedIndexShapesResolveNothing(): void {
		$unitsById = ['unit-1' => ['managerId' => 'employee-m', 'costCenter' => 'CC-1']];
		$employeesById = ['employee-m' => ['nextcloudUserId' => 'manager1']];

		$this->assertSame([], $this->service->resolveManagerUserIds(employeeId: '', onDate: '2026-08-21', indexes: ['assignments' => ['employee-x' => [['orgUnitId' => 'unit-1']]], 'units' => $unitsById, 'employees' => $employeesById]), 'An empty employeeId resolves nothing.');

		$this->assertSame([], $this->service->resolveManagerUserIds(employeeId: 'employee-x', onDate: '2026-08-21', indexes: ['assignments' => ['employee-x' => 'not-an-array'], 'units' => $unitsById, 'employees' => $employeesById]), 'A non-array assignments entry resolves nothing.');

		$this->assertSame([], $this->service->resolveManagerUserIds(employeeId: 'employee-x', onDate: '2026-08-21', indexes: ['assignments' => ['employee-x' => [['orgUnitId' => '', 'endDate' => '']]], 'units' => $unitsById, 'employees' => $employeesById]), 'A placement without an orgUnitId contributes no hop.');
	}//end testMalformedIndexShapesResolveNothing()

	/**
	 * The whole answer of both resolutions for every shape of the
	 * employee's placements: which units count, in which order, once.
	 *
	 * @return void
	 */
	public function testTheWholeAnswerForEveryPlacementShape(): void {
		$unitsById = [
			'unit-a' => ['managerId' => 'm-a', 'costCenter' => 'CC-A'],
			'unit-b' => ['managerId' => 'm-b', 'costCenter' => ' CC-B '],
			'unit-c' => ['managerId' => 'm-a', 'costCenter' => 'CC-A'],
			'unit-d' => 'not-a-unit',
			'unit-e' => ['managerId' => 'm-e', 'costCenter' => ''],
			'unit-f' => ['managerId' => 'm-f', 'costCenter' => 'CC-F'],
		];
		$employeesById = ['m-a' => ['nextcloudUserId' => 'mgr.a'], 'm-b' => ['nextcloudUserId' => 'mgr.b'], 'm-e' => ['nextcloudUserId' => 'mgr.e'], 'm-f' => ['nextcloudUserId' => 'mgr.f']];
		$placements = [
			'not-an-array',
			['orgUnitId' => 'unit-f', 'endDate' => '2026-01-31'],
			['orgUnitId' => 'unit-b', 'startDate' => '2026-01-01'],
			['orgUnitId' => 'unit-x'],
			['orgUnitId' => ' unit-a ', 'endDate' => '2026-12-31'],
			['orgUnitId' => 'unit-c', 'startDate' => '2026-09-01'],
			['orgUnitId' => 'unit-d'],
			['orgUnitId' => '   '],
			['orgUnitId' => 'unit-e', 'endDate' => 'gisteren'],
			['orgUnitId' => 'unit-c'],
			['orgUnitId' => 'unit-b', 'endDate' => '2026-02-01'],
			['orgUnitId' => 'unit-e'],
		];
		$indexes = [
			'placed' => ['emp-1' => $placements],
			'unknown' => ['emp-2' => $placements],
			'not-a-list' => ['emp-1' => 'nope'],
		];
		$got = [];
		foreach ($indexes as $name => $index) {
			foreach (['emp-1', ' emp-1 ', ''] as $employeeId) {
				$got[$name . ':' . $employeeId] = [
					$this->service->resolveManagerUserIds(employeeId: $employeeId, onDate: '2026-08-21', indexes: ['assignments' => $index, 'units' => $unitsById, 'employees' => $employeesById]),
					$this->service->resolveCostCenters(employeeId: $employeeId, assignmentsByEmployeeId: $index, unitsById: $unitsById, onDate: '2026-08-21'),
				];
			}
		}

		$this->assertSame(
			[
				'placed:emp-1' => [['mgr.b', 'mgr.a', 'mgr.e'], ['CC-B', 'CC-A']],
				'placed: emp-1 ' => [['mgr.b', 'mgr.a', 'mgr.e'], ['CC-B', 'CC-A']],
				'placed:' => [[], []],
				'unknown:emp-1' => [[], []],
				'unknown: emp-1 ' => [[], []],
				'unknown:' => [[], []],
				'not-a-list:emp-1' => [[], []],
				'not-a-list: emp-1 ' => [[], []],
				'not-a-list:' => [[], []],
			],
			$got
		);
	}//end testTheWholeAnswerForEveryPlacementShape()

	/**
	 * Sanne manages Consultancy and sits in it; Directie above is managed
	 * by Pieter. Her manager is Pieter, never herself.
	 *
	 * @return void
	 */
	public function testASelfManagedPlacementClimbsToTheParentUnitManager(): void {
		$assignments = ['emp-sanne' => [['orgUnitId' => 'unit-consultancy', 'endDate' => '']]];
		$units = [
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie'],
			'unit-directie' => ['id' => 'unit-directie', 'managerId' => 'emp-pieter', 'parentUnitId' => ''],
		];
		$employees = [
			'emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne'],
			'emp-pieter' => ['id' => 'emp-pieter', 'nextcloudUserId' => 'pieter'],
		];

		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// The same Employee record is self even without an account.
		$employees['emp-sanne']['nextcloudUserId'] = '';
		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
		$employees['emp-sanne']['nextcloudUserId'] = 'sanne';

		// A team member of Consultancy still gets Sanne: only self climbs.
		$assignments['emp-tim'] = [['orgUnitId' => 'unit-consultancy', 'endDate' => '']];
		$this->assertSame(['sanne'], $this->service->resolveManagerUserIds('emp-tim', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// An unmanaged unit does not climb.
		$units['unit-consultancy']['managerId'] = '';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-tim', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testASelfManagedPlacementClimbsToTheParentUnitManager()

	/**
	 * The climb repeats while each unit above is also self-managed.
	 *
	 * @return void
	 */
	public function testTheClimbRepeatsOverSeveralLevels(): void {
		$assignments = ['emp-sanne' => [['orgUnitId' => 'unit-noord', 'endDate' => '']]];
		$units = [
			'unit-noord' => ['id' => 'unit-noord', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-consultancy'],
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie'],
			'unit-directie' => ['id' => 'unit-directie', 'managerId' => 'emp-pieter', 'parentUnitId' => ''],
		];
		$employees = [
			'emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne'],
			'emp-pieter' => ['id' => 'emp-pieter', 'nextcloudUserId' => 'pieter'],
		];

		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testTheClimbRepeatsOverSeveralLevels()

	/**
	 * Another Employee record with the employee's own account is the
	 * employee themself, so the walk climbs past it too.
	 *
	 * @return void
	 */
	public function testTheSameAccountOnAnotherEmployeeRecordCountsAsSelf(): void {
		$assignments = ['emp-sanne' => [['orgUnitId' => 'unit-consultancy', 'endDate' => '']]];
		$units = [
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne-2', 'parentUnitId' => 'unit-directie'],
			'unit-directie' => ['id' => 'unit-directie', 'managerId' => 'emp-pieter', 'parentUnitId' => ''],
		];
		$employees = [
			'emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne'],
			'emp-sanne-2' => ['id' => 'emp-sanne-2', 'nextcloudUserId' => 'sanne'],
			'emp-pieter' => ['id' => 'emp-pieter', 'nextcloudUserId' => 'pieter'],
		];

		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// Two people without an account are not the same person.
		$employees['emp-sanne']['nextcloudUserId'] = '';
		$employees['emp-sanne-2']['nextcloudUserId'] = '';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testTheSameAccountOnAnotherEmployeeRecordCountsAsSelf()

	/**
	 * Self-managed up to a root, or up to a dangling parent: no manager.
	 *
	 * @return void
	 */
	public function testNoOtherManagerUpToTheRootResolvesNothing(): void {
		$assignments = ['emp-sanne' => [['orgUnitId' => 'unit-consultancy', 'endDate' => '']]];
		$units = [
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie'],
			'unit-directie' => ['id' => 'unit-directie', 'managerId' => 'emp-sanne', 'parentUnitId' => ''],
		];
		$employees = ['emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne']];

		$managers = $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]);
		$this->assertSame([], $managers);
		$this->assertNull($this->service->uniqueOrNull($managers));

		$units['unit-directie']['parentUnitId'] = 'unit-gone';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testNoOtherManagerUpToTheRootResolvesNothing()

	/**
	 * A loop in the unit tree is walked once and resolves no manager.
	 *
	 * @return void
	 */
	public function testALoopInTheUnitTreeEndsTheClimb(): void {
		$assignments = ['emp-sanne' => [['orgUnitId' => 'unit-consultancy', 'endDate' => '']]];
		$units = [
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie'],
			'unit-directie' => ['id' => 'unit-directie', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-consultancy'],
		];
		$employees = ['emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne']];

		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		$units['unit-consultancy']['parentUnitId'] = 'unit-consultancy';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testALoopInTheUnitTreeEndsTheClimb()

	/**
	 * The climb stays inside the placement unit's administration: a parent
	 * in another administration, or one without an administration, ends it
	 * with no manager.
	 *
	 * @return void
	 */
	public function testTheClimbStopsAtTheAdministrationBoundary(): void {
		$assignments = ['emp-sanne' => [['orgUnitId' => 'unit-consultancy', 'endDate' => '']]];
		$units = [
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie', 'administrationId' => 'ADM-1'],
			'unit-directie' => ['id' => 'unit-directie', 'managerId' => 'emp-pieter', 'parentUnitId' => '', 'administrationId' => 'ADM-2'],
		];
		$employees = [
			'emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne'],
			'emp-pieter' => ['id' => 'emp-pieter', 'nextcloudUserId' => 'pieter', 'administrationId' => 'ADM-1'],
		];

		$managers = $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]);
		$this->assertSame([], $managers);
		$this->assertNull($this->service->uniqueOrNull($managers));

		$units['unit-directie']['administrationId'] = '';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		unset($units['unit-directie']['administrationId']);
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		$units['unit-directie']['administrationId'] = ' ADM-1 ';
		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// Without a placement unit administration and without an employee
		// administration there is no boundary.
		$units['unit-consultancy']['administrationId'] = '';
		$units['unit-directie']['administrationId'] = 'ADM-2';
		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testTheClimbStopsAtTheAdministrationBoundary()

	/**
	 * A placement unit without an administration takes the employee's own
	 * administration as the boundary.
	 *
	 * @return void
	 */
	public function testAPlacementUnitWithoutAnAdministrationUsesTheEmployeeAdministration(): void {
		$assignments = [
			'emp-sanne' => [['orgUnitId' => 'unit-consultancy', 'endDate' => '']],
			'emp-tim' => [['orgUnitId' => 'unit-consultancy', 'endDate' => '']],
		];
		$units = [
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie'],
			'unit-directie' => ['id' => 'unit-directie', 'managerId' => 'emp-pieter', 'parentUnitId' => '', 'administrationId' => 'ADM-2'],
		];
		$employees = [
			'emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne', 'administrationId' => 'ADM-1'],
			'emp-tim' => ['id' => 'emp-tim', 'nextcloudUserId' => 'tim', 'administrationId' => 'ADM-1'],
			'emp-pieter' => ['id' => 'emp-pieter', 'nextcloudUserId' => 'pieter', 'administrationId' => 'ADM-2'],
		];

		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// The placement unit itself is never outside the boundary: a team
		// member still gets the unit's own manager.
		$this->assertSame(['sanne'], $this->service->resolveManagerUserIds('emp-tim', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		$employees['emp-sanne']['administrationId'] = ' ADM-2 ';
		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// The placement unit's own administration wins over the employee's.
		$units['unit-consultancy']['administrationId'] = 'ADM-1';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testAPlacementUnitWithoutAnAdministrationUsesTheEmployeeAdministration()

	/**
	 * The boundary is the placement unit's administration at every level,
	 * and it never applies to a placement that does not climb.
	 *
	 * @return void
	 */
	public function testTheAdministrationBoundaryHoldsOverSeveralLevels(): void {
		$assignments = [
			'emp-sanne' => [['orgUnitId' => 'unit-noord', 'endDate' => '']],
			'emp-tim' => [['orgUnitId' => 'unit-noord', 'endDate' => '']],
		];
		$units = [
			'unit-noord' => ['id' => 'unit-noord', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-consultancy', 'administrationId' => 'ADM-1'],
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie', 'administrationId' => 'ADM-1'],
			'unit-directie' => ['id' => 'unit-directie', 'managerId' => 'emp-pieter', 'parentUnitId' => '', 'administrationId' => 'ADM-2'],
		];
		$employees = [
			'emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne', 'administrationId' => 'ADM-1'],
			'emp-pieter' => ['id' => 'emp-pieter', 'nextcloudUserId' => 'pieter', 'administrationId' => 'ADM-1'],
		];

		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
		$this->assertSame(['sanne'], $this->service->resolveManagerUserIds('emp-tim', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// A middle unit in another administration ends the climb even when
		// the unit above it is back in the placement's administration.
		$units['unit-consultancy']['administrationId'] = 'ADM-2';
		$units['unit-directie']['administrationId'] = 'ADM-1';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		$units['unit-consultancy']['administrationId'] = 'ADM-1';
		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-02', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testTheAdministrationBoundaryHoldsOverSeveralLevels()

	/**
	 * After a climb, a manager whose own Employee record lies outside the
	 * boundary administration is not the employee's approver: the walk
	 * ends with no manager, as at a unit in another administration.
	 *
	 * @return void
	 */
	public function testAManagerAboveInAnotherAdministrationGivesNoManager(): void {
		$assignments = ['emp-sanne' => [['orgUnitId' => 'unit-consultancy', 'endDate' => '']]];
		$units = [
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => 'unit-directie', 'administrationId' => 'ADM-1'],
			'unit-directie' => ['id' => 'unit-directie', 'managerId' => 'emp-pieter', 'parentUnitId' => '', 'administrationId' => 'ADM-1'],
		];
		$employees = [
			'emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne', 'administrationId' => 'ADM-1'],
			'emp-pieter' => ['id' => 'emp-pieter', 'nextcloudUserId' => 'pieter', 'administrationId' => 'ADM-2'],
		];

		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		$employees['emp-pieter']['administrationId'] = '';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		unset($employees['emp-pieter']['administrationId']);
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		$employees['emp-pieter']['administrationId'] = ' ADM-1 ';
		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// Units without an administration: the employee's own is the boundary.
		$units['unit-consultancy']['administrationId'] = '';
		$units['unit-directie']['administrationId'] = '';
		$employees['emp-pieter']['administrationId'] = 'ADM-2';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// No boundary at all: the manager's administration is not checked.
		$employees['emp-sanne']['administrationId'] = '';
		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-sanne', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testAManagerAboveInAnotherAdministrationGivesNoManager()

	/**
	 * The unit's own manager is an approver only when their Employee record
	 * is in the boundary administration too.
	 *
	 * @return void
	 */
	public function testADirectManagerInAnotherAdministrationGivesNoManager(): void {
		$assignments = ['emp-tim' => [['orgUnitId' => 'unit-consultancy', 'endDate' => '']]];
		$units = [
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => '', 'administrationId' => 'ADM-1'],
		];
		$employees = [
			'emp-tim' => ['id' => 'emp-tim', 'nextcloudUserId' => 'tim', 'administrationId' => 'ADM-1'],
			'emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne', 'administrationId' => 'ADM-2'],
		];

		$this->assertSame([], $this->service->resolveManagerUserIds('emp-tim', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// An employee without an administration is bounded by the unit's.
		$employees['emp-tim']['administrationId'] = '';
		$this->assertSame([], $this->service->resolveManagerUserIds('emp-tim', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		$employees['emp-sanne']['administrationId'] = 'ADM-1';
		$this->assertSame(['sanne'], $this->service->resolveManagerUserIds('emp-tim', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testADirectManagerInAnotherAdministrationGivesNoManager()

	/**
	 * A placement in a unit of another administration than the employee's
	 * own gives no manager from that unit. Another placement inside the
	 * employee's administration still resolves its manager.
	 *
	 * @return void
	 */
	public function testAPlacementInAnotherAdministrationsUnitGivesNoManager(): void {
		$assignments = ['emp-tim' => [['orgUnitId' => 'unit-extern', 'endDate' => '']]];
		$units = [
			'unit-extern' => ['id' => 'unit-extern', 'managerId' => 'emp-pieter', 'parentUnitId' => '', 'administrationId' => 'ADM-2'],
			'unit-consultancy' => ['id' => 'unit-consultancy', 'managerId' => 'emp-sanne', 'parentUnitId' => '', 'administrationId' => 'ADM-1'],
		];
		$employees = [
			'emp-tim' => ['id' => 'emp-tim', 'nextcloudUserId' => 'tim', 'administrationId' => 'ADM-1'],
			'emp-sanne' => ['id' => 'emp-sanne', 'nextcloudUserId' => 'sanne', 'administrationId' => 'ADM-1'],
			'emp-pieter' => ['id' => 'emp-pieter', 'nextcloudUserId' => 'pieter', 'administrationId' => 'ADM-2'],
		];

		$this->assertSame([], $this->service->resolveManagerUserIds('emp-tim', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		$assignments['emp-tim'][] = ['orgUnitId' => 'unit-consultancy', 'endDate' => ''];
		$managers = $this->service->resolveManagerUserIds('emp-tim', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]);
		$this->assertSame(['sanne'], $managers);
		$this->assertSame('sanne', $this->service->uniqueOrNull($managers));

		// The same administration, written with spaces, is no conflict.
		$assignments['emp-tim'] = [['orgUnitId' => 'unit-extern', 'endDate' => '']];
		$employees['emp-tim']['administrationId'] = ' ADM-2 ';
		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-tim', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));

		// An employee without an administration takes the unit's.
		$employees['emp-tim']['administrationId'] = '';
		$this->assertSame(['pieter'], $this->service->resolveManagerUserIds('emp-tim', '2026-11-03', ['assignments' => $assignments, 'units' => $units, 'employees' => $employees]));
	}//end testAPlacementInAnotherAdministrationsUnitGivesNoManager()

	/**
	 * Rows are keyed by id, trimmed, falling back to `@self.id`; rows without an id are left out.
	 *
	 * @return void
	 */
	public function testIndexByIdKeysRowsByIdOrSelfId(): void {
		$plain = ['id' => ' emp-1 '];
		$self = ['@self' => ['id' => 'emp-2']];
		$index = $this->service->indexById([$plain, $self, ['id' => ''], ['name' => 'no id']]);

		$this->assertSame(['emp-1' => $plain, 'emp-2' => $self], $index);
	}//end testIndexByIdKeysRowsByIdOrSelfId()

}//end class
