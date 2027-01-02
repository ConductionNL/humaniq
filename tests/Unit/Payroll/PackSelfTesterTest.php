<?php

/**
 * Tests for the pack self-test, gate 5 of the pack validator.
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Payroll
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\CalculationInputMapper;
use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\Dsl\PackInterpreter;
use OCA\Humaniq\Payroll\JurisdictionPack;
use OCA\Humaniq\Payroll\PackRepository;
use OCA\Humaniq\Payroll\PackSelfTester;
use OCA\Humaniq\Payroll\TaxTables;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PackSelfTester::run().
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Payroll
 */
class PackSelfTesterTest extends TestCase {

	/**
	 * The self-tester as the validator builds it.
	 *
	 * @return PackSelfTester
	 */
	private function tester(): PackSelfTester {
		return new PackSelfTester(interpreter: new PackInterpreter(), mapper: new CalculationInputMapper());
	}//end tester()

	/**
	 * The bundled NL pack reproduces every one of its own golden vectors, leaving no unverified leaf.
	 *
	 * @return void
	 */
	public function testTheBundledPackReproducesItsOwnVectors(): void {
		$pack = (new PackRepository())->resolve('NL', '2026-02');

		$provenance = $this->tester()->run($pack, TaxTables::load($pack->tablesId()));

		$this->assertSame([], array_values(array_unique(array_column($provenance, 'path'))));
	}//end testTheBundledPackReproducesItsOwnVectors()

	/**
	 * A pack with no golden vector never activates.
	 *
	 * @return void
	 */
	public function testAPackWithoutVectorsIsRefused(): void {
		$pack = new JurisdictionPack(
			[
				'id' => 'zz-2026',
				'jurisdiction' => 'ZZ',
				'taxYear' => 2026,
				'packVersion' => '1.0.0',
				'dslVersion' => '1.0',
				'tables' => 'nl-2026',
				'currency' => 'EUR',
				'grossRef' => '@input.gross',
				'inputs' => ['gross' => ['type' => 'cents', 'required' => true]],
				'bindings' => [],
				'steps' => [],
				'selfTest' => ['vectors' => []],
			],
			JurisdictionPack::ORIGIN_UPLOADED
		);

		$this->expectException(DslException::class);
		$this->expectExceptionMessageMatches('/ten minste één golden vector/');

		$this->tester()->run($pack, TaxTables::load('nl-2026'));
	}//end testAPackWithoutVectorsIsRefused()
}//end class
