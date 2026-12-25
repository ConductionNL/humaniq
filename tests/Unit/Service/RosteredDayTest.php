<?php

/**
 * Unit tests for RosteredDay, one employee's rostered day read from a shift assignment.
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
 * @spec openspec/specs/rostering/spec.md#REQ-ROST-C05
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RosteredDay;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RosteredDay.
 */
class RosteredDayTest extends TestCase {

	/**
	 * The employee, the date part of the date and the assignment id are read and trimmed.
	 *
	 * @return void
	 */
	public function testAnAssignmentBecomesARosteredDay(): void {
		$day = RosteredDay::fromAssignment(['id' => ' sa-1 ', 'employeeId' => ' emp-1 ', 'date' => ' 2026-06-01T08:00:00Z']);

		self::assertNotNull($day);
		self::assertSame(['sa-1', 'emp-1', '2026-06-01'], [$day->assignmentId, $day->employeeId, $day->date]);
		self::assertSame('sa-2', RosteredDay::fromAssignment(['@self' => ['id' => 'sa-2'], 'employeeId' => 'emp-1', 'date' => '2026-06-02'])->assignmentId);
		self::assertSame('', RosteredDay::fromAssignment(['employeeId' => 'emp-1', 'date' => '2026-06-02'])->assignmentId);
	}//end testAnAssignmentBecomesARosteredDay()

	/**
	 * Without an employee or a date there is no rostered day.
	 *
	 * @return void
	 */
	public function testAnAssignmentWithoutEmployeeOrDateIsSkipped(): void {
		self::assertNull(RosteredDay::fromAssignment(['employeeId' => ' ', 'date' => '2026-06-01']));
		self::assertNull(RosteredDay::fromAssignment(['employeeId' => 'emp-1', 'date' => '  ']));
		self::assertNull(RosteredDay::fromAssignment([]));
	}//end testAnAssignmentWithoutEmployeeOrDateIsSkipped()
}//end class
