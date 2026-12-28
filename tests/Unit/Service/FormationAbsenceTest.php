<?php

/**
 * Formation absence test
 *
 * Which absences count against an occupied formation place: approved net
 * leave of a known employee with a start date, and long-term sickness of a
 * known employee with a first sick day; anything incomplete is ignored.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\AbsenceProgression;
use OCA\Humaniq\Service\FormationAbsence;
use OCA\Humaniq\Service\FormationAbsenceSources;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Incomplete leave and sickness records never count as absence.
 */
#[CoversClass(\OCA\Humaniq\Service\FormationAbsence::class)]
#[UsesClass(\OCA\Humaniq\Service\AbsenceProgression::class)]
#[UsesClass(\OCA\Humaniq\Service\FormationAbsenceSources::class)]
class FormationAbsenceTest extends TestCase {

	/**
	 * Absence over the given leave and sick records.
	 *
	 * @param list<array<string, mixed>> $leave The leave requests.
	 * @param list<array<string, mixed>> $sick  The sick cases.
	 *
	 * @return FormationAbsence
	 */
	private static function absence(array $leave, array $sick): FormationAbsence {
		return new FormationAbsence(new AbsenceProgression(), new FormationAbsenceSources($leave, $sick, ['parental'], 6));
	}//end absence()

	/**
	 * Leave without a start or an employee is ignored; a one-day leave without an end counts on its start.
	 *
	 * @return void
	 */
	public function testIncompleteLeaveIsIgnored(): void {
		$absence = self::absence(
			[
				['status' => 'approved', 'leaveType' => 'parental', 'employeeId' => 'emp-1', 'endDate' => '2026-03-31'],
				['status' => 'approved', 'leaveType' => 'parental', 'employeeId' => '', 'startDate' => '2026-03-01', 'endDate' => '2026-03-31'],
				['status' => 'approved', 'leaveType' => 'parental', 'employeeId' => 'emp-2', 'startDate' => '2026-03-10'],
			],
			[]
		);

		self::assertSame(0.0, $absence->fraction('emp-1', new DateTimeImmutable('2026-03-15')));
		self::assertSame(0.0, $absence->fraction('', new DateTimeImmutable('2026-03-15')));
		self::assertSame(1.0, $absence->fraction('emp-2', new DateTimeImmutable('2026-03-10')));
		self::assertSame(0.0, $absence->fraction('emp-2', new DateTimeImmutable('2026-03-11')));
	}//end testIncompleteLeaveIsIgnored()

	/**
	 * Sickness without a first sick day or an employee is ignored; a complete case counts after six weeks.
	 *
	 * @return void
	 */
	public function testIncompleteSicknessIsIgnored(): void {
		$absence = self::absence(
			[],
			[
				['employeeId' => 'emp-1', 'firstSickDay' => ''],
				['employeeId' => '', 'firstSickDay' => '2026-01-05'],
				['employeeId' => 'emp-3', 'firstSickDay' => '2026-01-05'],
			]
		);

		self::assertSame(0.0, $absence->fraction('emp-1', new DateTimeImmutable('2026-03-15')));
		self::assertSame(0.0, $absence->fraction('', new DateTimeImmutable('2026-03-15')));
		self::assertSame(1.0, $absence->fraction('emp-3', new DateTimeImmutable('2026-03-15')));
	}//end testIncompleteSicknessIsIgnored()
}//end class
