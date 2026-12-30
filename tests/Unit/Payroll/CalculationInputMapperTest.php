<?php

/**
 * CalculationInputMapper unit tests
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
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\CalculationInput;
use OCA\Humaniq\Payroll\CalculationInputMapper;
use PHPUnit\Framework\TestCase;

/**
 * A calculation input becomes the named inputs a jurisdiction pack reads.
 */
class CalculationInputMapperTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var CalculationInputMapper
	 */
	private CalculationInputMapper $mapper;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mapper = new CalculationInputMapper();
	}//end setUp()

	/**
	 * The always-present inputs are mapped one to one.
	 *
	 * @return void
	 */
	public function testBaseInputsAreMapped(): void {
		$inputs = $this->mapper->toPackInputs($this->input([]));

		$this->assertSame(
			[
				'gross'                        => 350000,
				'taxTableColor'                => 'wit',
				'loonheffingskortingToegepast' => true,
				'dateOfBirth'                  => '1990-04-01',
				'awfTariff'                    => 'laag',
				'aofTariff'                    => 'laag',
				'whkPercentage'                => 1.2,
				'verzekeringsplichtig'         => true,
				'thirtyPercentRulingRate'      => 0.0,
				'zvwMode'                      => 'werkgeversheffing',
				'rvuThreshold'                 => 0,
				'rvuFinalLevyRate'             => 0.0,
			],
			$inputs
		);
	}//end testBaseInputsAreMapped()

	/**
	 * Only the known tariff and table values pass through; anything else falls back.
	 *
	 * @return void
	 */
	public function testTariffsAndTableColourAreNormalised(): void {
		$high = $this->mapper->toPackInputs($this->input(['taxTableColor' => 'groen', 'awfTariff' => 'high', 'aofTariff' => 'hoog']));
		$this->assertSame('groen', $high['taxTableColor']);
		$this->assertSame('hoog', $high['awfTariff']);
		$this->assertSame('hoog', $high['aofTariff']);

		// The AWF tariff is read in English, so the Dutch word does not count as high.
		$other = $this->mapper->toPackInputs($this->input(['taxTableColor' => 'blauw', 'awfTariff' => 'hoog', 'aofTariff' => 'high']));
		$this->assertSame('wit', $other['taxTableColor']);
		$this->assertSame('laag', $other['awfTariff']);
		$this->assertSame('laag', $other['aofTariff']);
	}//end testTariffsAndTableColourAreNormalised()

	/**
	 * Without a special payment or pension premium, their inputs are left out.
	 *
	 * @return void
	 */
	public function testEmptySpecialAndPensionAreLeftOut(): void {
		$inputs = $this->mapper->toPackInputs($this->input([]));

		$this->assertArrayNotHasKey('specialPayment', $inputs);
		$this->assertArrayNotHasKey('annualWageReference', $inputs);
		$this->assertArrayNotHasKey('endOfYearRate', $inputs);
		$this->assertArrayNotHasKey('pensionBase', $inputs);
		$this->assertArrayNotHasKey('pensionEmployeePercentage', $inputs);
		$this->assertArrayNotHasKey('pensionEmployerPercentage', $inputs);
	}//end testEmptySpecialAndPensionAreLeftOut()

	/**
	 * A special payment adds its three inputs.
	 *
	 * @return void
	 */
	public function testSpecialPaymentAddsItsInputs(): void {
		$inputs = $this->mapper->toPackInputs(
			$this->input(['specialPaymentCents' => 120000, 'annualWageReferenceCents' => 4200000, 'endOfYearRate' => 0.3697])
		);

		$this->assertSame(120000, $inputs['specialPayment']);
		$this->assertSame(4200000, $inputs['annualWageReference']);
		$this->assertSame(0.3697, $inputs['endOfYearRate']);
		$this->assertArrayNotHasKey('pensionBase', $inputs);
	}//end testSpecialPaymentAddsItsInputs()

	/**
	 * A pension premium adds its three inputs, alongside the other settings.
	 *
	 * @return void
	 */
	public function testPensionPremiumAddsItsInputs(): void {
		$inputs = $this->mapper->toPackInputs(
			$this->input(
				[
					'pensionBaseCents'          => 300000,
					'pensionEmployeePercentage' => 7.5,
					'pensionEmployerPercentage' => 15.0,
					'zvwMode'                   => 'inhouding',
					'rvuThresholdCents'         => 210000,
					'rvuFinalLevyRate'          => 52.0,
				]
			)
		);

		$this->assertSame(300000, $inputs['pensionBase']);
		$this->assertSame(7.5, $inputs['pensionEmployeePercentage']);
		$this->assertSame(15.0, $inputs['pensionEmployerPercentage']);
		$this->assertSame('inhouding', $inputs['zvwMode']);
		$this->assertSame(210000, $inputs['rvuThreshold']);
		$this->assertSame(52.0, $inputs['rvuFinalLevyRate']);
		$this->assertArrayNotHasKey('specialPayment', $inputs);
	}//end testPensionPremiumAddsItsInputs()

	/**
	 * A calculation input with the given fields over a monthly default.
	 *
	 * @param array<string, mixed> $overrides Fields that replace the defaults.
	 *
	 * @return CalculationInput
	 */
	private function input(array $overrides): CalculationInput {
		$defaults = [
			'grossMonthlySalaryCents'      => 350000,
			'taxTableColor'                => 'wit',
			'loonheffingskortingToegepast' => true,
			'dateOfBirth'                  => '1990-04-01',
			'period'                       => '2026-01',
			'awfTariff'                    => 'low',
			'aofTariff'                    => 'laag',
			'whkPercentage'                => 1.2,
			'verzekeringsplichtig'         => true,
		];

		return CalculationInput::fromDecoded(array_merge($defaults, $overrides));
	}//end input()
}//end class
