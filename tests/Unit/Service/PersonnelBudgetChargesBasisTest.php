<?php

/**
 * Humaniq PersonnelBudgetChargesBasisTest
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
 *
 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PersonnelBudgetTotals;
use PHPUnit\Framework\TestCase;

/**
 * The employer-charges ratio comes from the last twelve finalised runs of
 * the scenario's administration, else from the scenario's percentage.
 *
 * @covers \OCA\Humaniq\Service\PersonnelBudgetTotals
 */
class PersonnelBudgetChargesBasisTest extends TestCase {

	/**
	 * A finalised run.
	 *
	 * @param string $period  The period, YYYY-MM.
	 * @param float  $gross   The total gross.
	 * @param float  $charges The total employer charges.
	 * @param string $admin   The administration id.
	 * @param string $status  The run status.
	 *
	 * @return array<string, mixed>
	 */
	private static function payrollRun(string $period, float $gross, float $charges, string $admin = 'a1', string $status = 'paid'): array {
		return ['period' => $period, 'totalGross' => $gross, 'totalEmployerCharges' => $charges, 'administrationId' => $admin, 'status' => $status];
	}//end payrollRun()

	/**
	 * Only the twelve newest finalised runs count, whatever their order.
	 *
	 * @return void
	 */
	public function testOnlyTheTwelveNewestRunsCount(): void {
		$runs = [self::payrollRun(period: '2025-01', gross: 1000.0, charges: 900.0)];
		for ($month = 1; $month <= 12; $month++) {
			$runs[] = self::payrollRun(period: sprintf('2026-%02d', $month), gross: 1000.0, charges: 200.0);
		}

		$basis = (new PersonnelBudgetTotals())->chargesBasis(scenario: ['administrationId' => 'a1'], runs: $runs);

		self::assertSame('payroll-history', $basis['basis']);
		self::assertEqualsWithDelta(0.2, $basis['ratio'], 1e-9);
	}//end testOnlyTheTwelveNewestRunsCount()

	/**
	 * Runs of another administration and runs not yet finalised are left out.
	 *
	 * @return void
	 */
	public function testOtherAdministrationsAndOpenRunsAreLeftOut(): void {
		$runs = [
			self::payrollRun(period: '2026-01', gross: 1000.0, charges: 250.0),
			self::payrollRun(period: '2026-02', gross: 1000.0, charges: 900.0, admin: 'a2'),
			self::payrollRun(period: '2026-03', gross: 1000.0, charges: 900.0, status: 'draft'),
		];

		$basis = (new PersonnelBudgetTotals())->chargesBasis(scenario: ['administrationId' => 'a1'], runs: $runs);

		self::assertEqualsWithDelta(0.25, $basis['ratio'], 1e-9);
	}//end testOtherAdministrationsAndOpenRunsAreLeftOut()

	/**
	 * Without an administration every finalised run counts, and a run without
	 * an administration counts for any administration.
	 *
	 * @return void
	 */
	public function testNoAdministrationCountsEveryRun(): void {
		$runs = [
			self::payrollRun(period: '2026-01', gross: 1000.0, charges: 100.0),
			self::payrollRun(period: '2026-02', gross: 1000.0, charges: 300.0, admin: 'a2'),
		];

		$all = (new PersonnelBudgetTotals())->chargesBasis(scenario: [], runs: $runs);
		self::assertEqualsWithDelta(0.2, $all['ratio'], 1e-9);

		$unassigned = [['period' => '2026-01', 'totalGross' => 1000.0, 'totalEmployerCharges' => 150.0, 'status' => 'posted']];
		$own = (new PersonnelBudgetTotals())->chargesBasis(scenario: ['administrationId' => 'a1'], runs: $unassigned);
		self::assertEqualsWithDelta(0.15, $own['ratio'], 1e-9);
	}//end testNoAdministrationCountsEveryRun()

	/**
	 * Without payroll history the scenario's percentage is used, else none.
	 *
	 * @return void
	 */
	public function testFallbacksWithoutHistory(): void {
		$totals = new PersonnelBudgetTotals();

		self::assertSame(['ratio' => 0.225, 'basis' => 'scenario'], $totals->chargesBasis(scenario: ['employerChargesPercentage' => '22.5'], runs: []));
		self::assertSame(['ratio' => 0.0, 'basis' => 'none'], $totals->chargesBasis(scenario: ['employerChargesPercentage' => 'n/a'], runs: [self::payrollRun(period: '2026-01', gross: 0.0, charges: 0.0)]));
	}//end testFallbacksWithoutHistory()
}//end class
