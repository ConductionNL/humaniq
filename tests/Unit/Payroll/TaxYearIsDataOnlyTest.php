<?php

/**
 * A new tax year is a data change: a tables document with another id and another WKR percentage is read without PHP changes.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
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
 * @spec openspec/specs/wkr-administration/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\TaxTables;
use PHPUnit\Framework\TestCase;

class TaxYearIsDataOnlyTest extends TestCase {

	/**
	 * A hypothetical nl-2027 document carries its own id and the 2,16% first tranche.
	 *
	 * @return void
	 */
	public function testAHypotheticalNextTaxYearIsReadFromData(): void {
		$document = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Standards/tables/nl-2026.json'), true);
		$document['id'] = 'nl-2027';
		$document['parameters']['wkr']['vrijeRuimteTranche1Percent']['value'] = 2.16;

		$tables = TaxTables::fromDocument($document, 'nl-2027 (test)');

		self::assertSame('nl-2027', $tables->documentId(), 'the engineVersion stamp is the document id');
		self::assertSame(2.16, $tables->wkr()['tranche1Percent'], 'the percentage comes from the data');
		self::assertNotSame(
			TaxTables::load('nl-2026')->wkr()['tranche1Percent'],
			$tables->wkr()['tranche1Percent'],
			'the bundled year keeps its own percentage'
		);
	}//end testAHypotheticalNextTaxYearIsReadFromData()

}//end class
