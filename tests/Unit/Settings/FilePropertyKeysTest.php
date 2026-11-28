<?php

/**
 * File property keys
 *
 * OpenRegister refuses a property key outside its property vocabulary and
 * then skips the WHOLE schema on import: Expense was never created on OR main
 * because its receipt field carried the HTML input keys `accept` and
 * `capture`. A file property says which types it takes with `allowedTypes`
 * (OpenRegister's key, which nextcloud-vue reads for the input's accept) and
 * which camera a phone opens with the vendor key `x-capture`.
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
 * @spec openspec/specs/self-service-mobile/spec.md#Requirement:-The-everyday-tasks-SHALL-be-one-tap-from-the-start-page-(REQ-MOB-003)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Service\RegisterConfigReader;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class FilePropertyKeysTest extends TestCase {

	/**
	 * HTML input keys OpenRegister's property vocabulary does not hold.
	 *
	 * @var array<int, string>
	 */
	private const REFUSED = ['accept', 'capture'];

	/**
	 * The schemas of the shipped register and of the mock register.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemas(): array {
		$real = ((new RegisterConfigReader(new NullLogger()))->read()['data']['components']['schemas'] ?? []);
		$mock = json_decode((string)file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/humaniq_mock_register.json'), true);
		$out  = [];
		foreach ($real as $name => $schema) {
			$out['register:' . $name] = $schema;
		}

		foreach (($mock['components']['schemas'] ?? []) as $name => $schema) {
			$out['mock:' . $name] = $schema;
		}

		return $out;
	}//end schemas()

	/**
	 * No property carries a key OpenRegister refuses.
	 *
	 * @return void
	 */
	public function testNoPropertyCarriesAnInputKeyOpenRegisterRefuses(): void {
		$found = [];
		foreach (self::schemas() as $name => $schema) {
			foreach ((array)($schema['properties'] ?? []) as $property => $definition) {
				$definition = (array)$definition;
				foreach ([$definition, (array)($definition['items'] ?? [])] as $level) {
					foreach (self::REFUSED as $key) {
						if (array_key_exists($key, $level) === true) {
							$found[] = $name . '.' . $property . '.' . $key;
						}
					}
				}
			}
		}

		self::assertSame([], $found);
	}//end testNoPropertyCarriesAnInputKeyOpenRegisterRefuses()

	/**
	 * The receipt takes photos and PDFs and opens the rear camera.
	 *
	 * @return void
	 */
	public function testTheReceiptTakesPhotosAndPdfsAndOpensTheRearCamera(): void {
		$schemas = self::schemas();
		foreach (['register:Expense', 'mock:Expense'] as $name) {
			$receipt = $schemas[$name]['properties']['receiptFile'];
			self::assertSame(['image/jpeg', 'image/png', 'image/heic', 'image/webp', 'application/pdf'], $receipt['allowedTypes'], $name);
			self::assertSame('environment', $receipt['x-capture'], $name);
		}
	}//end testTheReceiptTakesPhotosAndPdfsAndOpensTheRearCamera()
}//end class
