<?php

/**
 * The NL anchor through the pack path, and its incidence fold.
 *
 * PayrollCalculator::calculate() runs every Dutch figure through the NL
 * jurisdiction pack and the interpreter (its NL helpers are gone, NlPackTest
 * pins that). This pins the full anchor contract on that path and shows the
 * net and employer charges are the incidence fold the pack declares.
 * PayrollCalculatorTest stays unmodified, as REQ-JP-007 requires.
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
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\CalculationInput;
use OCA\Humaniq\Payroll\CalculationLevies;
use OCA\Humaniq\Payroll\CalculationResult;
use OCA\Humaniq\Payroll\CalculationWage;
use OCA\Humaniq\Payroll\InsuranceTariffs;
use OCA\Humaniq\Payroll\PackRepository;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Payroll\TaxTables;
use OCA\Humaniq\Payroll\WageTaxElection;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the NL anchor on the pack path.
 */
class NlPackAnchorTest extends TestCase {

	/**
	 * The anchor: EUR 3.800,00 wit, korting toegepast, below AOW, 2026-02, awf low, aof laag, whk 1,52.
	 *
	 * @return CalculationResult
	 */
	private function anchor(): CalculationResult {
		$input = new CalculationInput(
			wage: new CalculationWage(grossMonthlySalaryCents: 380000, dateOfBirth: '1990-04-12', period: '2026-02'),
			levies: new CalculationLevies(
				wageTax: new WageTaxElection(taxTableColor: 'wit', loonheffingskortingToegepast: true),
				insurance: new InsuranceTariffs(awfTariff: 'low', aofTariff: 'laag', whkPercentage: 1.52)
			)
		);
		return (new PayrollCalculator())->calculate($input, TaxTables::load('nl-2026'));
	}//end anchor()

	/**
	 * Jurisdiction-packs "The anchor contract survives the migration digit-for-digit": every anchor figure,
	 * volksverzekeringen and employer charges included, and the applied rate.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-007
	 *
	 * @return void
	 */
	public function testTheAnchorContractSurvivesDigitForDigit(): void {
		$result = $this->anchor();

		self::assertSame(
			[
				'loonheffing'             => 71883,
				'arbeidskorting'          => 47375,
				'volksverzekeringen'      => 47086,
				'zvw'                     => 23180,
				'werknemersverzekeringen' => 41914,
				'employerCharges'         => 65094,
				'vakantiegeldReserved'    => 30400,
				'nettoPay'                => 308117,
			],
			[
				'loonheffing'             => $result->loonheffingCents,
				'arbeidskorting'          => $result->arbeidskortingCents,
				'volksverzekeringen'      => $result->volksverzekeringenCents,
				'zvw'                     => $result->zvwCents,
				'werknemersverzekeringen' => $result->werknemersverzekeringenCents,
				'employerCharges'         => $result->employerChargesCents,
				'vakantiegeldReserved'    => $result->vakantiegeldReservedCents,
				'nettoPay'                => $result->nettoPayCents,
			]
		);
		self::assertSame(18.92, $result->appliedTaxRate);
	}//end testTheAnchorContractSurvivesDigitForDigit()

	/**
	 * Jurisdiction-packs "NL net emerges from the incidence fold": in the anchor loonheffing is the only
	 * non-zero `reduces-net` step and zvw/awf/aof/wko/whk are `employer-cost`, so net is 380000 - 71883 =
	 * 308117 and employer charges are their sum, 65094.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-003
	 *
	 * @return void
	 */
	public function testNlNetEmergesFromTheIncidenceFold(): void {
		$incidence = [];
		foreach ((new PackRepository())->resolve('NL', '2026-02')->steps() as $step) {
			$incidence[$step['id']] = $step['incidence'];
		}
		foreach (['zvw', 'awf', 'aof', 'wko', 'whk'] as $levy) {
			self::assertSame('employer-cost', $incidence[$levy], $levy . ' is an employer cost');
		}
		self::assertSame('reduces-net', $incidence['loonheffing']);

		$result = $this->anchor();
		self::assertSame(0, $result->specialLoonheffingCents);
		self::assertSame(0, $result->pensionEmployeeCents);

		self::assertSame(308117, $result->grossPayCents - $result->loonheffingCents);
		self::assertSame($result->grossPayCents - $result->loonheffingCents, $result->nettoPayCents);

		$employerCost = ($result->zvwCents + $result->awfCents + $result->aofCents + $result->wkoCents + $result->whkCents);
		self::assertSame(65094, $employerCost);
		self::assertSame($employerCost, $result->employerChargesCents);
	}//end testNlNetEmergesFromTheIncidenceFold()
}//end class
