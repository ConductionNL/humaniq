<?php

/**
 * Timesheet Period Hours Test
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Event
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

namespace OCA\Humaniq\Tests\Unit\Event;

use OCA\Humaniq\Event\TimesheetApprovedEvent;
use OCA\Humaniq\Event\TimesheetPeriodHours;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The grain of a period is classified from the raw period, never passed in.
 *
 * @spec openspec/specs/humaniq-timesheet-approved-typed-event/spec.md#Requirement:-The-typed-event-SHALL-carry-the-raw-period-plus-an-explicit-grain-marker
 */
class TimesheetPeriodHoursTest extends TestCase {

	/**
	 * Raw periods with the grain each one is classified as.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function periodGrains(): array {
		return [
			'a month' => ['2026-03', TimesheetApprovedEvent::GRAIN_MONTH],
			'december' => ['2026-12', TimesheetApprovedEvent::GRAIN_MONTH],
			'an ISO week' => ['2026-W09', TimesheetApprovedEvent::GRAIN_WEEK],
			'week 53' => ['2026-W53', TimesheetApprovedEvent::GRAIN_WEEK],
			'a week-day' => ['2026-W09-3', TimesheetApprovedEvent::GRAIN_DAY],
			'month 13' => ['2026-13', TimesheetApprovedEvent::GRAIN_UNKNOWN],
			'month 00' => ['2026-00', TimesheetApprovedEvent::GRAIN_UNKNOWN],
			'week 54' => ['2026-W54', TimesheetApprovedEvent::GRAIN_UNKNOWN],
			'week-day 8' => ['2026-W09-8', TimesheetApprovedEvent::GRAIN_UNKNOWN],
			'a full date' => ['2026-03-14', TimesheetApprovedEvent::GRAIN_UNKNOWN],
			'empty' => ['', TimesheetApprovedEvent::GRAIN_UNKNOWN],
		];
	}//end periodGrains()

	/**
	 * The grain follows from the period string alone.
	 *
	 * @param string $period The raw period.
	 * @param string $grain  The expected grain.
	 *
	 * @return void
	 */
	#[DataProvider('periodGrains')]
	public function testTheGrainIsClassifiedFromThePeriod(string $period, string $grain): void {
		$this->assertSame($grain, (new TimesheetPeriodHours($period, 8.0))->periodGrain);
	}//end testTheGrainIsClassifiedFromThePeriod()

	/**
	 * The raw period and the hours are carried unmodified.
	 *
	 * @return void
	 */
	public function testThePeriodAndHoursAreCarriedUnmodified(): void {
		$part = new TimesheetPeriodHours('2026-W09-3', 7.5);

		$this->assertSame('2026-W09-3', $part->period);
		$this->assertSame(7.5, $part->hours);
	}//end testThePeriodAndHoursAreCarriedUnmodified()

	/**
	 * The part agrees with the event's own classifier that consumers reuse.
	 *
	 * @return void
	 */
	public function testThePartAgreesWithTheEventClassifier(): void {
		foreach (array_keys(self::periodGrains()) as $name) {
			[$period] = self::periodGrains()[$name];
			$this->assertSame(
				TimesheetApprovedEvent::classifyPeriodGrain($period),
				(new TimesheetPeriodHours($period, 1.0))->periodGrain,
				$name
			);
		}
	}//end testThePartAgreesWithTheEventClassifier()
}//end class
