<?php

/**
 * Where the compensation surfaces sit in the effective manifest.
 *
 * Compensation adds no top-level menu: its pages are sub-pages of the
 * existing Personeel (People) group, beside the CAO's, and the personnel
 * dossier lists an employee's adjustments in a widget.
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
 * @spec openspec/specs/comp-cycles/spec.md#REQ-COMP-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the comp surfaces in the menu and on the personnel dossier.
 */
class CompSurfacesManifestTest extends TestCase {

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
	 * One page of the manifest by id.
	 *
	 * @param string $pageId The page id.
	 *
	 * @return array<string, mixed>
	 */
	private function page(string $pageId): array {
		foreach ($this->manifest()['pages'] as $page) {
			if ($page['id'] === $pageId) {
				return $page;
			}
		}
		self::fail('No page ' . $pageId);
	}//end page()

	/**
	 * No top-level menu entry is a comp surface; SalaryBands and
	 * CompReviewCycles are children of the People group, siblings of Caos.
	 *
	 * @return void
	 */
	public function testCompensationAddsNoTopLevelMenu(): void {
		$menu     = $this->manifest()['menu'];
		$topLevel = array_column($menu, 'id');

		foreach (['SalaryBands', 'CompReviewCycles', 'CompAdjustments'] as $comp) {
			self::assertNotContains($comp, $topLevel, $comp . ' must not be a top-level menu entry');
		}

		$people   = array_values(array_filter($menu, static fn (array $item): bool => $item['id'] === 'EmployeesGroup'))[0];
		$children = array_column($people['children'], 'id');
		self::assertContains('Caos', $children);
		self::assertContains('SalaryBands', $children);
		self::assertContains('CompReviewCycles', $children);

		self::assertFalse($this->page('SalaryBands')['config']['allowCreate']);
		self::assertFalse($this->page('SalaryBandDetail')['config']['allowCreate']);
	}//end testCompensationAddsNoTopLevelMenu()

	/**
	 * The personnel dossier lists the employee's own adjustments and opens
	 * an adjustment's detail page from a row.
	 *
	 * @return void
	 */
	public function testTheDossierListsTheEmployeesAdjustments(): void {
		$lists = [];
		foreach ($this->page('EmployeeDetail')['config']['widgets'] as $widget) {
			$content = $widget['content'] ?? [];
			if (($content['schema'] ?? null) === 'CompAdjustment') {
				$lists[] = $content;
			}
		}

		self::assertCount(1, $lists, 'EmployeeDetail carries one CompAdjustment list');
		self::assertSame(['employeeId' => '@objectId'], $lists[0]['filter']);
		self::assertSame('CompAdjustmentDetail', $lists[0]['rowRoute']);
	}//end testTheDossierListsTheEmployeesAdjustments()
}//end class
