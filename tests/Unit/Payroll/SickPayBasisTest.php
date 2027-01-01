<?php

/**
 * Unit tests for SickPayBasis: the basis flags and wage of a sick-pay result.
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

use OCA\Humaniq\Payroll\SickPayBasis;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * SickPayBasis keeps every figure it is given.
 *
 * @spec openspec/specs/sick-pay-calc/spec.md#REQ-SICK-001
 */
#[CoversClass(SickPayBasis::class)]
final class SickPayBasisTest extends TestCase {

	/**
	 * Every figure is kept as given.
	 *
	 * @return void
	 */
	public function testKeepsEveryFigureGiven(): void {
		$basis = new SickPayBasis(floorApplied: true, appliedPercentage: 70.0, yearOne: false, referenceWageCents: 320000);

		$this->assertTrue($basis->floorApplied);
		$this->assertSame(expected: 70.0, actual: $basis->appliedPercentage);
		$this->assertFalse($basis->yearOne);
		$this->assertSame(expected: 320000, actual: $basis->referenceWageCents);
	}

	/**
	 * The two flags are independent of each other.
	 *
	 * @return void
	 */
	public function testTheFlagsAreIndependent(): void {
		$basis = new SickPayBasis(floorApplied: false, appliedPercentage: 100.0, yearOne: true, referenceWageCents: 0);

		$this->assertFalse($basis->floorApplied);
		$this->assertTrue($basis->yearOne);
	}
}
