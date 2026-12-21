<?php

/**
 * The amounts part of an income relationship line, branch by branch.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll\Loonaangifte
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
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll\Loonaangifte;

use OCA\Humaniq\Payroll\CalculationResult;
use OCA\Humaniq\Payroll\Loonaangifte\AmountsPart;
use OCA\Humaniq\Payroll\Loonaangifte\LineFacts;
use PHPUnit\Framework\TestCase;

/**
 * AmountsPart::cents() and ::group() read the payslip, never the engine alone.
 */
class AmountsPartTest extends TestCase {

	/**
	 * A calculation result from the array form, with the fields a test overrides.
	 *
	 * @param array<string, mixed> $over Field overrides.
	 *
	 * @return CalculationResult
	 */
	private function engineResult(array $over=[]): CalculationResult {
		return new CalculationResult(
			array_merge(
				[
					'grossPayCents' => 300000,
					'loonheffingCents' => 40000,
					'arbeidskortingCents' => 5000,
					'volksverzekeringenCents' => 0,
					'zvwCents' => 0,
					'zvwMode' => 'werkgeversheffing',
					'zvwRate' => 0.0,
					'appliedTaxRate' => 0.0,
					'nettoPayCents' => 0,
					'vakantiegeldReservedCents' => 0,
					'vakantiegeldRate' => 0.0,
					'awfCents' => 7000,
					'aofCents' => 3000,
					'wkoCents' => 500,
					'whkCents' => 400,
					'werknemersverzekeringenCents' => 0,
					'employerChargesCents' => 0,
					'aboveLmax' => false,
					'taxableWageCents' => 290000,
					'premiumWageCents' => 280000,
				],
				$over
			)
		);
	}//end engineResult()

	/**
	 * Facts for a payslip whose withheld loonheffing matches the result.
	 *
	 * @param array<string, mixed> $payslip Payslip overrides.
	 * @param array<string, mixed> $employee Employee fields.
	 * @param array<string, mixed> $contract Contract fields.
	 * @param array<string, mixed> $over Result overrides.
	 *
	 * @return LineFacts
	 */
	private function facts(array $payslip=[], array $employee=[], array $contract=[], array $over=[]): LineFacts {
		return new LineFacts(
			$employee,
			$contract,
			array_merge(['loonheffing' => 400.00, 'specialLoonheffing' => 0], $payslip),
			$this->engineResult($over),
			[]
		);
	}//end facts()

	/**
	 * The taxable wage and the premium bases follow the engine result for an insured employee.
	 *
	 * @return void
	 */
	public function testAnInsuredEmployeeCarriesTheBases(): void {
		$cents = AmountsPart::cents($this->facts(), '11');

		self::assertSame(290000, $cents['LnLbPh']);
		self::assertSame(290000, $cents['LnSV']);
		self::assertSame(280000, $cents['PrlnWhkAnw']);
		self::assertSame(280000, $cents['PrlnAofAnwLg']);
		self::assertSame(0, $cents['PrlnAofAnwHg']);
		self::assertSame(40000, $cents['IngLbPh']);
	}//end testAnInsuredEmployeeCarriesTheBases()

	/**
	 * An employee who is not verzekeringsplichtig has no premium bases, and neither has code 17.
	 *
	 * @return void
	 */
	public function testAnUninsuredEmployeeAndCode17HaveNoPremiumBases(): void {
		$uninsured = $this->facts(['engineInputSnapshot' => ['verzekeringsplichtig' => false]]);
		$cents = AmountsPart::cents($uninsured, '11');
		self::assertSame(290000, $cents['LnLbPh']);
		self::assertSame(0, $cents['LnSV']);
		self::assertSame(0, $cents['PrlnWhkAnw']);

		$dga = AmountsPart::cents($this->facts(), '17');
		self::assertSame(0, $dga['LnSV']);
		self::assertSame(0, $dga['PrlnAwfAnwLg']);
	}//end testAnUninsuredEmployeeAndCode17HaveNoPremiumBases()

	/**
	 * The hoog tariff moves the AOF premium and base to the high elements.
	 *
	 * @return void
	 */
	public function testTheHighAofTariffMovesToTheHighElements(): void {
		$cents = AmountsPart::cents($this->facts(['engineInputSnapshot' => ['aofTariff' => 'hoog']]), '11');

		self::assertSame(0, $cents['PrAofLg']);
		self::assertSame(3000, $cents['PrAofHg']);
		self::assertSame(0, $cents['PrlnAofAnwLg']);
		self::assertSame(280000, $cents['PrlnAofAnwHg']);
	}//end testTheHighAofTariffMovesToTheHighElements()

	/**
	 * The payslip's AWf tariff decides the AWf elements, and the low tariff is the default.
	 *
	 * @return void
	 */
	public function testTheAwfTariffSplitsOnThePayslip(): void {
		$low = AmountsPart::cents($this->facts(), '11');
		self::assertSame(7000, $low['PrAwfLg']);
		self::assertSame(0, $low['PrAwfHg']);

		$high = AmountsPart::cents($this->facts(['awfTariff' => 'high']), '11');
		self::assertSame(0, $high['PrAwfLg']);
		self::assertSame(7000, $high['PrAwfHg']);
		self::assertSame(280000, $high['PrlnAwfAnwHg']);
	}//end testTheAwfTariffSplitsOnThePayslip()

