<?php

/**
 * CarriedUserPreferences builds the `user_preferences` initial state.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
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
 * @spec openspec/specs/first-time-setup/spec.md#REQ-FTS-013
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Support\CarriedUserPreferences;
use OCP\IConfig;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CarriedUserPreferences.
 */
class CarriedUserPreferencesTest extends TestCase {

	/**
	 * A config holding the given humaniq user values for `ann`.
	 *
	 * @param array<string, string> $values The stored values by key.
	 *
	 * @return IConfig
	 */
	private function config(array $values): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserKeys')->willReturnCallback(static fn (string $uid, string $app): array => $uid === 'ann' && $app === 'humaniq' ? array_keys($values) : []);
		$config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, string $default): string => $values[$key] ?? $default
		);

		return $config;
	}//end config()

	/**
	 * Only `pref_` values are carried, keyed without the prefix; an empty one is left out.
	 *
	 * @return void
	 */
	public function testOnlySetPreferencesAreCarried(): void {
		$carried = (new CarriedUserPreferences($this->config(
			[
				'pref_columnsemployees'  => '["name","department"]',
				'pref_cnsavedviewmenu'   => '[]',
				'pref_dashboard-layout'  => '',
				'active_administration_id' => 'ADM-1',
			]
		)))->carried('ann');

		$this->assertEquals(
			['values' => (object) ['columnsemployees' => '["name","department"]', 'cnsavedviewmenu' => '[]']],
			$carried
		);
	}//end testOnlySetPreferencesAreCarried()

	/**
	 * A reader with no preferences gets an empty object, so every key reads as never set.
	 *
	 * @return void
	 */
	public function testNoPreferencesIsAnEmptyObject(): void {
		$carried = (new CarriedUserPreferences($this->config([])))->carried('ann');

		$this->assertSame('{"values":{}}', json_encode($carried));
	}//end testNoPreferencesIsAnEmptyObject()

	/**
	 * Two stored keys that reduce to one lookup key cannot both be carried, so nothing is.
	 *
	 * @return void
	 */
	public function testCollidingKeysCarryNothing(): void {
		$carried = (new CarriedUserPreferences($this->config(['pref_columns.Employees' => 'a', 'pref_columnsemployees' => 'b'])))->carried('ann');

		$this->assertNull($carried);
	}//end testCollidingKeysCarryNothing()

	/**
	 * Values past the size limit are not carried.
	 *
	 * @return void
	 */
	public function testTooLargeCarriesNothing(): void {
		$carried = (new CarriedUserPreferences($this->config(['pref_a' => str_repeat('x', CarriedUserPreferences::MAX_BYTES), 'pref_b' => 'y'])))->carried('ann');

		$this->assertNull($carried);
	}//end testTooLargeCarriesNothing()
}//end class
