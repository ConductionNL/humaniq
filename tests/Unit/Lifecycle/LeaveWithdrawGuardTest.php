<?php

/**
 * LeaveWithdrawGuard: who may withdraw a leave request, and until when.
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Lifecycle;

use DateTimeImmutable;
use OCA\Humaniq\Lifecycle\LeaveWithdrawGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Humaniq\Lifecycle\LeaveWithdrawGuard::class)]
#[UsesClass(\OCA\Humaniq\Service\DateValues::class)]
class LeaveWithdrawGuardTest extends TestCase {

	/**
	 * The guard, with today fixed at 10 January 2027.
	 *
	 * @return LeaveWithdrawGuard
	 */
	private function guard(): LeaveWithdrawGuard {
		return new LeaveWithdrawGuard(today: new DateTimeImmutable('2027-01-10 15:30'));
	}

	/**
	 * A stored leave request of the employee `anna`.
	 *
	 * @param string $status    The stored status.
	 * @param string $startDate The first day of the leave.
	 *
	 * @return array<string, mixed>
	 */
	private static function request(string $status, string $startDate = '2027-02-01'): array {
		return ['employeeId' => 'emp-1', 'userId' => 'anna', 'status' => $status, 'startDate' => $startDate];
	}

	/**
	 * A request nobody has approved yet is withdrawn by its owner, whatever its dates (scenario: withdraw before a decision).
	 *
	 * @return void
	 */
	public function testAnUndecidedRequestIsWithdrawnByItsOwner(): void {
		foreach (['draft', 'submitted'] as $status) {
			$this->assertTrue($this->guard()->check(self::request($status, '2027-01-01'), 'withdraw', 'anna')->isAllowed(), $status);
		}
	}

	/**
	 * Approved leave that starts after today is withdrawn (scenario: withdraw approved future leave).
	 *
	 * @return void
	 */
	public function testApprovedFutureLeaveIsWithdrawn(): void {
		foreach (['manager-approved', 'approved'] as $status) {
			$this->assertTrue($this->guard()->check(self::request($status, '2027-01-11'), 'withdraw', 'anna')->isAllowed(), $status);
		}
	}

	/**
	 * Approved leave whose first day is today or past is refused and points to HR (scenario: leave already taken).
	 *
	 * @return void
	 */
	public function testApprovedLeaveThatHasStartedIsRefused(): void {
		foreach (['2027-01-10', '2026-12-28'] as $start) {
			$refused = $this->guard()->check(self::request('approved', $start), 'withdraw', 'anna');
			$this->assertFalse($refused->isAllowed(), $start);
			$this->assertStringContainsString('HR', (string)$refused->getMessage());
		}
	}

	/**
	 * Approved leave with an unreadable start date is refused rather than guessed.
	 *
	 * @return void
	 */
	public function testAnUnreadableStartDateOfApprovedLeaveIsRefused(): void {
		$this->assertFalse($this->guard()->check(self::request('approved', 'soon'), 'withdraw', 'anna')->isAllowed());
		$this->assertFalse($this->guard()->check(self::request('approved', ''), 'withdraw', 'anna')->isAllowed());
	}

	/**
	 * Nobody but the employee withdraws, and an unknown owner or caller refuses.
	 *
	 * @return void
	 */
	public function testOnlyTheOwnerWithdraws(): void {
		$guard = $this->guard();
		$this->assertFalse($guard->check(self::request('submitted'), 'withdraw', 'manager1')->isAllowed());
		$this->assertFalse($guard->check(self::request('submitted'), 'withdraw', '')->isAllowed());
		$this->assertFalse($guard->check(['status' => 'submitted', 'startDate' => '2027-02-01'], 'withdraw', 'anna')->isAllowed());
	}
}