	/**
	 * The Zvw is a withholding or a levy on the employer, never both.
	 *
	 * @return void
	 */
	public function testZvwIsWithheldOrLeviedNeverBoth(): void {
		$withheld = AmountsPart::cents($this->facts(['zvw' => 50.00, 'zvwMode' => 'inhouding']), '11');
		self::assertSame(5000, $withheld['BijdrZvw']);
		self::assertSame(0, $withheld['WghZvw']);

		$levied = AmountsPart::cents($this->facts(['zvw' => 50.00, 'zvwMode' => 'werkgeversheffing']), '11');
		self::assertSame(0, $levied['BijdrZvw']);
		self::assertSame(5000, $levied['WghZvw']);
	}//end testZvwIsWithheldOrLeviedNeverBoth()

	/**
	 * A payslip that cannot be reproduced is a blocking finding on the loonheffing element.
	 *
	 * @return void
	 */
	public function testAPayslipThatDiffersFromTheRecalculationIsFlagged(): void {
		$facts = $this->facts(['loonheffing' => 401.00]);
		AmountsPart::cents($facts, '11');
		self::assertSame('payslip-not-reproducible', $facts->findings()[0]['kind']);
		self::assertSame('IngLbPh', $facts->findings()[0]['element']);

		$none = new LineFacts([], [], ['loonheffing' => 400.00], null, []);
		AmountsPart::cents($none, '11');
		self::assertSame('payslip-not-reproducible', $none->findings()[0]['kind']);

		$clean = $this->facts();
		AmountsPart::cents($clean, '11');
		self::assertSame([], $clean->findings());
	}//end testAPayslipThatDiffersFromTheRecalculationIsFlagged()

	/**
	 * A company car, a retro adjustment and public sector staff are reported, not silently dropped.
	 *
	 * @return void
	 */
	public function testUnsupportedPayrollFeaturesAreReported(): void {
		$facts = $this->facts(['bijtelling' => 100.00, 'retroAdjustment' => -20.00], ['publicSectorRegime' => 'ufo']);
		AmountsPart::cents($facts, '11');

		$byKind = [];
		foreach ($facts->findings() as $finding) {
			$byKind[$finding['kind']] = $finding;
		}

		self::assertSame('blocking', $byKind['company-car-not-supported']['severity']);
		self::assertSame('WrdPrGebrAut', $byKind['company-car-not-supported']['element']);
		self::assertSame('warning', $byKind['retro-adjustment-elsewhere']['severity']);
		self::assertSame('warning', $byKind['public-sector-ufo']['severity']);
		self::assertSame('PrUFO', $byKind['public-sector-ufo']['element']);
		self::assertCount(3, $facts->findings());
	}//end testUnsupportedPayrollFeaturesAreReported()

	/**
	 * The paid hours come from the payslip, then the worked hours, then the contract.
	 *
	 * @return void
	 */
	public function testPaidHoursFallBackInOrder(): void {
		$paid = $this->facts(['hoursPaid' => 150.5, 'hoursWorked' => 90], [], ['hoursPerWeek' => 40]);
		$cents = AmountsPart::cents($paid, '11');
		self::assertSame('151', AmountsPart::group($paid, '11', $cents)['AantVerlU']);

		$worked = $this->facts(['hoursPaid' => 0, 'hoursWorked' => 90], [], ['hoursPerWeek' => 40]);
		self::assertSame('90', AmountsPart::group($worked, '11', [])['AantVerlU']);

		$contract = $this->facts([], [], ['hoursPerWeek' => 36]);
		self::assertSame('156', AmountsPart::group($contract, '11', [])['AantVerlU']);
	}//end testPaidHoursFallBackInOrder()

	/**
	 * Only the contracted income relationships carry the contract wage and hours.
	 *
	 * @return void
	 */
	public function testContractFieldsOnlyOnContractedCodes(): void {
		$facts = $this->facts([], ['grossMonthlySalary' => 3000.50], ['hoursPerWeek' => 36.5]);

		$contracted = AmountsPart::group($facts, '13', []);
		self::assertSame('3000.50', $contracted['Ctrctln']);
		self::assertSame('36.5', $contracted['AantCtrcturenPWk']);

		$other = AmountsPart::group($facts, '12', []);
		self::assertNull($other['Ctrctln']);
		self::assertNull($other['AantCtrcturenPWk']);
		self::assertSame('0.00', $other['BedrRntKstvPersl']);
	}//end testContractFieldsOnlyOnContractedCodes()

	/**
	 * Without a monthly salary the contract wage is the hourly wage over a 52/12 week month.
	 *
	 * @return void
	 */
	public function testContractWageFallsBackToTheHourlyWage(): void {
		$facts = $this->facts([], [], ['hourlyWage' => 20.0, 'hoursPerWeek' => 36]);
		self::assertSame('3120.00', AmountsPart::group($facts, '11', [])['Ctrctln']);

		$empty = $this->facts([], [], []);
		self::assertSame('0.00', AmountsPart::group($empty, '11', [])['Ctrctln']);
		self::assertSame('0', AmountsPart::group($empty, '11', [])['AantCtrcturenPWk']);
	}//end testContractWageFallsBackToTheHourlyWage()

	/**
	 * Every element of the group is present, formatted in euros with two decimals.
	 *
	 * @return void
	 */
	public function testEveryAmountElementIsPresentInEuros(): void {
		$facts = $this->facts();
		$data = AmountsPart::group($facts, '11', AmountsPart::cents($facts, '11'));

		foreach (AmountsPart::AMOUNTS as $element) {
			self::assertArrayHasKey($element, $data);
		}

		self::assertSame('2900.00', $data['LnLbPh']);
		self::assertSame('400.00', $data['IngLbPh']);
		self::assertSame('0.00', $data['PrUFO']);
	}//end testEveryAmountElementIsPresentInEuros()

}//end class
