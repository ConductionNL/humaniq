<?php

/**
 * Unit tests for RosteredDays, which reads a shift assignment into a rostered day.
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

use OCA\Humaniq\Service\RosteredDays;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RosteredDays.
 */
class RosteredDaysTest extends TestCase {

	/**
	 * The employee, the date part of the date and the assignment id are read and trimmed.
	 *
	 * @return void
	 */
	public function testReadTrimsEmployeeDateAndAssignmentId(): void {
		$reader = new RosteredDays();
		$day = $reader->read(assignment: ['id' => ' sa-1 ', 'employeeId' => ' emp-1 ', 'date' => ' 2026-06-01T08:00:00Z']);

		self::assertNotNull($day);
		self::assertSame(['sa-1', 'emp-1', '2026-06-01'], [$day->assignmentId, $day->employeeId, $day->date]);
	}//end testReadTrimsEmployeeDateAndAssignmentId()

	/**
	 * The assignment id falls back to the object's @self id, then to empty.
	 *
	 * @return void
	 */
	public function testReadFallsBackToTheSelfId(): void {
		$reader = new RosteredDays();

		self::assertSame('sa-2', $reader->read(assignment: ['@self' => ['id' => 'sa-2'], 'employeeId' => 'emp-1', 'date' => '2026-06-02'])?->assignmentId);
		self::assertSame('', $reader->read(assignment: ['employeeId' => 'emp-1', 'date' => '2026-06-02'])?->assignmentId);
	}//end testReadFallsBackToTheSelfId()

	/**
	 * Without an employee or a date there is no rostered day.
	 *
	 * @return void
	 */
	public function testReadWithoutEmployeeOrDateIsNull(): void {
		$reader = new RosteredDays();

		self::assertNull($reader->read(assignment: ['employeeId' => ' ', 'date' => '2026-06-01']));
		self::assertNull($reader->read(assignment: ['employeeId' => 'emp-1', 'date' => '  ']));
		self::assertNull($reader->read(assignment: []));
	}//end testReadWithoutEmployeeOrDateIsNull()
}//end class
