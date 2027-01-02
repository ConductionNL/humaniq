<?php

/**
 * Unit tests for PackSelfTester, the golden-vector self-test of a pack.
 *
 * The class runs every vector a pack declares through the interpreter and
 * refuses the pack on a mismatch. These tests call it directly, next to the
 * PackValidator tests that reach it through validate().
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
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\JurisdictionPack;
use OCA\Humaniq\Payroll\PackSelfTester;
use OCA\Humaniq\Payroll\TaxTables;
use PHPUnit\Framework\TestCase;

/**
 * Tests for running a pack's golden vectors.
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
 */
class PackSelfTesterTest extends TestCase {

	/**
	 * A pack that reproduces its own vectors passes and reports no unverified provenance.
	 *
	 * @return void
	 */
	public function testPassingVectorsReturnNoProvenance(): void {
		$vectors = [$this->vector(90000), $this->vector(90000)];

		$this->assertSame([], $this->selfTest($this->pack(['selfTest' => ['vectors' => $vectors]])));

	}//end testPassingVectorsReturnNoProvenance()

	/**
	 * A mismatch is refused, naming the expected and the computed value.
	 *
	 * @return void
	 */
	public function testAMismatchIsRefusedWithBothValues(): void {
		$this->expectException(DslException::class);
		$this->expectExceptionMessageMatches('/verwacht 99999 cent, berekend 90000 cent/');

		$this->selfTest($this->pack(['selfTest' => ['vectors' => [$this->vector(99999)]]]));

	}//end testAMismatchIsRefusedWithBothValues()

	/**
	 * The second vector failing is reported by its position.
	 *
	 * @return void
	 */
	public function testAFailingVectorIsNamedByItsPosition(): void {
		$this->expectException(DslException::class);
		$this->expectExceptionMessageMatches('/golden vector #1/');

		$this->selfTest($this->pack(['selfTest' => ['vectors' => [$this->vector(90000), $this->vector(1)]]]));

	}//end testAFailingVectorIsNamedByItsPosition()

	/**
	 * A pack without vectors is refused.
	 *
	 * @return void
	 */
	public function testAPackWithoutVectorsIsRefused(): void {
		$this->expectException(DslException::class);
		$this->expectExceptionMessageMatches('/ten minste één golden vector/');

		$this->selfTest($this->pack(['selfTest' => ['vectors' => []]]));

	}//end testAPackWithoutVectorsIsRefused()

	/**
	 * A vector without a period is refused.
	 *
	 * @return void
	 */
	public function testAVectorWithoutAPeriodIsRefused(): void {
		$this->expectException(DslException::class);
		$this->expectExceptionMessageMatches('/golden vector #0 mist "period"/');

		$this->selfTest($this->pack(['selfTest' => ['vectors' => [['input' => ['gross' => 1], 'expected' => []]]]]));

	}//end testAVectorWithoutAPeriodIsRefused()

	/**
	 * An uploaded pack cannot point a vector at a repository fixture.
	 *
	 * @return void
	 */
	public function testAnUploadedPackCannotUseAFixture(): void {
		$this->expectException(DslException::class);
		$this->expectExceptionMessageMatches('/alleen een meegeleverd pack mag naar een fixture verwijzen/');

		$this->selfTest($this->pack(['selfTest' => ['fixtureMap' => ['net' => '@net'], 'vectors' => [['$fixture' => 'payroll-2026/anchor.json']]]]));

	}//end testAnUploadedPackCannotUseAFixture()

	/**
	 * A vector may assert a binding, and a reference outside the result vocabulary is refused.
	 *
	 * @return void
	 */
	public function testABindingCanBeAssertedButAnInputCannot(): void {
		$bindings = [['id' => 'half', 'op' => 'derive', 'using' => ['op' => 'expr', 'expression' => '@input.gross / 2']]];
		$vector   = $this->vector(90000);
		$vector['expected']['@binding.half'] = 50000;

		$this->assertSame([], $this->selfTest($this->pack(['bindings' => $bindings, 'selfTest' => ['vectors' => [$vector]]])));

		$vector['expected'] = ['@input.gross' => 100000];
		$this->expectException(DslException::class);
		$this->expectExceptionMessageMatches('/onbekende selfTest-verwijzing "@input.gross"/');
		$this->selfTest($this->pack(['selfTest' => ['vectors' => [$vector]]]));

	}//end testABindingCanBeAssertedButAnInputCannot()

	/**
	 * Run the self-test of a pack against the real NL tables.
	 *
	 * @param JurisdictionPack $pack The pack.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function selfTest(JurisdictionPack $pack): array {
		return (new PackSelfTester())->run($pack, TaxTables::load('nl-2026'));

	}//end selfTest()

	/**
	 * An inline golden vector expecting a given net.
	 *
	 * @param int $net The expected net, in cents.
	 *
	 * @return array<string, mixed>
	 */
	private function vector(int $net): array {
		return [
			'period' => '2026-02',
			'input' => ['gross' => 100000],
			'expected' => ['@net' => $net],
		];

	}//end vector()

	/**
	 * A minimal uploaded pack that takes 10% tax off the gross.
	 *
	 * @param array<string, mixed> $overrides Fields to override.
	 *
	 * @return JurisdictionPack
	 */
	private function pack(array $overrides = []): JurisdictionPack {
		$data = array_merge(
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
				'steps' => [
					[
						'id' => 'tax',
						'op' => 'expr',
						'incidence' => 'reduces-net',
						'expression' => '@input.gross * 10 / 100',
						'round' => ['mode' => 'nearest', 'unit' => 'cent'],
					],
				],
				'selfTest' => ['vectors' => [$this->vector(90000)]],
			],
			$overrides
		);

		return new JurisdictionPack($data, JurisdictionPack::ORIGIN_UPLOADED);

	}//end pack()
}//end class
