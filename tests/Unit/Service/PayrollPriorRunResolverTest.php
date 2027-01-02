<?php

/**
 * Tests for the prior-run resolver of the payroll mutation report.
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
 * @spec openspec/specs/payroll-mutation-reports/spec.md#REQ-MUT-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayrollPriorRunResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The prior run is the closest earlier period of the same administration.
 */
#[CoversClass(PayrollPriorRunResolver::class)]
class PayrollPriorRunResolverTest extends TestCase {

	/**
	 * Runs by id: two administrations, several periods.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function runs(): array {
		return [
			'r-jan' => ['id' => 'r-jan', 'administrationId' => 'a1', 'period' => '2026-01'],
			'r-feb' => ['id' => 'r-feb', 'administrationId' => 'a1', 'period' => '2026-02'],
			'r-mar' => ['id' => 'r-mar', 'administrationId' => 'a1', 'period' => '2026-03'],
			'x-feb' => ['id' => 'x-feb', 'administrationId' => 'a2', 'period' => '2026-02'],
			'r-none' => ['id' => 'r-none', 'administrationId' => 'a1', 'period' => ''],
		];
	}//end runs()

	/**
	 * The closest earlier period of the same administration wins.
	 *
	 * @return void
	 */
	public function testTheClosestEarlierPeriodOfTheSameAdministrationIsChosen(): void {
		$runs  = self::runs();
		$prior = (new PayrollPriorRunResolver())->priorRun($runs['r-mar'], $runs);

		$this->assertSame(expected: 'r-feb', actual: $prior['id']);
	}//end testTheClosestEarlierPeriodOfTheSameAdministrationIsChosen()

	/**
	 * Another administration's runs and runs without a period never count.
	 *
	 * @return void
	 */
	public function testAnotherAdministrationAndAnUnsetPeriodAreIgnored(): void {
		$runs  = self::runs();
		$prior = (new PayrollPriorRunResolver())->priorRun($runs['r-feb'], $runs);

		$this->assertSame(expected: 'r-jan', actual: $prior['id']);
	}//end testAnotherAdministrationAndAnUnsetPeriodAreIgnored()

	/**
	 * The first run of an administration has no prior run.
	 *
	 * @return void
	 */
	public function testTheFirstRunHasNoPriorRun(): void {
		$runs = self::runs();

		$this->assertNull(actual: (new PayrollPriorRunResolver())->priorRun($runs['r-jan'], $runs));
		$this->assertNull(actual: (new PayrollPriorRunResolver())->priorRun($runs['x-feb'], $runs));
	}//end testTheFirstRunHasNoPriorRun()

	/**
	 * A run is never its own prior run, even when it is not the latest.
	 *
	 * @return void
	 */
	public function testARunIsNeverItsOwnPriorRun(): void {
		$runs = ['r-1' => ['id' => 'r-1', 'administrationId' => 'a1', 'period' => '2026-05']];

		$this->assertNull(actual: (new PayrollPriorRunResolver())->priorRun($runs['r-1'], $runs));
	}//end testARunIsNeverItsOwnPriorRun()

	/**
	 * A run of the same period is not before it, so it is not the prior run.
	 *
	 * @return void
	 */
	public function testARunOfTheSamePeriodIsNotThePriorRun(): void {
		$runs = [
			'r-1' => ['id' => 'r-1', 'administrationId' => 'a1', 'period' => '2026-05'],
			'r-2' => ['id' => 'r-2', 'administrationId' => 'a1', 'period' => '2026-05'],
		];

		$this->assertNull(actual: (new PayrollPriorRunResolver())->priorRun($runs['r-1'], $runs));
	}//end testARunOfTheSamePeriodIsNotThePriorRun()

}//end class
