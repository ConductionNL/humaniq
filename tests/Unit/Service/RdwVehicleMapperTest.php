<?php

/**
 * Unit tests for RdwVehicleMapper.
 *
 * Fields the RDW answer does not carry in a usable shape are left out rather
 * than written empty or wrong.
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

use OCA\Humaniq\Service\RdwVehicleMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unusable RDW values are left out.
 */
#[CoversClass(\OCA\Humaniq\Service\RdwVehicleMapper::class)]
class RdwVehicleMapperTest extends TestCase {

	/**
	 * A date not in RDW's YYYYMMDD shape and a non-numeric list price are
	 * left out; the rest is trimmed and mapped.
	 *
	 * @return void
	 */
	public function testAnUnusableDateAndPriceAreLeftOut(): void {
		$mapped = (new RdwVehicleMapper())->map(
			['merk' => ' TESLA ', 'handelsbenaming' => 'MODEL 3', 'datum_eerste_toelating' => '2021-03-01', 'catalogusprijs' => 'onbekend'],
			[['brandstof_omschrijving' => 'Elektriciteit']]
		);

		$this->assertSame(['make' => 'TESLA', 'model' => 'MODEL 3', 'fuelType' => 'fullyElectric'], $mapped);
	}//end testAnUnusableDateAndPriceAreLeftOut()
}//end class
