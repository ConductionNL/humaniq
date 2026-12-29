<?php

/**
 * Declaration tests for the Mijn HR self-service surface.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/mijn-hr-self-service/spec.md#REQ-MHS-001
 * @spec openspec/specs/mijn-hr-self-service/spec.md#REQ-MHS-003
 * @spec openspec/specs/mijn-hr-self-service/spec.md#REQ-MHS-004
 * @spec openspec/specs/mijn-hr-self-service/spec.md#REQ-MHS-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the Mijn HR menu, pages and the Employee account link.
 */
class MijnHrSelfServiceDeclarationTest extends TestCase {

	/**
	 * The effective manifest.
	 *
	 * @return array<string, mixed>
	 */
	private function manifest(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		return json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
	}//end manifest()

	/**
	 * A page config by id.
	 *
	 * @param string $id Page id.
	 *
	 * @return array<string, mixed>
	 */
	private function page(string $id): array {
		foreach ($this->manifest()['pages'] as $page) {
			if ($page['id'] === $id) {
				return $page;
			}
		}
		self::fail('page ' . $id . ' is not in the manifest');
	}//end page()

	/**
	 * Dashboard is the first menu entry and Mijn HR the second.
	 *
	 * @return void
	 */
	public function testMenuOrderIsDashboardThenMijnHr(): void {
		$menu = $this->manifest()['menu'];

		self::assertSame('Dashboard', $menu[0]['id']);
		self::assertSame('MijnHrGroup', $menu[1]['id']);
	}//end testMenuOrderIsDashboardThenMijnHr()

	/**
	 * The Dashboard page carries no stat tile, no caller-scoped filter and none of the removed queue-depth titles (REQ-MHS-005).
	 *
	 * @return void
	 */
	public function testTheDashboardCarriesNoPersonalOrQueueDepthTiles(): void {
		$removed = [
			'Mijn ingediende uren',
			'Mijn declaraties in behandeling',
			'Mijn verlofaanvragen',
			'Te beoordelen uren',
			'Te beoordelen declaraties',
			'Mijn recente uren',
		];
		$widgets = $this->page(id: 'Dashboard')['config']['widgets'];

		self::assertNotEmpty($widgets);
		foreach ($widgets as $widget) {
			self::assertNotSame('stat', $widget['type'], 'widget ' . $widget['id'] . ' is a stat tile');
			self::assertNotContains($widget['title'] ?? '', $removed, 'widget ' . $widget['id'] . ' has a removed title');
			self::assertStringNotContainsString('@me', json_encode($widget, JSON_THROW_ON_ERROR), 'widget ' . $widget['id'] . ' is caller-scoped');
		}
	}//end testTheDashboardCarriesNoPersonalOrQueueDepthTiles()

	/**
	 * Mijn HR is a routed group: it has its own route and keeps its children.
	 *
	 * @return void
	 */
	public function testMijnHrIsARoutedGroupWithChildren(): void {
		$group = $this->manifest()['menu'][1];

		self::assertSame('MijnHr', $group['route']);
		self::assertNotEmpty($group['children']);
		self::assertSame('MijnHr', $this->page('MijnHr')['id']);
	}//end testMijnHrIsARoutedGroupWithChildren()

	/**
	 * The own-records pages list only the caller's records through the `@me` filter.
	 *
	 * @return void
	 */
	public function testTheMijnPagesFilterOnTheCallersUserId(): void {
		foreach (['MijnUren', 'MijnUrenstaten', 'MijnLoonstroken'] as $id) {
			self::assertSame('@me', $this->page($id)['config']['filter']['userId'], $id . ' must filter on @me');
		}
	}//end testTheMijnPagesFilterOnTheCallersUserId()

	/**
	 * The payslip page offers no add, copy, edit or delete.
	 *
	 * @return void
	 */
	public function testThePayslipPageIsReadOnly(): void {
		$toggles = $this->page('MijnLoonstroken')['config']['actionToggles'];

		self::assertSame(
			['showAdd' => false, 'showCopyAction' => false, 'showDeleteAction' => false, 'showEditAction' => false],
			$toggles
		);
	}//end testThePayslipPageIsReadOnly()

	/**
	 * The employee's account link is optional and nullable.
	 *
	 * @return void
	 */
	public function testTheEmployeeAccountLinkIsOptionalAndNullable(): void {
		$raw      = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-objects.json');
		$employee = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas']['Employee'];

		self::assertSame('string', $employee['properties']['nextcloudUserId']['type']);
		self::assertTrue($employee['properties']['nextcloudUserId']['nullable']);
		self::assertNotContains('nextcloudUserId', $employee['required']);
	}//end testTheEmployeeAccountLinkIsOptionalAndNullable()
}//end class
