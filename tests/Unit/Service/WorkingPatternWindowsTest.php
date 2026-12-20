<?php

/**
 * Unit tests for WorkingPatternWindows, the overlap guard on an employee's working patterns.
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
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\OverlappingWorkingPatternException;
use OCA\Humaniq\Service\WorkingPatternWindows;
use PHPUnit\Framework\TestCase;

/**
 * Tests for WorkingPatternWindows.
 */
class WorkingPatternWindowsTest extends TestCase {

	/**
	 * Back-to-back windows and a single window pass.
	 *
	 * @return void
	 */
	public function testAdjacentWindowsDoNotOverlap(): void {
		$guard = new WorkingPatternWindows();
		$guard->assertNoOverlap('emp-1', []);
		$guard->assertNoOverlap('emp-1', [['from' => '2026-01-01', 'until' => '9999-12-31']]);
		$guard->assertNoOverlap(
			'emp-1',
			[
				['from' => '2026-01-01', 'until' => '2026-03-31T23:59:59Z'],
				['from' => '2026-04-01', 'until' => '2026-06-30'],
				['from' => '2026-07-01', 'until' => '9999-12-31'],
			]
		);
		$this->addToAssertionCount(1);
	}//end testAdjacentWindowsDoNotOverlap()

	/**
	 * Sharing a single day is an overlap; the message names the employee and both start dates.
	 *
	 * @return void
	 */
	public function testSharingOneDayIsRefused(): void {
		$this->expectException(OverlappingWorkingPatternException::class);
		$this->expectExceptionMessage('Two working patterns for employee 42 cover the same days (2026-01-01 and 2026-03-31). End the running pattern before writing a new one.');

		(new WorkingPatternWindows())->assertNoOverlap(
			42,
			[
				['from' => '2026-01-01', 'until' => '2026-03-31T00:00:00Z'],
				['from' => '2026-03-31', 'until' => '9999-12-31'],
			]
		);
	}//end testSharingOneDayIsRefused()

	/**
	 * An earlier pattern listed second that ends on the day the first one starts also overlaps.
	 *
	 * @return void
	 */
	public function testAnEarlierPatternEndingOnTheStartDayIsRefused(): void {
		$this->expectException(OverlappingWorkingPatternException::class);
		$this->expectExceptionMessage('(2026-04-01 and 2026-01-01)');

		(new WorkingPatternWindows())->assertNoOverlap(
			'emp-1',
			[
				['from' => '2026-04-01', 'until' => '9999-12-31'],
				['from' => '2026-01-01', 'until' => '2026-04-01T12:00:00Z'],
			]
		);
	}//end testAnEarlierPatternEndingOnTheStartDayIsRefused()

	/**
	 * A window nested inside a later-listed one is found whatever the order.
	 *
	 * @return void
	 */
	public function testANestedWindowIsFoundInAnyOrder(): void {
		$this->expectException(OverlappingWorkingPatternException::class);
		$this->expectExceptionMessage('(2026-05-01 and 2026-01-01)');

		(new WorkingPatternWindows())->assertNoOverlap(
			'emp-1',
			[
				['from' => '2025-01-01', 'until' => '2025-12-31'],
				['from' => '2026-05-01', 'until' => '2026-05-31'],
				['from' => '2026-01-01', 'until' => '9999-12-31'],
			]
		);
	}//end testANestedWindowIsFoundInAnyOrder()
}//end class
