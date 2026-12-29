<?php

/**
 * Unit tests for TaxTableSetService.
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

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\TaxTableSetService;
use OCA\Humaniq\Tests\Unit\Support\PackFixtures;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Validating, storing and reading uploaded tax tables.
 */
#[CoversClass(\OCA\Humaniq\Service\TaxTableSetService::class)]
#[UsesClass(\OCA\Humaniq\Payroll\TaxTables::class)]
final class TaxTableSetServiceTest extends TestCase {

	/**
	 * An id that is not country-year is refused.
	 *
	 * @return void
	 */
	public function testAnIdThatIsNotCountryYearIsRefused(): void {
		$document       = PackFixtures::tables('nl-2027');
		$document['id'] = 'NL2027';

		$this->expectException(DslException::class);
		$this->expectExceptionMessage('Tabellen: "id" moet de vorm land-jaar hebben, zoals nl-2027.');
		(new TaxTableSetService($this->createMock(RecordStoreInterface::class)))->validate($document);
	}//end testAnIdThatIsNotCountryYearIsRefused()

	/**
	 * A year that does not match the id is refused.
	 *
	 * @return void
	 */
	public function testAYearThatDoesNotMatchTheIdIsRefused(): void {
		$document         = PackFixtures::tables('nl-2027');
		$document['year'] = 2026;

		$this->expectException(DslException::class);
		$this->expectExceptionMessage('Tabellen: "year" komt niet overeen met nl-2027.');
		(new TaxTableSetService($this->createMock(RecordStoreInterface::class)))->validate($document);
	}//end testAYearThatDoesNotMatchTheIdIsRefused()

	/**
	 * A leaf without a source is refused.
	 *
	 * @return void
	 */
	public function testALeafWithoutASourceIsRefused(): void {
		$document = PackFixtures::tables('nl-2027');
		$document['parameters']['zvw']['inhouding']['source'] = ' ';

		$this->expectException(DslException::class);
		$this->expectExceptionMessage('Tabellen: zvw.inhouding mist "source" of "verified".');
		(new TaxTableSetService($this->createMock(RecordStoreInterface::class)))->validate($document);
	}//end testALeafWithoutASourceIsRefused()

	/**
	 * Storing deactivates every earlier active set of the same id, then saves the new one.
	 *
	 * @return void
	 */
	public function testStoringDeactivatesTheEarlierActiveSet(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->expects(self::once())->method('findFiltered')
			->with('TaxTableSet', ['tablesId' => 'nl-2027', 'active' => true])
			->willReturn([['id' => 'set-old', 'tablesId' => 'nl-2027', 'active' => true]]);
		$saves = [];
		$gateway->expects(self::exactly(2))->method('save')->willReturnCallback(
			static function (array $payload, string $schema, ?string $uuid = null) use (&$saves): object {
				$saves[] = [$payload, $schema, $uuid];
				return new \stdClass();
			}
		);

		$stored = (new TaxTableSetService($gateway))->store(PackFixtures::tables('nl-2027'));

		self::assertSame([['id' => 'set-old', 'tablesId' => 'nl-2027', 'active' => false], 'TaxTableSet', 'set-old'], $saves[0]);
		self::assertSame($stored, $saves[1][0]);
		self::assertNull($saves[1][2]);
		self::assertTrue($stored['active']);
		self::assertSame('NL', $stored['jurisdiction']);
	}//end testStoringDeactivatesTheEarlierActiveSet()

	/**
	 * The stored provenance names every unverified leaf, nested or not, with
	 * what to check it against; verified leaves and scalar notes are left out.
	 *
	 * @return void
	 */
	public function testTheProvenanceNamesEveryUnverifiedLeaf(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->method('findFiltered')->willReturn([]);
		$document = PackFixtures::tables('nl-2027');
		$document['parameters'] = [
			'note' => 'scalar, not a leaf',
			'zvw' => [
				'inhouding' => ['value' => 4.85, 'verified' => true],
				'maximum' => ['value' => 75864, 'verified' => false, 'checkAgainst' => 'Handboek 2027'],
				'deep' => ['level' => ['value' => 1, 'checkAgainst' => 'Nieuwsbrief']],
			],
			'verified' => ['all' => ['value' => 1, 'verified' => true]],
		];

		$stored = (new TaxTableSetService($gateway))->store($document);

		self::assertSame('zvw.maximum (Handboek 2027); zvw.deep.level (Nieuwsbrief)', $stored['provenance']);
	}//end testTheProvenanceNamesEveryUnverifiedLeaf()

	/**
	 * A stored row whose document is not JSON is skipped; none left reads as null.
	 *
	 * @return void
	 */
	public function testActiveTablesSkipsAnUnreadableDocument(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->method('findFiltered')->with('TaxTableSet', ['tablesId' => 'nl-2027', 'active' => true])
			->willReturnOnConsecutiveCalls([['id' => 'set-1', 'document' => '{not json']], [['id' => 'set-1', 'document' => '{not json'], ['id' => 'set-2', 'document' => '{"id":"nl-2027"}']]);
		$service = new TaxTableSetService($gateway);

		self::assertNull($service->activeTables('nl-2027'));
		self::assertSame(['id' => 'nl-2027'], $service->activeTables('nl-2027'));
	}//end testActiveTablesSkipsAnUnreadableDocument()
}//end class
