<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * An install or upgrade creates configuration and no example records.
 *
 * OpenRegister imports `humaniq_register.json` and every `register.d` fragment
 * on install and upgrade, so an object in one of them lands in every production
 * instance. Example people, organisations and payroll records live in
 * `lib/Settings/demo.d` and are imported only when an administrator asks for
 * demo data.
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */
class InstallCarriesNoExampleRecordsTest extends TestCase {
	/**
	 * The schemas whose objects are configuration the app needs to work.
	 *
	 * @var string[]
	 */
	private const CONFIGURATION_SCHEMAS = [
		'LeaveType',
		'ChangeApprovalRule',
		'TimeActivity',
		'DossierRequirement',
		'Normfunctie',
		'report-templates',
	];

	/**
	 * Objects that the install path shipped, by fragment, as `schema => count`.
	 *
	 * @return array<string, array<string, int>>
	 */
	private function installedObjects(): array {
		$root  = dirname(__DIR__, 3) . '/lib/Settings';
		$files = array_merge([$root . '/humaniq_register.json'], (glob($root . '/register.d/*.json') ?: []));

		$found = [];
		foreach ($files as $file) {
			$data = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			foreach (($data['components']['objects'] ?? []) as $object) {
				$schema = ($object['@self']['schema'] ?? ($object['schema'] ?? '?'));
				$found[basename($file)][$schema] = (($found[basename($file)][$schema] ?? 0) + 1);
			}
		}

		return $found;
	}

	/**
	 * A fragment that ships a person or an organisation fails, naming the fragment.
	 *
	 * @return void
	 */
	public function testNoFragmentShipsAnExampleRecord(): void {
		$offences = [];
		foreach ($this->installedObjects() as $fragment => $schemas) {
			$examples = array_diff(array_keys($schemas), self::CONFIGURATION_SCHEMAS);
			if ($examples !== []) {
				$offences[] = $fragment . ' ships ' . implode(', ', $examples) . ' (move it to lib/Settings/demo.d)';
			}
		}

		$this->assertSame([], $offences, implode("\n", $offences));
	}

	/**
	 * The configuration the app needs is still shipped on install.
	 *
	 * @return void
	 */
	public function testTheConfigurationIsStillShipped(): void {
		$shipped = [];
		foreach ($this->installedObjects() as $schemas) {
			foreach ($schemas as $schema => $count) {
				$shipped[$schema] = (($shipped[$schema] ?? 0) + $count);
			}
		}

		foreach (self::CONFIGURATION_SCHEMAS as $schema) {
			$this->assertArrayHasKey($schema, $shipped, $schema . ' configuration must ship on install.');
		}
	}

	/**
	 * The examples are not lost: the demo fragments carry the records the install no longer ships.
	 *
	 * @return void
	 */
	public function testTheExamplesLiveInTheDemoFragments(): void {
		$objects = 0;
		$schemas = [];
		foreach ((glob(dirname(__DIR__, 3) . '/lib/Settings/demo.d/*.json') ?: []) as $file) {
			$data = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
			foreach ($data['components']['objects'] as $object) {
				$objects++;
				$schemas[$object['@self']['schema']] = true;
			}
		}

		$this->assertGreaterThan(200, $objects);
		$this->assertArrayHasKey('Employee', $schemas);
		$this->assertArrayHasKey('hrAdministration', $schemas);
		$this->assertArrayNotHasKey('LeaveType', $schemas);
	}
}
