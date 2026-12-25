<?php

/**
 * AmountsPartBasesTest
 *
 * The premium bases of an income relationship line: the high AOF and AWf
 * tariffs move the premium wage to the high column, an uninsured employee
 * has no premium wage and no social-insurance wage.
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
use ReflectionClass;

/**
 * The premium bases of a line.
 */
class AmountsPartBasesTest extends TestCase {

	/**
	 * A line whose result carries the two wages.
	 *
	 * @param string $aof The AOF tariff of the engine input.
	 * @param string $awf The AWf tariff of the payslip.
	 *
	 * @return LineFacts
	 */
	private function facts(string $aof, string $awf): LineFacts {
		$reflection = new ReflectionClass(CalculationResult::class);
		$result = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('taxableWageCents')->setValue($result, 380000);
		$reflection->getProperty('premiumWageCents')->setValue($result, 370000);

		return new LineFacts(
			employee: [],
			contract: [],
			payslip: ['awfTariff' => $awf, 'engineInputSnapshot' => ['aofTariff' => $aof]],
			result: $result,
			period: []
		);
	}//end facts()

	/**
	 * The bases of a line.
	 *
	 * @param LineFacts $facts   The line.
	 * @param bool      $insured Whether the employee is insured.
	 *
	 * @return array<string, int>
	 */
	private function bases(LineFacts $facts, bool $insured): array {
		$method = (new ReflectionClass(AmountsPart::class))->getMethod('bases');

		return $method->invoke(null, $facts, $insured);
	}//end bases()

	/**
	 * Low tariffs put the premium wage in the low columns, high tariffs in the high ones.
	 *
	 * @return void
	 */
	public function testTheTariffPicksTheLowOrTheHighColumn(): void {
		self::assertSame(
			['LnLbPh' => 380000, 'LnSV' => 380000, 'PrlnAofAnwLg' => 370000, 'PrlnAofAnwHg' => 0, 'PrlnWhkAnw' => 370000, 'PrlnAwfAnwLg' => 370000, 'PrlnAwfAnwHg' => 0],
			$this->bases($this->facts(aof: 'laag', awf: 'low'), insured: true)
		);
		self::assertSame(
			['LnLbPh' => 380000, 'LnSV' => 380000, 'PrlnAofAnwLg' => 0, 'PrlnAofAnwHg' => 370000, 'PrlnWhkAnw' => 370000, 'PrlnAwfAnwLg' => 0, 'PrlnAwfAnwHg' => 370000],
			$this->bases($this->facts(aof: 'hoog', awf: 'high'), insured: true)
		);
	}//end testTheTariffPicksTheLowOrTheHighColumn()

	/**
	 * An uninsured employee has no premium wage and no social-insurance wage.
	 *
	 * @return void
	 */
	public function testAnUninsuredEmployeeHasNoPremiumWage(): void {
		self::assertSame(
			['LnLbPh' => 380000, 'LnSV' => 0, 'PrlnAofAnwLg' => 0, 'PrlnAofAnwHg' => 0, 'PrlnWhkAnw' => 0, 'PrlnAwfAnwLg' => 0, 'PrlnAwfAnwHg' => 0],
			$this->bases($this->facts(aof: 'hoog', awf: 'high'), insured: false)
		);
	}//end testAnUninsuredEmployeeHasNoPremiumWage()
}//end class
