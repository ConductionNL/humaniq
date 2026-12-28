<?php

/**
 * The WBSO administration pages: the menu follows the wbso feature toggle and
 * the detail page compares the projected afdracht with the RvO amount.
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
 * @spec openspec/changes/wbso-administration/specs/wbso-administration/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Reads src/manifest.json and src/manifest.d/hr-wbso.json.
 */
class WbsoAdministrationManifestTest extends TestCase {

	/**
	 * Decode a manifest file.
	 *
	 * @param string $relative The path under src/.
	 *
	 * @return array<string, mixed>
	 */
	private function read(string $relative): array {
		$path = dirname(__DIR__, 3) . '/src/' . $relative;

		return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
	}//end read()

	/**
	 * The detail page of an hours statement.
	 *
	 * @return array<string, mixed>
	 */
	private function detail(): array {
		foreach ($this->read('manifest.d/hr-wbso.json')['pages'] as $page) {
			if ($page['id'] === 'HoursStatementDetail') {
				return $page;
			}
		}

		self::fail('hr-wbso.json declares no HoursStatementDetail page');
	}//end detail()

	/**
	 * The wbso toggle is declared and off by default.
	 *
	 * @return void
	 */
	public function testTheWbsoToggleIsDeclaredAndOffByDefault(): void {
		$features = array_column(($this->read('manifest.json')['features'] ?? []), null, 'key');

		self::assertArrayHasKey('wbso', $features, 'the base manifest declares the wbso toggle');
		self::assertFalse($features['wbso']['default'], 'WBSO is off until an administrator switches it on');

		// OpenRegister's settings plane reads the declarations from the register configuration.
		$register = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-wbso.json'), true, 512, JSON_THROW_ON_ERROR);
		$declared = array_column(($register['features'] ?? []), null, 'key');
		self::assertSame($features['wbso'], ($declared['wbso'] ?? null), 'the register declares the same toggle as the manifest');
	}//end testTheWbsoToggleIsDeclaredAndOffByDefault()

	/**
	 * Every wbso menu entry follows the toggle.
	 *
	 * @return void
	 */
	public function testEveryWbsoMenuEntryFollowsTheToggle(): void {
		$entries = [];
		foreach ($this->read('manifest.d/hr-wbso.json')['menu'] as $group) {
			foreach (($group['children'] ?? [$group]) as $entry) {
				if (isset($entry['route']) === true) {
					$entries[] = $entry;
				}
			}
		}

		self::assertNotSame([], $entries);
		foreach ($entries as $entry) {
			self::assertSame(['feature' => 'wbso'], ($entry['visibleIf'] ?? null), $entry['id'] . ' is hidden while the toggle is off');
		}
	}//end testEveryWbsoMenuEntryFollowsTheToggle()

	/**
	 * Both amounts show side by side.
	 *
	 * @return void
	 */
	public function testBothAmountsShowSideBySide(): void {
		$widgets = array_column($this->detail()['config']['widgets'], null, 'id');

		$amounts = $widgets['amounts']['content']['include'];
		self::assertContains('projectedAmount', $amounts);
		self::assertContains('rvoAmount', $amounts);
		self::assertSame(1, abs(array_search('rvoAmount', $amounts, true) - array_search('projectedAmount', $amounts, true)), 'the two amounts sit next to each other');
	}//end testBothAmountsShowSideBySide()

	/**
	 * The warning shows only when both amounts are set and differ.
	 *
	 * @return void
	 */
	public function testTheWarningShowsOnlyWhenBothAmountsAreSetAndDiffer(): void {
		$widgets = array_column($this->detail()['config']['widgets'], null, 'id');
		$banner  = $widgets['reconciliation'];

		self::assertSame('banner', $banner['type']);
		self::assertSame('warning', $banner['content']['variant']);
		self::assertEqualsCanonicalizing(
			[
				['field' => 'projectedAmount', 'op' => 'notEmpty'],
				['field' => 'rvoAmount', 'op' => 'notEmpty'],
				['field' => 'rvoAmount', 'op' => 'neq', 'value' => '@object.projectedAmount'],
			],
			$banner['visibleWhen']['all']
		);

		$placed = array_column($this->detail()['config']['layout'], 'widgetId');
		self::assertContains('reconciliation', $placed, 'the warning is on the page');
	}//end testTheWarningShowsOnlyWhenBothAmountsAreSetAndDiffer()
}//end class
