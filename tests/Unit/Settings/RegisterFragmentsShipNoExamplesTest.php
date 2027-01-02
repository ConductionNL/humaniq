<?php

/**
 * The register fragments ship configuration only, never an example person or organisation.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/setup-walkthrough/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Every object under `components.objects` in the install register and its
 * `register.d` fragments is imported on install and on every upgrade, so only
 * configuration the app needs may live there. Example people and their records
 * belong in the demo dataset that DemoDataService imports on request.
 */
class RegisterFragmentsShipNoExamplesTest extends TestCase {

	/**
	 * The schemas whose objects are configuration, not records of a person or organisation.
	 *
	 * @var list<string>
	 */
	private const CONFIGURATION_SCHEMAS = [
		'ChangeApprovalRule',
		'DossierRequirement',
		'LeaveType',
		'Normfunctie',
		'TimeActivity',
		'report-templates',
	];

	/**
	 * Each install-path object belongs to a configuration schema.
	 *
	 * @return void
	 */
	public function testInstallRegisterShipsOnlyConfiguration(): void {
		$settings = dirname(__DIR__, 3).'/lib/Settings';
		$files    = array_merge([$settings.'/humaniq_register.json'], (glob($settings.'/register.d/*.json') ?: []));

		$offending = [];
		foreach ($files as $file) {
			$register = json_decode((string) file_get_contents($file), true);
			$this->assertIsArray($register, basename($file).' is not valid JSON');
			foreach (($register['components']['objects'] ?? []) as $object) {
				$schema = (string) ($object['@self']['schema'] ?? ($object['schema'] ?? ''));
				if (in_array($schema, self::CONFIGURATION_SCHEMAS, true) === false) {
					$offending[basename($file).': '.$schema] = true;
				}
			}
		}

		$this->assertSame([], array_keys($offending), 'These fragments ship example objects on install');

	}//end testInstallRegisterShipsOnlyConfiguration()
}//end class
