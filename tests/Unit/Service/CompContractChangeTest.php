<?php

/**
 * Unit tests for CompContractChange, the contract write of an effectuated adjustment.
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
 * @spec openspec/specs/comp-collective-raise-and-step-increase/spec.md#REQ-CRS-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CompContractChange;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CompContractChange.
 */
class CompContractChangeTest extends TestCase {

	/**
	 * A numeric hourly wage is rounded to cents and a numeric step is an int; anything else is no change.
	 *
	 * @return void
	 */
	public function testTheProposedValuesAreReadStrictly(): void {
		$change = new CompContractChange();

		self::assertSame(25.13, $change->hourlyWage(['proposedHourlyWage' => '25.125']));
		self::assertNull($change->hourlyWage(['proposedHourlyWage' => 'n/a']));
		self::assertSame(7, $change->toStep(['toStep' => '7']));
		self::assertNull($change->toStep([]));
		self::assertTrue($change->touchesContract(['toStep' => 0]));
		self::assertTrue($change->touchesContract(['proposedHourlyWage' => 0]));
		self::assertFalse($change->touchesContract(['proposedHourlyWage' => '', 'toStep' => null]));
	}//end testTheProposedValuesAreReadStrictly()

	/**
	 * A raise writes the hourly wage only and drops the object metadata.
	 *
	 * @return void
	 */
	public function testARaiseWritesTheHourlyWage(): void {
		$contract = (new CompContractChange())->apply(
			['proposedHourlyWage' => 30],
			['@self' => ['id' => 'c-1'], 'hourlyWage' => 28.0, 'salaryStep' => 4, 'stepDate' => '2026-01-01']
		);

		self::assertSame(['hourlyWage' => 30.0, 'salaryStep' => 4, 'stepDate' => '2026-01-01'], $contract);
	}//end testARaiseWritesTheHourlyWage()

	/**
	 * A step increase sets the step and moves the step date a year on.
	 *
	 * @return void
	 */
	public function testAStepIncreaseMovesTheStepDateAYearOn(): void {
		$change = new CompContractChange();

		self::assertSame(
			['salaryStep' => 5, 'stepDate' => '2027-01-01'],
			$change->apply(['toStep' => 5], ['salaryStep' => 4, 'stepDate' => ' 2026-01-01 '])
		);
		self::assertSame(['salaryStep' => 5, 'stepDate' => ''], $change->apply(['toStep' => 5], ['salaryStep' => 4, 'stepDate' => '']));
		self::assertSame(['salaryStep' => 5], $change->apply(['toStep' => 5], ['salaryStep' => 4]));
	}//end testAStepIncreaseMovesTheStepDateAYearOn()

	/**
	 * The outcome names the contract change, or stays as it was when nothing changed.
	 *
	 * @return void
	 */
	public function testTheOutcomeNamesTheChange(): void {
		$change = new CompContractChange();

		self::assertSame(['status' => 'effective'], $change->describe(['status' => 'effective'], null));
		self::assertSame(
			['status' => 'effective', 'contractId' => 'c-1', 'newHourlyWage' => 30.0, 'newSalaryStep' => 5],
			$change->describe(['status' => 'effective'], ['contractId' => 'c-1', 'hourlyWage' => 30.0, 'salaryStep' => 5])
		);
	}//end testTheOutcomeNamesTheChange()
}//end class
