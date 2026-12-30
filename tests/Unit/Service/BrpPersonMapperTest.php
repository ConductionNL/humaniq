<?php

/**
 * BRP person mapper test
 *
 * The mapping of a BRP person onto the employee fields: name with prefix,
 * a formal birth date only, house number with letter and addition, and a
 * postcode written the Dutch way; empty values are left out.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\BrpPersonMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * BRP person to employee fields.
 */
#[CoversClass(\OCA\Humaniq\Service\BrpPersonMapper::class)]
class BrpPersonMapperTest extends TestCase {

	/**
	 * A full person maps every field, the postcode spaced and the house number composed.
	 *
	 * @return void
	 */
	public function testAFullPersonMapsEveryField(): void {
		$person = [
			'naam' => ['voornamen' => 'Suzanne', 'voorvoegsel' => 'van', 'geslachtsnaam' => 'Dam'],
			'geboorte' => ['datum' => ['type' => 'Datum', 'datum' => '1985-04-12']],
			'verblijfplaats' => ['verblijfadres' => ['korteStraatnaam' => 'Voorhout', 'huisnummer' => '12', 'huisletter' => 'b', 'huisnummertoevoeging' => '2', 'postcode' => '2514ea', 'woonplaats' => 'Den Haag']],
		];

		self::assertSame(
			['firstName' => 'Suzanne', 'lastName' => 'van Dam', 'dateOfBirth' => '1985-04-12', 'straat' => 'Voorhout', 'huisnummer' => '12b-2', 'postcode' => '2514 EA', 'woonplaats' => 'Den Haag'],
			(new BrpPersonMapper())->map($person)
		);
	}//end testAFullPersonMapsEveryField()

	/**
	 * Without a house number there is none; a foreign postcode is kept as given; an incomplete date is left out.
	 *
	 * @return void
	 */
	public function testMissingAndForeignValues(): void {
		$person = [
			'naam' => ['geslachtsnaam' => 'Dam'],
			'geboorte' => ['datum' => ['type' => 'JaarDatum', 'jaar' => 1985]],
			'verblijfplaats' => ['verblijfadres' => ['officieleStraatnaam' => 'Rue de la Loi', 'huisletter' => 'b', 'postcode' => ' B-1040 ']],
		];

		self::assertSame(['lastName' => 'Dam', 'straat' => 'Rue de la Loi', 'postcode' => 'B-1040'], (new BrpPersonMapper())->map($person));
	}//end testMissingAndForeignValues()
}//end class
