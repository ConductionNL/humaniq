<?php

/**
 * Unit tests for CalculationResult read off a minimal pack run: a
 * third-party pack that declares only the required steps and bindings.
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
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\CalculationResult;
use OCA\Humaniq\Payroll\Dsl\PackRunResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Optional figures default to zero, and the Zvw mode to the employer's levy.
 */
#[CoversClass(\OCA\Humaniq\Payroll\CalculationResult::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\PackRunResult::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\DslException::class)]
class CalculationResultMinimalPackTest extends TestCase {

	/**
	 * A pack run with only the required steps and bindings.
	 *
	 * @param array<string, mixed> $bindings Extra bindings.
	 *
	 * @return PackRunResult
	 */
	private function minimalRun(array $bindings = []): PackRunResult {
		$steps = [
			'loonheffing' => 50000,
			'arbeidskorting' => 10000,
			'volksverzekeringen' => 0,
			'zvw' => 12000,
			'appliedTaxRate' => 0.37,
			'vakantiegeld' => 16000,
			'awf' => 500,
			'aof' => 1500,
			'wko' => 100,
			'whk' => 300,
			'werknemersverzekeringen' => 2400,
		];

		return new PackRunResult(
			steps: $steps,
			bindings: array_merge(['zvwRate' => 0.06, 'vakantiegeldRate' => 0.08, 'aboveLmax' => false], $bindings),
			gross: 200000,
			net: 150000,
			employerCharges: 14400,
			provenance: []
		);
	}//end minimalRun()

	/**
	 * Every optional figure reads zero and the gross is all regular wage.
	 *
	 * @return void
	 */
	public function testAMinimalPackReadsZeroForEveryOptionalFigure(): void {
		$result = new CalculationResult($this->minimalRun());

		self::assertSame(200000, $result->grossPayCents);
		self::assertSame(150000, $result->nettoPayCents);
		self::assertSame(12000, $result->zvwCents);
		self::assertSame('werkgeversheffing', $result->zvwMode);
		self::assertSame(0, $result->specialPaymentCents);
		self::assertSame(0.0, $result->specialTaxRate);
		self::assertSame(0, $result->specialLoonheffingCents);
		self::assertSame(0, $result->eindejaarsuitkeringReservedCents);
		self::assertSame(0, $result->taxableWageCents);
		self::assertSame(0, $result->premiumWageCents);
		self::assertSame(0, $result->rvuFinalLevyCents);
		self::assertSame([0, 0, 0], [$result->pensionBaseCents, $result->pensionEmployeeCents, $result->pensionEmployerCents]);
	}//end testAMinimalPackReadsZeroForEveryOptionalFigure()

	/**
	 * Only `inhouding` selects the withheld contribution; any other declared
	 * mode is the employer's levy.
	 *
	 * @return void
	 */
	public function testTheZvwModeBinding(): void {
		self::assertSame('inhouding', (new CalculationResult($this->minimalRun(['zvwMode' => 'inhouding'])))->zvwMode);
		self::assertSame('werkgeversheffing', (new CalculationResult($this->minimalRun(['zvwMode' => 'iets-anders'])))->zvwMode);
	}//end testTheZvwModeBinding()

}//end class
