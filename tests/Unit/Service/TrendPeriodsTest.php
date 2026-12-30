<?php

/**
 * TrendPeriods unit tests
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
 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Humaniq\Service\AbsencePeriod;
use OCA\Humaniq\Service\AbsenceRateService;
use OCA\Humaniq\Service\DateValues;
use OCA\Humaniq\Service\TrendPeriods;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Trailing month windows, month bounds and date parsing.
 */
#[CoversClass(TrendPeriods::class)]
#[UsesClass(AbsencePeriod::class)]
#[UsesClass(AbsenceRateService::class)]
#[UsesClass(DateValues::class)]
class TrendPeriodsTest extends TestCase {

	/**
	 * Each period selector resolves to its number of month buckets, oldest first, ending this month.
	 *
	 * @return void
	 */
	public function testKeysCoverTheTrailingWindowEndingThisMonth(): void {
		$periods = new TrendPeriods();
		$thisMonth = (new DateTimeImmutable('first day of this month'))->format('Y-m');

		foreach (['quarter' => 3, 'half-year' => 6, 'year' => 12] as $period => $months) {
			$keys = $periods->keys($period);
			$this->assertCount($months, $keys);
			$this->assertSame($thisMonth, end($keys));
			$sorted = $keys;
			sort($sorted);
			$this->assertSame($sorted, $keys);
			$this->assertSame(array_unique($keys), $keys);
		}
	}//end testKeysCoverTheTrailingWindowEndingThisMonth()

	/**
	 * An unknown period selector is refused.
	 *
	 * @return void
	 */
	public function testKeysRefuseAnUnknownPeriod(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Invalid period');

		(new TrendPeriods())->keys('decade');
	}//end testKeysRefuseAnUnknownPeriod()

	/**
	 * A month's bounds are its first and last day, including in a leap year.
	 *
	 * @return void
	 */
	public function testBoundsAreFirstAndLastDayOfTheMonth(): void {
		$periods = new TrendPeriods();

		[$start, $end] = $periods->bounds('2026-12');
		$this->assertSame('2026-12-01', $start->format('Y-m-d'));
		$this->assertSame('2026-12-31', $end->format('Y-m-d'));

		[, $leapEnd] = $periods->bounds('2028-02');
		$this->assertSame('2028-02-29', $leapEnd->format('Y-m-d'));

		[, $shortEnd] = $periods->bounds('2027-02');
		$this->assertSame('2027-02-28', $shortEnd->format('Y-m-d'));
	}//end testBoundsAreFirstAndLastDayOfTheMonth()

	/**
	 * The absence period spans the month on the default full-time week.
	 *
	 * @return void
	 */
	public function testAbsencePeriodSpansTheMonth(): void {
		$absence = (new TrendPeriods())->absencePeriod('2026-04');

		$this->assertSame('2026-04-01', $absence->start->format('Y-m-d'));
		$this->assertSame('2026-04-30', $absence->end->format('Y-m-d'));
		$this->assertSame(AbsenceRateService::DEFAULT_FULL_TIME_HOURS_PER_WEEK, $absence->fullTimeHoursWeek);
	}//end testAbsencePeriodSpansTheMonth()

	/**
	 * A stored date parses; blank, non-string and garbage values give null.
	 *
	 * @return void
	 */
	public function testParseDateReadsValidAndRejectsInvalid(): void {
		$periods = new TrendPeriods();

		$this->assertSame('2026-05-17', $periods->parseDate('2026-05-17T10:00:00+00:00')?->format('Y-m-d'));
		$this->assertNull($periods->parseDate(''));
		$this->assertNull($periods->parseDate('   '));
		$this->assertNull($periods->parseDate(null));
		$this->assertNull($periods->parseDate(20260517));
		$this->assertNull($periods->parseDate('not a date'));
	}//end testParseDateReadsValidAndRejectsInvalid()
}//end class
