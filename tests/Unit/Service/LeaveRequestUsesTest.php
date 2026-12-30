<?php

/**
 * LeaveRequestUses Unit Tests
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://humaniq.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveBalanceScope;
use OCA\Humaniq\Service\LeaveHoursCalculator;
use OCA\Humaniq\Service\LeaveRequestUses;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Approved leave requests become dated hours per calendar year they touch.
 */
#[CoversClass(LeaveRequestUses::class)]
#[UsesClass(LeaveBalanceScope::class)]
#[UsesClass(LeaveHoursCalculator::class)]
class LeaveRequestUsesTest extends TestCase {

	/**
	 * An approved request of the employee and leave type, as the tests vary it.
	 *
	 * @var array<string, mixed>
	 */
	private const REQUEST = [
		'id' => 'lr-1',
		'status' => 'approved',
		'employeeId' => 'emp-1',
		'leaveType' => 'vakantie',
		'startDate' => '2026-12-30',
		'endDate' => '2026-12-30',
		'hours' => 8.0,
	];

	/**
	 * The scope every test reads: employee emp-1, leave type vakantie.
	 *
	 * @return LeaveBalanceScope
	 */
	private function scope(): LeaveBalanceScope {
		return new LeaveBalanceScope(employeeId: 'emp-1', leaveType: 'vakantie');
	}//end scope()

	/**
	 * Only approved requests of the scope's employee and leave type count.
	 *
	 * @return void
	 */
	public function testOnlyApprovedRequestsOfTheEmployeeAndTypeAreUsed(): void {
		$requests = [
			self::REQUEST,
			['id' => 'lr-2', 'status' => 'pending'] + self::REQUEST,
			['id' => 'lr-3', 'employeeId' => 'emp-2'] + self::REQUEST,
			['id' => 'lr-4', 'leaveType' => 'bijzonder'] + self::REQUEST,
		];

		$result = (new LeaveRequestUses())->usesFrom($requests, $this->scope());

		$this->assertSame(['uses' => [['date' => '2026-12-30', 'year' => 2026, 'hours' => 8.0]], 'underivable' => []], $result);
	}//end testOnlyApprovedRequestsOfTheEmployeeAndTypeAreUsed()

	/**
	 * A request across New Year is split per year, each part dated on its first
	 * day in that year and counted at that year's contract hours.
	 *
	 * @return void
	 */
	public function testARequestAcrossNewYearIsSplitAtEachYearsContractHours(): void {
		$request  = ['endDate' => '2027-01-02'] + self::REQUEST;
		unset($request['hours']);
		$balances = [
			['year' => 2026, 'contractHoursPerWeek' => 40],
			['year' => 2027, 'contractHoursPerWeek' => 20],
		];

		$result = (new LeaveRequestUses(balances: $balances))->usesFrom([$request], $this->scope());

		// 30 and 31 December at 8 hours a day; 1 January at 4 (2 January is a Saturday).
		$this->assertSame(
			[
				['date' => '2026-12-30', 'year' => 2026, 'hours' => 16.0],
				['date' => '2027-01-01', 'year' => 2027, 'hours' => 4.0],
			],
			$result['uses']
		);
	}//end testARequestAcrossNewYearIsSplitAtEachYearsContractHours()

	/**
	 * A request whose hours cannot be derived is reported once by id, never booked.
	 *
	 * @return void
	 */
	public function testAnUnderivableRequestIsReportedOnceById(): void {
		$request = ['endDate' => '2027-01-05'] + self::REQUEST;
		unset($request['hours']);

		$result = (new LeaveRequestUses())->usesFrom([$request], $this->scope());

		$this->assertSame(['uses' => [], 'underivable' => ['lr-1']], $result);
	}//end testAnUnderivableRequestIsReportedOnceById()
}//end class
