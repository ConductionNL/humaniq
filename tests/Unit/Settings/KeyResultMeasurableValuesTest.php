<?php

/**
 * Declaration test for the KeyResult measurable values (goals-okr).
 *
 * progress is stored beside the start, target and current values and never
 * replaces them: the schema declares all four as numbers and every seeded Key
 * Result carries the three source values and validates.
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
 * @spec openspec/specs/goals-okr/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

class KeyResultMeasurableValuesTest extends TestCase {

	/**
	 * The schema declares the three source values and progress as numbers.
	 *
	 * @return void
	 */
	public function testTheSchemaStoresTheSourceValuesBesideProgress(): void {
		$properties = RegisterSchemaValidator::schema('KeyResult')['properties'];

		foreach (['startValue', 'targetValue', 'currentValue', 'progress'] as $name) {
			self::assertSame('number', $properties[$name]['type'], $name . ' is stored as a number');
		}
	}//end testTheSchemaStoresTheSourceValuesBesideProgress()

	/**
	 * Every seeded Key Result keeps its start, target and current values and validates.
	 *
	 * @return void
	 */
	public function testEverySeededKeyResultCarriesTheSourceValues(): void {
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-seed.json'), true);
		$seen = 0;
		foreach ($seed['components']['objects'] as $object) {
			if ($object['@self']['schema'] !== 'KeyResult') {
				continue;
			}
			$seen++;
			foreach (['startValue', 'targetValue', 'currentValue'] as $name) {
				self::assertIsNumeric($object[$name] ?? null, $object['@self']['slug'] . ' keeps ' . $name);
			}
			unset($object['@self']);
			$object['objectiveId'] = '6b7f2c1e-3d4a-4b5c-8d9e-0f1a2b3c4d5e';
			self::assertSame([], RegisterSchemaValidator::errors('KeyResult', $object));
		}
		self::assertGreaterThan(0, $seen);
	}//end testEverySeededKeyResultCarriesTheSourceValues()

}//end class
