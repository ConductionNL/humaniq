<?php

/**
 * AbsencePeriod unit tests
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
 * @spec openspec/specs/absence-rate/spec.md#REQ-ABSRATE-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\AbsencePeriod;
use OCA\Humaniq\Service\AbsenceRateService;
use PHPUnit\Framework\TestCase;

/**
 * An absence period keeps its start and end, and a full-time week of 40 hours unless told otherwise.
 *
 * @covers \OCA\Humaniq\Service\AbsencePeriod
 */
class AbsencePeriodTest extends TestCase {

	/**
	 * Without a week length the period uses the full-time default of 40 hours.
	 *
	 * @return void
	 */
	public function testAPeriodWithoutAWeekLengthUsesTheFullTimeDefault(): void {
		$start  = new DateTimeImmutable('2026-01-01');
		$end    = new DateTimeImmutable('2026-03-31');
		$period = new AbsencePeriod(start: $start, end: $end);

		$this->assertSame($start, $period->start);
		$this->assertSame($end, $period->end);
		$this->assertSame(40.0, $period->fullTimeHoursWeek);
		$this->assertSame(AbsenceRateService::DEFAULT_FULL_TIME_HOURS_PER_WEEK, $period->fullTimeHoursWeek);
	}//end testAPeriodWithoutAWeekLengthUsesTheFullTimeDefault()

	/**
	 * A given week length is kept, and two periods do not share their values.
	 *
	 * @return void
	 */
	public function testAGivenWeekLengthIsKept(): void {
		$short = new AbsencePeriod(
			start: new DateTimeImmutable('2026-04-01'),
			end: new DateTimeImmutable('2026-06-30'),
			fullTimeHoursWeek: 36.0
		);
		$other = new AbsencePeriod(start: new DateTimeImmutable('2026-07-01'), end: new DateTimeImmutable('2026-09-30'));

		$this->assertSame(36.0, $short->fullTimeHoursWeek);
		$this->assertSame('2026-04-01', $short->start->format('Y-m-d'));
		$this->assertSame('2026-06-30', $short->end->format('Y-m-d'));
		$this->assertSame(40.0, $other->fullTimeHoursWeek);
		$this->assertSame('2026-07-01', $other->start->format('Y-m-d'));
	}//end testAGivenWeekLengthIsKept()
}//end class
