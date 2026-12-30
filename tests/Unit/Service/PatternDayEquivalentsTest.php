<?php

/**
 * PatternDayEquivalents unit tests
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
 * @spec openspec/specs/working-hours-per-person/spec.md#REQ-WHP-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\AbsencePeriod;
use OCA\Humaniq\Service\EmployeeWorkingTime;
use OCA\Humaniq\Service\PatternDayEquivalents;
use OCA\Humaniq\Service\WorkingHoursService;
use OCA\Humaniq\Service\WorkingTimeSources;
use PHPUnit\Framework\TestCase;

/**
 * Scheduled hours become day equivalents over the period, per employee and per absence segment.
 */
class PatternDayEquivalentsTest extends TestCase {

	/**
	 * The ranges and employees the working-hours service was asked for, in order.
	 *
	 * @var list<array{employeeId: string, from: string, to: string}>
	 */
	private array $asked = [];

	/**
	 * Build the subject over a working-hours stub: 8 hours a day, emp-2 works half.
	 *
	 * @param float $fullTime The full-time hours per week of the period.
	 *
	 * @return PatternDayEquivalents
	 */
	private function equivalents(float $fullTime = 40.0): PatternDayEquivalents {
		$sources = new WorkingTimeSources();
		$hours   = $this->createMock(WorkingHoursService::class);
		$hours->method('hoursOver')->willReturnCallback(
			function (EmployeeWorkingTime $time, array $range) use ($sources): array {
				self::assertSame($sources, $time->sources);
				$this->asked[] = ['employeeId' => $time->employeeId, 'from' => $range[0]->format('Y-m-d'), 'to' => $range[1]->format('Y-m-d')];
				$days = ((int)$range[0]->diff($range[1])->format('%a') + 1);
				$rate = 8.0;
				if ($time->employeeId === 'emp-2') {
					$rate = 4.0;
				}

				return ['hours' => ($days * $rate)];
			}
		);
		$hours->method('dayEquivalents')->willReturnCallback(
			static fn (float $hours, float $fullTimeHoursWeek): float => ($hours / ($fullTimeHoursWeek / 5.0))
		);

		return new PatternDayEquivalents(
			workingHours: $hours,
			sources: $sources,
			period: new AbsencePeriod(new DateTimeImmutable('2026-03-02'), new DateTimeImmutable('2026-03-06'), $fullTime)
		);

	}//end equivalents()

	/**
	 * Without a range the whole period is measured, against the period's full-time week.
	 *
	 * @return void
	 */
	public function testOverDefaultsToThePeriod(): void {
		self::assertSame(5.0, $this->equivalents()->over('emp-1'));
		self::assertSame([['employeeId' => 'emp-1', 'from' => '2026-03-02', 'to' => '2026-03-06']], $this->asked);

		self::assertSame(10.0, $this->equivalents(fullTime: 20.0)->over('emp-1'));

	}//end testOverDefaultsToThePeriod()

	/**
	 * A given range is measured instead of the period.
	 *
	 * @return void
	 */
	public function testOverAGivenRange(): void {
		$range = [new DateTimeImmutable('2026-03-03'), new DateTimeImmutable('2026-03-04')];

		self::assertSame(2.0, $this->equivalents()->over('emp-1', $range));
		self::assertSame([['employeeId' => 'emp-1', 'from' => '2026-03-03', 'to' => '2026-03-04']], $this->asked);

	}//end testOverAGivenRange()

	/**
	 * The total adds every employee's day equivalents over the period.
	 *
	 * @return void
	 */
	public function testTotalAddsEveryEmployee(): void {
		self::assertSame(7.5, $this->equivalents()->total(['emp-1', 'emp-2']));
		self::assertSame(['emp-1', 'emp-2'], array_column($this->asked, 'employeeId'));
		self::assertSame(0.0, $this->equivalents()->total([]));

	}//end testTotalAddsEveryEmployee()

	/**
	 * Absence weighs each segment's day equivalents by its percentage.
	 *
	 * @return void
	 */
	public function testAbsentWeighsSegmentsByPercentage(): void {
		$segments = [
			['from' => new DateTimeImmutable('2026-03-02'), 'to' => new DateTimeImmutable('2026-03-03'), 'percentage' => 100],
			['from' => new DateTimeImmutable('2026-03-05'), 'to' => new DateTimeImmutable('2026-03-06'), 'percentage' => 50],
		];

		self::assertSame(3.0, $this->equivalents()->absent('emp-1', $segments));
		self::assertSame(['2026-03-02', '2026-03-05'], array_column($this->asked, 'from'));
		self::assertSame(0.0, $this->equivalents()->absent('emp-1', []));

	}//end testAbsentWeighsSegmentsByPercentage()
}//end class
