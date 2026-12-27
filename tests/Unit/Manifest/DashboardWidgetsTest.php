<?php

/**
 * The Dashboard page of the effective manifest carries steering widgets, not stat tiles.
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
 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the widgets of the Dashboard page.
 */
class DashboardWidgetsTest extends TestCase {

	/**
	 * The widgets of the Dashboard page, read from the effective manifest.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function dashboardWidgets(): array {
		$raw      = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		$manifest = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
		$pages    = array_column($manifest['pages'], null, 'id');
		self::assertArrayHasKey('Dashboard', $pages);

		return $pages['Dashboard']['config']['widgets'];
	}//end dashboardWidgets()

	/**
	 * Humaniq-dashboard-steering-indicators "The widget count drops from fifteen to six": the Dashboard
	 * keeps a short list of steering widgets and none of them is a bare stat tile.
	 *
	 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md
	 *
	 * @return void
	 */
	public function testTheDashboardHasNoStatWidgets(): void {
		$widgets = $this->dashboardWidgets();

		self::assertNotSame([], $widgets);
		self::assertLessThan(15, count($widgets), 'the fifteen-widget dashboard is gone');
		foreach ($widgets as $widget) {
			self::assertNotSame('stat', $widget['widgetKey'] ?? null, 'widget ' . ($widget['id'] ?? '?') . ' is a stat tile');
			self::assertNotSame('stat', $widget['type'] ?? null, 'widget ' . ($widget['id'] ?? '?') . ' is a stat tile');
		}
	}//end testTheDashboardHasNoStatWidgets()
}//end class
