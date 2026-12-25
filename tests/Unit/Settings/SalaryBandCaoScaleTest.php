<?php

/**
 * Declaration test for a salary band's CAO scale reference (comp-cycles).
 *
 * A SalaryBand may name a collective agreement and one of its pay scales; the
 * pair resolves to a corpus entry whose scale minimum the band sits at or above.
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
 * @spec openspec/specs/comp-cycles/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Standards\CaoRegistry;
use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

class SalaryBandCaoScaleTest extends TestCase {

	/**
	 * The schema stores the agreement and the scale as optional strings.
	 *
	 * @return void
	 */
	public function testTheSchemaStoresTheAgreementAndTheScale(): void {
		$properties = RegisterSchemaValidator::schema('SalaryBand')['properties'];

		foreach (['cao', 'caoSchaal'] as $name) {
			self::assertSame('string', $properties[$name]['type'], $name . ' is a string');
			self::assertTrue($properties[$name]['nullable'], $name . ' is optional');
		}
	}//end testTheSchemaStoresTheAgreementAndTheScale()

	/**
	 * Every seeded band that names an agreement links a corpus entry whose scale minimum it reaches.
	 *
	 * @return void
	 */
	public function testASeededBandLinksTheCorpusScaleItIsAtOrAbove(): void {
		$seed = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-seed.json'), true);
		$linked = 0;
		foreach ($seed['components']['objects'] as $object) {
			if ($object['@self']['schema'] !== 'SalaryBand' || empty($object['cao']) === true) {
				continue;
			}

			$linked++;
			$slug = $object['@self']['slug'];
			self::assertNotNull(CaoRegistry::get($object['cao']), $slug . ' names a corpus entry');
			$minimum = CaoRegistry::minMaandloonCents($object['cao'], (string)$object['caoSchaal']);
			self::assertNotNull($minimum, $slug . ' names a scale the corpus entry has');
			self::assertGreaterThanOrEqual($minimum, $object['minSalary'], $slug . ' is at or above the scale minimum');
		}

		self::assertGreaterThan(0, $linked);
	}//end testASeededBandLinksTheCorpusScaleItIsAtOrAbove()

}//end class
