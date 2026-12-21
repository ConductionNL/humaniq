<?php

/**
 * Unit tests for CapacityTally, the planned-versus-contracted hours tally of the capacity view.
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
 * @spec openspec/specs/rostering/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CapacityTally;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CapacityTally.
 */
class CapacityTallyTest extends TestCase {

	/**
	 * An employee with contracted hours gets a rounded row with a utilisation percentage.
	 *
	 * @return void
	 */
	public function testARowWithContractedHours(): void {
		$row = (new CapacityTally())->withContract('emp-1', ['contractedHours' => 36, 'committedHours' => 27.004]);

		self::assertSame(
			['employeeId' => 'emp-1', 'plannedHours' => 27.0, 'contractedHours' => 36.0, 'utilisationPercentage' => 75.0, 'hasContractedHours' => true],
			$row
		);
	}//end testARowWithContractedHours()

	/**
	 * Zero contracted hours or no free-busy answer gives no percentage instead of a division by zero.
	 *
	 * @return void
	 */
	public function testZeroContractedHoursGivesNoPercentage(): void {
		$tally = new CapacityTally();

		self::assertNull($tally->withContract('emp-1', ['contractedHours' => 0, 'committedHours' => 4])['utilisationPercentage']);
		self::assertSame(0.0, $tally->withContract('emp-2', null)['plannedHours']);
		self::assertNull($tally->totals()['utilisationPercentage']);
	}//end testZeroContractedHoursGivesNoPercentage()

	/**
	 * An employee without contracted hours shows planned hours only and is counted apart.
	 *
	 * @return void
	 */
	public function testARowWithoutContractedHours(): void {
		$tally = new CapacityTally();
		$row   = $tally->withoutContract('emp-3', ['committedHours' => 8.456]);

		self::assertSame(
			['employeeId' => 'emp-3', 'plannedHours' => 8.46, 'contractedHours' => null, 'utilisationPercentage' => null, 'hasContractedHours' => false],
			$row
		);
		self::assertSame(1, $tally->totals()['employeesWithoutContractedHours']);
		self::assertSame(0.0, $tally->totals()['plannedHours']);
	}//end testARowWithoutContractedHours()

	/**
	 * The totals add the contracted rows only and round the overall percentage to one decimal.
	 *
	 * @return void
	 */
	public function testTotalsAddTheContractedRows(): void {
		$tally = new CapacityTally();
		$tally->withContract('emp-1', ['contractedHours' => 36, 'committedHours' => 30]);
		$tally->withContract('emp-2', ['contractedHours' => 24, 'committedHours' => 10]);
		$tally->withoutContract('emp-3', ['committedHours' => 8]);
		$tally->withoutContract('emp-4', null);

		self::assertSame(
			['plannedHours' => 40.0, 'contractedHours' => 60.0, 'utilisationPercentage' => 66.7, 'employeesWithoutContractedHours' => 2],
			$tally->totals()
		);
	}//end testTotalsAddTheContractedRows()
}//end class
