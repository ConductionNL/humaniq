<?php

/**
 * The UBD message: the bronbericht block carries the sender and nests the payee lines.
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
 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DOMDocument;
use DOMXPath;
use OCA\Humaniq\Service\UbdMessage;
use PHPUnit\Framework\TestCase;

/**
 * Tests for UbdMessage::render.
 */
final class UbdMessageTest extends TestCase {

	/**
	 * The sender block holds name, address and loonheffingennummer; payee lines sit inside IHPbron.
	 *
	 * @return void
	 */
	public function testBronberichtCarriesTheSenderAndTheLines(): void {
		$header = [
			'aanmaakmoment'       => '2026-01-31T10:00:00',
			'leveringsId'         => 'L1',
			'relNr'               => '1',
			'software'            => 'Humaniq',
			'softwareVersion'     => '1.0',
			'name'                => 'Acme BV',
			'loonheffingennummer' => '123456789L01',
			'postalAddress'       => 'Straat 1, 1234AB Plaats',
		];
		$line = [
			'meldingsId'  => 'M1',
			'amount'      => '100.00',
			'paidOn'      => '2026-01-15',
			'lastName'    => 'Jansen',
			'initials'    => 'J',
			'dateOfBirth' => '1980-01-01',
			'street'      => 'Dorpsstraat',
			'houseNumber' => '2',
			'postcode'    => '1234AB',
			'city'        => 'Plaats',
			'country'     => 'NL',
			'bsn'         => '111222333',
		];

		$doc = new DOMDocument();
		$doc->loadXML(UbdMessage::render(header: $header, lines: [$line]));
		$xp = new DOMXPath($doc);
		$xp->registerNamespace('u', UbdMessage::NS);

		$this->assertSame('Acme BV', $xp->evaluate('string(//u:bronbericht/u:naamBron)'));
		$this->assertSame('Straat 1, 1234AB Plaats', $xp->evaluate('string(//u:adresBron/u:adresvrij/u:adresregel)'));
		$this->assertSame('NL', $xp->evaluate('string(//u:adresBron/u:adresvrij/u:land)'));
		$this->assertSame('123456789L01', $xp->evaluate('string(//u:IHPbron/u:LHnrBron)'));
		$this->assertSame(1.0, $xp->evaluate('count(//u:IHPbron/u:Uitbetalingsmelding)'));
	}//end testBronberichtCarriesTheSenderAndTheLines()
}//end class
