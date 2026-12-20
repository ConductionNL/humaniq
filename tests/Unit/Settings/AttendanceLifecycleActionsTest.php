<?php

/**
 * The attendance detail page offers no lifecycle edge the register does not declare.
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
 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Compares AttendanceRecordDetail's lifecycleActions with the AttendanceRecord lifecycle.
 */
class AttendanceLifecycleActionsTest extends TestCase {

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
	 * The params of the AttendanceRecordDetail page instance (simpleDetailScaffold).
	 *
	 * @return array<string, mixed>
	 */
	private function page(): array {
		foreach ($this->load('src/manifest.d/hr-attendance.json')['pageInstances'] as $instance) {
			if (($instance['params']['id'] ?? '') === 'AttendanceRecordDetail') {
				return $instance['params'];
			}
		}

		self::fail('AttendanceRecordDetail is not in the attendance manifest fragment');
	}//end page()

	/**
	 * Every action the page offers exists in the register with the same from and to.
	 *
	 * @return void
	 */
	public function testEveryOfferedActionIsADeclaredEdge(): void {
		$declared = $this->load('lib/Settings/register.d/hr-attendance.json')['components']['schemas']['AttendanceRecord']['configuration']['x-openregister-lifecycle'];
		$offered  = $this->page()['lifecycleActions'];
		self::assertSame($declared['field'], $offered['field']);
		self::assertNotEmpty($offered['transitions']);
		foreach ($offered['transitions'] as $action) {
			self::assertArrayHasKey($action['action'], $declared['transitions'], $action['action'] . ' is an invented edge');
			self::assertSame($declared['transitions'][$action['action']]['from'], $action['from']);
			self::assertSame($declared['transitions'][$action['action']]['to'], $action['to']);
		}

		self::assertSame(['sluiten', 'heropenen'], array_keys($declared['transitions']));
	}//end testEveryOfferedActionIsADeclaredEdge()

	/**
	 * Sluiten is reached through the close header action, which supplies the inputs the edge requires.
	 *
	 * @return void
	 */
	public function testSluitenIsTheCloseHeaderAction(): void {
		$actions = array_column($this->page()['headerActions'], null, 'id');
		self::assertArrayHasKey('close-day', $actions);
		self::assertSame('/apps/humaniq/api/attendance/@objectId/close', $actions['close-day']['url']);
		self::assertSame('POST', $actions['close-day']['method']);
		self::assertSame(['field' => 'status', 'op' => 'eq', 'value' => 'open'], $actions['close-day']['visibleWhen']);
	}//end testSluitenIsTheCloseHeaderAction()
}//end class
