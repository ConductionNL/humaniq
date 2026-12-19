<?php

/**
 * Declaration tests for the org chart: OrgUnit, OrgAssignment and their detail pages.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/org-chart-basic/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the org chart register and manifest declarations.
 */
class OrgChartDeclarationTest extends TestCase {

	/**
	 * Decode a JSON file relative to the app root.
	 *
	 * @param string $relative Path under the app root.
	 *
	 * @return array<string, mixed>
	 */
	private function load(string $relative): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/' . $relative);
		self::assertNotFalse($raw);
		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
	}//end load()

	/**
	 * A schema from the org fragment.
	 *
	 * @param string $name Schema name.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(string $name): array {
		return $this->load('lib/Settings/register.d/hr-org.json')['components']['schemas'][$name];
	}//end schema()

	/**
	 * The widgets of a page in the effective manifest.
	 *
	 * @param string $id Page id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function widgets(string $id): array {
		foreach ($this->load('src/manifest.effective.json')['pages'] as $page) {
			if ($page['id'] === $id) {
				return $page['config']['widgets'];
			}
		}
		self::fail('page ' . $id . ' is not in the manifest');
	}//end widgets()

	/**
	 * The object-list widget over a schema on a page.
	 *
	 * @param string $page   Page id.
	 * @param string $schema Schema the list shows.
	 *
	 * @return array<string, mixed>
	 */
	private function listOver(string $page, string $schema): array {
		foreach ($this->widgets($page) as $widget) {
			if ($widget['type'] === 'object-list' && ($widget['content']['schema'] ?? '') === $schema) {
				return $widget['content'];
			}
		}
		self::fail($page . ' has no object-list over ' . $schema);
	}//end listOver()

	/**
	 * A root unit needs only a name and a type; its parent, cost centre and manager are optional and nullable.
	 *
	 * @return void
	 */
	public function testARootUnitNeedsOnlyANameAndAType(): void {
		$unit = $this->schema('OrgUnit');

		self::assertSame(['name', 'type'], $unit['required']);
		foreach (['parentUnitId', 'costCenter', 'managerId'] as $field) {
			self::assertTrue($unit['properties'][$field]['nullable'], $field . ' must be nullable');
		}
		self::assertSame('OrgUnit', $unit['properties']['parentUnitId']['$ref']);
		self::assertTrue($unit['properties']['active']['default']);
	}//end testARootUnitNeedsOnlyANameAndAType()

	/**
	 * The unit type is a closed enum that does not list divisie.
	 *
	 * @return void
	 */
	public function testAnUnknownUnitTypeIsNotInTheEnum(): void {
		$enum = $this->schema('OrgUnit')['properties']['type']['enum'];

		self::assertSame(['afdeling', 'team', 'kostenplaats'], $enum);
		self::assertNotContains('divisie', $enum);
	}//end testAnUnknownUnitTypeIsNotInTheEnum()

	/**
	 * A placement without an end date is valid, and a placement without a unit is not.
	 *
	 * @return void
	 */
	public function testAPlacementNeedsAUnitButNotAnEndDate(): void {
		$assignment = $this->schema('OrgAssignment');

		self::assertNotContains('endDate', $assignment['required']);
		self::assertTrue($assignment['properties']['endDate']['nullable']);
		self::assertContains('orgUnitId', $assignment['required']);
		self::assertContains('employeeId', $assignment['required']);
		self::assertSame('OrgUnit', $assignment['properties']['orgUnitId']['$ref']);
	}//end testAPlacementNeedsAUnitButNotAnEndDate()

	/**
	 * The assignment detail resolves both ends through the Related panel and hides the raw ids.
	 *
	 * @return void
	 */
	public function testTheAssignmentDetailResolvesBothEnds(): void {
		$widgets = $this->widgets('OrgAssignmentDetail');
		$types   = array_column($widgets, 'type');

		self::assertContains('related', $types);
		$data = $widgets[array_search('data', $types, true)]['content'];
		self::assertEqualsCanonicalizing(['employeeId', 'orgUnitId'], $data['exclude']);
	}//end testTheAssignmentDetailResolvesBothEnds()

	/**
	 * The unit detail lists its child units and placements, each row opening its own detail page.
	 *
	 * @return void
	 */
	public function testTheUnitDetailListsChildrenAndPlacements(): void {
		$children = $this->listOver('OrgUnitDetail', 'OrgUnit');
		self::assertSame(['parentUnitId' => '@objectId'], $children['filter']);
		self::assertSame('OrgUnitDetail', $children['rowRoute']);

		$placements = $this->listOver('OrgUnitDetail', 'OrgAssignment');
		self::assertSame(['orgUnitId' => '@objectId'], $placements['filter']);
		self::assertSame('OrgAssignmentDetail', $placements['rowRoute']);
	}//end testTheUnitDetailListsChildrenAndPlacements()

	/**
	 * The employee page lists the employee's placements with role and start date.
	 *
	 * @return void
	 */
	public function testTheEmployeePageListsPlacements(): void {
		$placements = $this->listOver('EmployeeDetail', 'OrgAssignment');

		self::assertSame(['employeeId' => '@objectId'], $placements['filter']);
		$keys = array_column($placements['columns'], 'key');
		self::assertContains('role', $keys);
		self::assertContains('startDate', $keys);
	}//end testTheEmployeePageListsPlacements()
}//end class
