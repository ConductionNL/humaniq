<?php

/**
 * The organisation as one agenda reader sees it.
 *
 * AgendaOrgView answers who the viewer is, whom they manage, who works in
 * the same unit and which unit a manager is responsible for, from the rows
 * AgendaReadAccess loaded once.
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
 * @spec openspec/specs/agenda-and-resource-booking/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AgendaOrgView;
use PHPUnit\Framework\TestCase;

/**
 * Tests for AgendaOrgView.
 */
class AgendaOrgViewTest extends TestCase {

	/**
	 * Two units in one administration: Burgerzaken (managed by Mia) under
	 * Gemeente, and Belastingen. Alice and Bob work in Burgerzaken, Carol in
	 * Belastingen, Dave's placement in Burgerzaken has ended and Erin's
	 * carries an unreadable start date.
	 *
	 * @return array<string, list<array<string, mixed>>>
	 */
	private function rows(): array {
		$admin = ['administrationId' => 'ADM-1'];
		return [
			'Employee' => [
				(['id' => 'emp-a', 'nextcloudUserId' => 'alice'] + $admin),
				(['id' => 'emp-b', 'nextcloudUserId' => 'bob'] + $admin),
				(['id' => 'emp-c', 'nextcloudUserId' => 'carol'] + $admin),
				(['id' => 'emp-d', 'nextcloudUserId' => 'dave'] + $admin),
				(['id' => 'emp-e', 'nextcloudUserId' => 'erin'] + $admin),
				(['id' => 'emp-m', 'nextcloudUserId' => 'mia'] + $admin),
				['id' => '', 'nextcloudUserId' => 'nobody'],
			],
			'OrgUnit' => [
				(['id' => 'gemeente', 'name' => 'Gemeente'] + $admin),
				(['id' => 'burgerzaken', 'name' => 'Burgerzaken', 'managerId' => 'emp-m', 'parentUnitId' => 'gemeente'] + $admin),
				(['id' => 'belastingen', 'name' => 'Belastingen', 'parentUnitId' => 'gemeente'] + $admin),
			],
			'OrgAssignment' => [
				['employeeId' => 'emp-a', 'orgUnitId' => 'burgerzaken', 'startDate' => '2024-01-01'],
				['employeeId' => 'emp-b', 'orgUnitId' => 'burgerzaken'],
				['employeeId' => 'emp-c', 'orgUnitId' => 'belastingen'],
				['employeeId' => 'emp-d', 'orgUnitId' => 'burgerzaken', 'startDate' => '2020-01-01', 'endDate' => '2021-01-01'],
				['employeeId' => 'emp-e', 'orgUnitId' => 'burgerzaken', 'startDate' => 'not a date'],
				['employeeId' => 'emp-m', 'orgUnitId' => 'gemeente'],
			],
		];
	}//end rows()

	/**
	 * The view indexes employees by id, skips a row without one and dates
	 * itself today.
	 *
	 * @return void
	 */
	public function testTheViewIndexesEmployeesAndKnowsToday(): void {
		$view = new AgendaOrgView(viewer: 'alice', rows: $this->rows());

		self::assertSame(['emp-a', 'emp-b', 'emp-c', 'emp-d', 'emp-e', 'emp-m'], $view->employeeIds());
		self::assertTrue($view->hasEmployee('emp-c'));
		self::assertFalse($view->hasEmployee('emp-x'));
		self::assertFalse($view->hasEmployee(''));
		self::assertSame(date('Y-m-d'), $view->today());
	}//end testTheViewIndexesEmployeesAndKnowsToday()

	/**
	 * The viewer is self for their own record and manager of the people in
	 * the unit they manage, and nothing more.
	 *
	 * @return void
	 */
	public function testSelfOrManagerCoversOwnRecordAndManagedPeopleOnly(): void {
		$alice = new AgendaOrgView(viewer: 'alice', rows: $this->rows());
		self::assertTrue($alice->isSelfOrManagerOf('emp-a'));
		self::assertFalse($alice->isSelfOrManagerOf('emp-b'));

		$mia = new AgendaOrgView(viewer: 'mia', rows: $this->rows());
		self::assertTrue($mia->isSelfOrManagerOf('emp-a'));
		self::assertTrue($mia->isSelfOrManagerOf('emp-b'));
		self::assertFalse($mia->isSelfOrManagerOf('emp-c'), 'Belastingen has no manager of its own, and Mia is not it');
	}//end testSelfOrManagerCoversOwnRecordAndManagedPeopleOnly()

