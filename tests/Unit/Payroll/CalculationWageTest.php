<?php

/**
 * Unit tests for CalculationWage: what one calculation takes as its wage.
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

use OCA\Humaniq\Payroll\CalculationWage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * CalculationWage keeps the wage figures it is given and defaults the jurisdiction to NL.
 *
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-001
 */
#[CoversClass(CalculationWage::class)]
final class CalculationWageTest extends TestCase {

	/**
	 * Without a jurisdiction the wage belongs to the Netherlands.
	 *
	 * @return void
	 */
	public function testJurisdictionDefaultsToTheNetherlands(): void {
		$wage = new CalculationWage(grossMonthlySalaryCents: 350000, dateOfBirth: '1990-04-12', period: '2026-12');

		$this->assertSame(expected: 'NL', actual: $wage->jurisdiction);
	}

	/**
	 * Every figure given is kept as given.
	 *
	 * @return void
	 */
	public function testKeepsEveryFigureGiven(): void {
		$wage = new CalculationWage(
			grossMonthlySalaryCents: 350000,
			dateOfBirth: '1990-04-12',
			period: '2026-12',
			jurisdiction: 'BE',
		);

		$this->assertSame(expected: 350000, actual: $wage->grossMonthlySalaryCents);
		$this->assertSame(expected: '1990-04-12', actual: $wage->dateOfBirth);
		$this->assertSame(expected: '2026-12', actual: $wage->period);
		$this->assertSame(expected: 'BE', actual: $wage->jurisdiction);
	}

	/**
	 * An unknown date of birth stays null instead of becoming an empty date.
	 *
	 * @return void
	 */
	public function testAnUnknownDateOfBirthStaysNull(): void {
		$wage = new CalculationWage(grossMonthlySalaryCents: 0, dateOfBirth: null, period: '2026-01');

		$this->assertNull($wage->dateOfBirth);
	}
}
