<?php

/**
 * Unit tests for SickPayAmounts: the amounts of a sick-pay result.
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
 * @spec openspec/specs/sick-pay-calc/spec.md#REQ-SICK-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\SickPayAmounts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * SickPayAmounts keeps every figure it is given.
 *
 * @spec openspec/specs/sick-pay-calc/spec.md#REQ-SICK-001
 */
#[CoversClass(SickPayAmounts::class)]
final class SickPayAmountsTest extends TestCase {

	/**
	 * Every amount is kept as given.
	 *
	 * @return void
	 */
	public function testKeepsEveryAmountGiven(): void {
		$amounts = new SickPayAmounts(
			doorbetaaldLoonCents: 300000,
			wachtdagDeductionCents: 13000,
			payableGrossCents: 287000,
			minimumWageFloorCents: 218000,
		);

		$this->assertSame(expected: 300000, actual: $amounts->doorbetaaldLoonCents);
		$this->assertSame(expected: 13000, actual: $amounts->wachtdagDeductionCents);
		$this->assertSame(expected: 287000, actual: $amounts->payableGrossCents);
		$this->assertSame(expected: 218000, actual: $amounts->minimumWageFloorCents);
	}

	/**
	 * The payable gross is stored, not recomputed, so it can differ from the wage minus the deduction.
	 *
	 * @return void
	 */
	public function testPayableGrossIsStoredAsGiven(): void {
		$amounts = new SickPayAmounts(
			doorbetaaldLoonCents: 100,
			wachtdagDeductionCents: 0,
			payableGrossCents: 42,
			minimumWageFloorCents: 0,
		);

		$this->assertSame(expected: 42, actual: $amounts->payableGrossCents);
	}
}
