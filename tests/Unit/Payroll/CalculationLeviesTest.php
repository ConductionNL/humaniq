<?php

/**
 * Unit tests for CalculationLevies: the wage tax election and insurance tariffs of one calculation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\CalculationLevies;
use OCA\Humaniq\Payroll\InsuranceTariffs;
use OCA\Humaniq\Payroll\WageTaxElection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * CalculationLevies holds the election and tariffs it is given and defaults the early-retirement levy to none.
 *
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
 */
#[CoversClass(CalculationLevies::class)]
#[UsesClass(InsuranceTariffs::class)]
#[UsesClass(WageTaxElection::class)]
final class CalculationLeviesTest extends TestCase {

	/**
	 * Without early-retirement figures the final levy is zero.
	 *
	 * @return void
	 */
	public function testNoEarlyRetirementLevyByDefault(): void {
		$levies = new CalculationLevies(
			wageTax: new WageTaxElection(taxTableColor: 'white', loonheffingskortingToegepast: true),
			insurance: new InsuranceTariffs(awfTariff: 'low', aofTariff: 'low', whkPercentage: 1.5),
		);

		$this->assertSame(expected: 0, actual: $levies->rvuThresholdCents);
		$this->assertSame(expected: 0.0, actual: $levies->rvuFinalLevyRate);
	}

	/**
	 * The election, the tariffs and the early-retirement figures are kept as given.
	 *
	 * @return void
	 */
	public function testKeepsWhatItIsGiven(): void {
		$election = new WageTaxElection(taxTableColor: 'green', loonheffingskortingToegepast: false, thirtyPercentRulingRate: 30.0);
		$tariffs  = new InsuranceTariffs(awfTariff: 'high', aofTariff: 'high', whkPercentage: 2.25, verzekeringsplichtig: false);

		$levies = new CalculationLevies(
			wageTax: $election,
			insurance: $tariffs,
			rvuThresholdCents: 250000,
			rvuFinalLevyRate: 52.0,
		);

		$this->assertSame(expected: $election, actual: $levies->wageTax);
		$this->assertSame(expected: $tariffs, actual: $levies->insurance);
		$this->assertSame(expected: 250000, actual: $levies->rvuThresholdCents);
		$this->assertSame(expected: 52.0, actual: $levies->rvuFinalLevyRate);
	}
}
