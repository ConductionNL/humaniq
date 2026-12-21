<?php

/**
 * Unit tests for the AOW-age table-set switch of PayrollCalculator.
 *
 * The AOW-age variant is not PHP: the nl-2026 pack's `ageReached` predicate
 * selects the AOW-age schijven set and the AOW-age heffingskortingen columns
 * from the first day of the month in which the employee reaches the tables'
 * AOW-leeftijd. These tests pin the figures the scenario names (17,85 %,
 * AHK 1.556, the AOW ARK column, ouderenkorting) and the month the switch
 * falls in, against the real nl-2026 tables.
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
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\CalculationInput;
use OCA\Humaniq\Payroll\CalculationLevies;
use OCA\Humaniq\Payroll\CalculationResult;
use OCA\Humaniq\Payroll\CalculationWage;
use OCA\Humaniq\Payroll\InsuranceTariffs;
use OCA\Humaniq\Payroll\PayrollCalculator;
use OCA\Humaniq\Payroll\TaxTables;
use OCA\Humaniq\Payroll\WageTaxElection;
use PHPUnit\Framework\TestCase;

/**
 * AOW-age employees run the reduced volksverzekeringen path (REQ-PCE-002).
 *
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-002
 */
class AowAgeSwitchTest extends TestCase {

	/**
	 * The AOW-age columns carry the figures the scenario names: a 17,85 %
	 * first bracket (no AOW premium in it), AHK maximum 1.556 with its own
	 * afbouw factor, and the ARK factors of the AOW column (about half).
	 *
	 * @return void
	 */
	public function testTheAowColumnsCarryTheScenarioFigures(): void {
		$tables = TaxTables::load('nl-2026');

		$aowFirst   = $tables->schijven('aowBorn1946OrLater')[0];
		$belowFirst = $tables->schijven('belowAow')[0];
		$premiums   = $tables->volksverzekeringenRates();

		$this->assertSame(17.85, $aowFirst['percentage']);
		$this->assertSame($belowFirst['tot'], $aowFirst['tot']);
		// The first bracket without the AOW premium is the AOW-age bracket.
		$this->assertEqualsWithDelta($belowFirst['percentage'] - $premiums['aow'], $aowFirst['percentage'], 0.0001);

		$this->assertSame(155600, $tables->ahk(true)['m1']);
		$this->assertSame(0.03195, $tables->ahk(true)['a1']);
		$this->assertSame(311500, $tables->ahk(false)['m1']);

		$arkAow   = $tables->ark(true);
		$arkBelow = $tables->ark(false);
		$this->assertSame(0.04156, $arkAow['o1']);
		$this->assertSame(0.15483, $arkAow['o2']);
		$this->assertSame(0.0325, $arkAow['a1']);
		$this->assertSame(0.08324, $arkBelow['o1']);
		$this->assertSame($arkBelow['g1'], $arkAow['g1']);

		$ouk = $tables->ouk();
		$this->assertGreaterThan(0, $ouk['m1']);

	}//end testTheAowColumnsCarryTheScenarioFigures()

	/**
	 * Born 1959-03-15, EUR 3.800,00 a month, wit, with korting, period 2026-06:
	 * the AOW-age path. Loonheffing, arbeidskorting and the volksverzekeringen
	 * line are the AOW-age figures, not the below-AOW anchor's (71883 / 47375 /
	 * 47086 cents for the same wage).
	 *
	 * @return void
	 */
	public function testAnAowAgeEmployeeGetsTheReducedVolksverzekeringenPath(): void {
		$aow   = $this->calculate(dateOfBirth: '1959-03-15', period: '2026-06');
		$below = $this->calculate(dateOfBirth: '1990-04-12', period: '2026-06');

		$this->assertSame(29142, $aow->loonheffingCents);
		$this->assertSame(23658, $aow->arbeidskortingCents);
		$this->assertSame(11687, $aow->volksverzekeringenCents);
		$this->assertSame(350858, $aow->nettoPayCents);
		$this->assertSame(7.67, $aow->appliedTaxRate);

		$this->assertSame(71883, $below->loonheffingCents);
		$this->assertSame(47375, $below->arbeidskortingCents);
		$this->assertSame(47086, $below->volksverzekeringenCents);

		// The ARK of the AOW column is roughly half the below-AOW one.
		$this->assertEqualsWithDelta(0.5, ($aow->arbeidskortingCents / $below->arbeidskortingCents), 0.01);
		$this->assertSame($below->taxableWageCents, $aow->taxableWageCents);

	}//end testAnAowAgeEmployeeGetsTheReducedVolksverzekeringenPath()

	/**
	 * The switch falls on the first day of the month in which the employee
	 * reaches 67: born 1959-03-15 is below-AOW in 2026-02 and AOW-age from
	 * 2026-03 on, the birthday month itself included.
	 *
	 * @return void
	 */
	public function testTheSwitchFallsOnTheMonthOfTheBirthday(): void {
		$before  = $this->calculate(dateOfBirth: '1959-03-15', period: '2026-02');
		$month   = $this->calculate(dateOfBirth: '1959-03-15', period: '2026-03');
		$younger = $this->calculate(dateOfBirth: '1990-04-12', period: '2026-02');

		$this->assertSame($younger->loonheffingCents, $before->loonheffingCents);
		$this->assertSame($younger->volksverzekeringenCents, $before->volksverzekeringenCents);
		$this->assertSame(29142, $month->loonheffingCents);
		$this->assertSame(11687, $month->volksverzekeringenCents);

	}//end testTheSwitchFallsOnTheMonthOfTheBirthday()

	/**
	 * Run the calculator for the scenario's wage and levies.
	 *
	 * @param string $dateOfBirth The employee's date of birth.
	 * @param string $period      The run period (YYYY-MM).
	 *
	 * @return CalculationResult
	 */
	private function calculate(string $dateOfBirth, string $period): CalculationResult {
		$input = new CalculationInput(
			wage: new CalculationWage(
				grossMonthlySalaryCents: 380000,
				dateOfBirth: $dateOfBirth,
				period: $period
			),
			levies: new CalculationLevies(
				wageTax: new WageTaxElection(
					taxTableColor: 'wit',
					loonheffingskortingToegepast: true
				),
				insurance: new InsuranceTariffs(
					awfTariff: 'low',
					aofTariff: 'laag',
					whkPercentage: 1.52
				)
			)
		);

		return (new PayrollCalculator())->calculate($input, TaxTables::load('nl-2026'));

	}//end calculate()
}//end class
