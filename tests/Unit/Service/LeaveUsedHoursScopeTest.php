<?php

/**
 * LeaveUsedHoursScope unit tests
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
 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveUsedHoursScope;
use PHPUnit\Framework\TestCase;

/**
 * A leave used-hours scope starts blank and each one keeps its own values.
 *
 * @covers \OCA\Humaniq\Service\LeaveUsedHoursScope
 */
class LeaveUsedHoursScopeTest extends TestCase {

	/**
	 * A new scope has no employee, year or leave type, and unknown contract hours.
	 *
	 * @return void
	 */
	public function testANewScopeIsBlank(): void {
		$scope = new LeaveUsedHoursScope();

		$this->assertSame('', $scope->employeeId);
		$this->assertSame(0, $scope->year);
		$this->assertSame('', $scope->leaveType);
		$this->assertNull($scope->contractHoursPerWeek);
	}//end testANewScopeIsBlank()

	/**
	 * What is set on a scope is read back, and two scopes do not share state.
	 *
	 * @return void
	 */
	public function testEachScopeKeepsItsOwnValues(): void {
		$scope = new LeaveUsedHoursScope();
		$scope->employeeId           = 'emp-1';
		$scope->year                 = 2026;
		$scope->leaveType            = 'statutory';
		$scope->contractHoursPerWeek = 32.0;

		$other = new LeaveUsedHoursScope();

		$this->assertSame('emp-1', $scope->employeeId);
		$this->assertSame(2026, $scope->year);
		$this->assertSame('statutory', $scope->leaveType);
		$this->assertSame(32.0, $scope->contractHoursPerWeek);
		$this->assertSame(0, $other->year);
		$this->assertNull($other->contractHoursPerWeek);
	}//end testEachScopeKeepsItsOwnValues()
}//end class
