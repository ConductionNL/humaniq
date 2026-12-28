<?php

/**
 * Unit tests for MachineReadableZone's check digit and expiry date.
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
 *
 * @spec openspec/specs/dossier-completeness/spec.md#REQ-DCP-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\MachineReadableZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The ICAO 9303 check digit and the zone's expiry date.
 */
#[CoversClass(\OCA\Humaniq\Service\MachineReadableZone::class)]
class MachineReadableZoneTest extends TestCase {

	/**
	 * The ICAO 9303 specimen: a filler counts as zero.
	 *
	 * @return void
	 */
	public function testTheCheckDigitCountsAFillerAsZero(): void {
		$zone = new MachineReadableZone();

		self::assertSame('3', $zone->checkDigit('L898902C<'));
		self::assertSame('6', $zone->checkDigit('L898902C3'));
		self::assertSame('3', $zone->checkDigit('l898902c<'), 'lower case reads as upper case');
	}//end testTheCheckDigitCountsAFillerAsZero()

	/**
	 * An expiry that is no calendar date reads as empty.
	 *
	 * @return void
	 */
	public function testAnImpossibleExpiryIsEmpty(): void {
		$zoneDate = new \ReflectionMethod(MachineReadableZone::class, 'zoneDate');
		$zone = new MachineReadableZone();

		self::assertSame('2031-03-09', $zoneDate->invoke($zone, '310309'));
		self::assertSame('', $zoneDate->invoke($zone, '311332'));
		self::assertSame('', $zoneDate->invoke($zone, '3103'));
	}//end testAnImpossibleExpiryIsEmpty()

}//end class
