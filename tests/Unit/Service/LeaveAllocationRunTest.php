<?php

/**
 * LeaveAllocationRun unit tests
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
 * @spec openspec/specs/leave-expiry-and-carry-over/spec.md#Requirement:-Leave-taken-SHALL-draw-from-the-hours-that-lapse-first-(REQ-LEX-001)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveAllocationRun;
use PHPUnit\Framework\TestCase;

/**
 * One allocation run starts empty, with no administered leave type, and keeps its own state.
 *
 * @covers \OCA\Humaniq\Service\LeaveAllocationRun
 */
class LeaveAllocationRunTest extends TestCase {

	/**
	 * A new run has no balances, no buckets, no result and the default leave type.
	 *
	 * @return void
	 */
	public function testANewRunStartsEmptyWithTheDefaultLeaveType(): void {
		$run = new LeaveAllocationRun();

		$this->assertSame([], $run->balances);
		$this->assertNull($run->leaveType);
		$this->assertSame([], $run->buckets);
		$this->assertSame([], $run->result);
	}//end testANewRunStartsEmptyWithTheDefaultLeaveType()

	/**
	 * Buckets are consumed in place and the result is keyed by balance id, without touching another run.
	 *
	 * @return void
	 */
	public function testBucketsAndResultChangeOnlyTheirOwnRun(): void {
		$run = new LeaveAllocationRun();
		$run->buckets = [['hours' => 8.0]];
		$run->buckets[0]['hours'] -= 3.0;
		$run->result['bal-1'] = ['used' => 3.0];
		$run->leaveType = ['name' => 'statutory'];

		$other = new LeaveAllocationRun();

		$this->assertSame(5.0, $run->buckets[0]['hours']);
		$this->assertSame(['bal-1' => ['used' => 3.0]], $run->result);
		$this->assertSame(['name' => 'statutory'], $run->leaveType);
		$this->assertSame([], $other->buckets);
		$this->assertSame([], $other->result);
		$this->assertNull($other->leaveType);
	}//end testBucketsAndResultChangeOnlyTheirOwnRun()
}//end class