	/**
	 * Colleagues share a unit today: an ended placement or one with an
	 * unreadable date makes no colleague.
	 *
	 * @return void
	 */
	public function testColleaguesShareAUnitToday(): void {
		$alice = new AgendaOrgView(viewer: 'alice', rows: $this->rows());

		self::assertTrue($alice->isColleagueOf('emp-b'));
		self::assertFalse($alice->isColleagueOf('emp-c'));
		self::assertFalse($alice->isColleagueOf('emp-d'), 'an ended placement');
		self::assertFalse($alice->isColleagueOf('emp-e'), 'an unreadable start date');
		self::assertTrue($alice->isMemberOf('burgerzaken'));
		self::assertFalse($alice->isMemberOf('belastingen'));
		self::assertFalse((new AgendaOrgView(viewer: 'stranger', rows: $this->rows()))->isMemberOf('burgerzaken'));
	}//end testColleaguesShareAUnitToday()

	/**
	 * Only the people placed in a unit today are listed for it.
	 *
	 * @return void
	 */
	public function testPlacedInTodayListsTheCurrentPlacementsOnly(): void {
		$view = new AgendaOrgView(viewer: 'alice', rows: $this->rows());

		self::assertSame(['emp-a', 'emp-b'], $view->placedInToday('burgerzaken'));
		self::assertSame(['emp-c'], $view->placedInToday('belastingen'));
		self::assertSame([], $view->placedInToday('unknown'));
	}//end testPlacedInTodayListsTheCurrentPlacementsOnly()

	/**
	 * A unit is managed by an account when it, or a unit above it in the
	 * same administration, has that account's employee as manager.
	 *
	 * @return void
	 */
	public function testAUnitIsManagedByItsManagerUpTheTree(): void {
		$rows = $this->rows();
		$rows['OrgUnit'][] = ['id' => 'loket', 'parentUnitId' => 'burgerzaken', 'administrationId' => 'ADM-1'];
		$view = new AgendaOrgView(viewer: 'alice', rows: $rows);

		self::assertTrue($view->isManagedBy('burgerzaken', ['mia']));
		self::assertTrue($view->isManagedBy('loket', ['mia']), 'a child unit inherits the manager above it');
		self::assertFalse($view->isManagedBy('belastingen', ['mia']));
		self::assertFalse($view->isManagedBy('burgerzaken', ['alice']));
		self::assertFalse($view->isManagedBy('unknown', ['mia']));
	}//end testAUnitIsManagedByItsManagerUpTheTree()

	/**
	 * The walk stops at the administration boundary: a manager in another
	 * administration never manages the unit, and a unit above it in another
	 * administration ends the walk.
	 *
	 * @return void
	 */
	public function testTheAdministrationBoundaryStopsTheWalk(): void {
		$rows = $this->rows();
		$rows['Employee'][] = ['id' => 'emp-x', 'nextcloudUserId' => 'xander', 'administrationId' => 'ADM-2'];
		$rows['OrgUnit'][] = ['id' => 'top', 'managerId' => 'emp-x', 'administrationId' => 'ADM-2'];
		$rows['OrgUnit'][] = ['id' => 'team', 'parentUnitId' => 'top', 'administrationId' => 'ADM-1'];
		$rows['OrgUnit'][] = ['id' => 'own', 'managerId' => 'emp-x', 'administrationId' => 'ADM-1'];
		$rows['OrgUnit'][] = ['id' => 'holding', 'managerId' => 'emp-m', 'administrationId' => 'ADM-2'];
		$rows['OrgUnit'][] = ['id' => 'werkmaatschappij', 'parentUnitId' => 'holding', 'administrationId' => 'ADM-1'];
		$view = new AgendaOrgView(viewer: 'alice', rows: $rows);

		self::assertFalse($view->isManagedBy('own', ['xander']), 'a manager from another administration');
		self::assertFalse($view->isManagedBy('team', ['xander']), 'the parent lies in another administration');
		self::assertFalse($view->isManagedBy('werkmaatschappij', ['mia']), 'Mia manages the parent, but it lies outside the boundary');
	}//end testTheAdministrationBoundaryStopsTheWalk()

	/**
	 * A unit without an administration of its own takes it from the people
	 * placed in it, and is managed by nobody when they disagree.
	 *
	 * @return void
	 */
	public function testAUnitWithoutAnAdministrationTakesItFromItsPeople(): void {
		$rows = $this->rows();
		$rows['OrgUnit'][] = ['id' => 'project', 'managerId' => 'emp-m'];
		$rows['OrgAssignment'][] = ['employeeId' => 'emp-a', 'orgUnitId' => 'project'];
		$view = new AgendaOrgView(viewer: 'alice', rows: $rows);
		self::assertTrue($view->isManagedBy('project', ['mia']));

		$rows['Employee'][] = ['id' => 'emp-y', 'nextcloudUserId' => 'yara', 'administrationId' => 'ADM-2'];
		$rows['OrgAssignment'][] = ['employeeId' => 'emp-y', 'orgUnitId' => 'project'];
		$mixed = new AgendaOrgView(viewer: 'alice', rows: $rows);
		self::assertFalse($mixed->isManagedBy('project', ['mia']), 'people from two administrations: no boundary, no manager');
	}//end testAUnitWithoutAnAdministrationTakesItFromItsPeople()
}//end class
