<?php

/**
 * ContractCosting: what one employer cost-rate resolution prices.
 *
 * @category Tests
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ContractCosting;
use PHPUnit\Framework\TestCase;

/**
 * A costing starts with no employee, no contract and no period, and keeps
 * what the cost-rate service sets on it.
 *
 * @spec openspec/specs/employer-hourly-cost-rate/spec.md
 */
class ContractCostingTest extends TestCase {

	/**
	 * A new costing has an empty employee, no active contract and no period.
	 *
	 * @return void
	 */
	public function testANewCostingStartsEmpty(): void {
		$costing = new ContractCosting();

		$this->assertSame(expected: [], actual: $costing->employee);
		$this->assertNull(actual: $costing->contract);
		$this->assertSame(expected: '', actual: $costing->period);
	}//end testANewCostingStartsEmpty()

	/**
	 * The employee, contract and period come back as they were set.
	 *
	 * @return void
	 */
	public function testKeepsTheEmployeeTheContractAndThePeriod(): void {
		$costing           = new ContractCosting();
		$costing->employee = ['id' => 'e-1', 'name' => 'Sanne'];
		$costing->contract = ['id' => 'c-1', 'hoursPerWeek' => 36];
		$costing->period   = '2026-03';

		$this->assertSame(expected: 'e-1', actual: $costing->employee['id']);
		$this->assertSame(expected: 36, actual: $costing->contract['hoursPerWeek']);
		$this->assertSame(expected: '2026-03', actual: $costing->period);
	}//end testKeepsTheEmployeeTheContractAndThePeriod()

	/**
	 * A contract that is set can be cleared back to null (no active contract).
	 *
	 * @return void
	 */
	public function testTheContractCanBeCleared(): void {
		$costing           = new ContractCosting();
		$costing->contract = ['id' => 'c-1'];
		$costing->contract = null;

		$this->assertNull(actual: $costing->contract);
	}//end testTheContractCanBeCleared()

	/**
	 * Two costings do not share their employee data.
	 *
	 * @return void
	 */
	public function testEachCostingKeepsItsOwnEmployee(): void {
		$first  = new ContractCosting();
		$second = new ContractCosting();

		$first->employee['id'] = 'e-1';

		$this->assertSame(expected: [], actual: $second->employee);
	}//end testEachCostingKeepsItsOwnEmployee()
}//end class
