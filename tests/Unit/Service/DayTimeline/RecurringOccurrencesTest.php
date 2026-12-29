<?php

/**
 * RecurringOccurrences unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service\DayTimeline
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Humaniq\Service\DayTimeline\AppointmentEvent;
use OCA\Humaniq\Service\DayTimeline\RecurringOccurrences;
use OCA\Humaniq\Service\DayTimeline\TimelineDay;
use PHPUnit\Framework\TestCase;

/**
 * A recurring appointment's occurrences on one day.
 */
class RecurringOccurrencesTest extends TestCase {

	/**
	 * A moment on 29 December 2026, UTC.
	 *
	 * @param string $time The time of day.
	 *
	 * @return DateTimeImmutable
	 */
	private static function on(string $time): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-29 '.$time, new DateTimeZone('UTC'));
	}//end on()

	/**
	 * The spans of a rule that started a week before the day.
	 *
	 * @param array<string, mixed> $event      The event's other properties.
	 * @param string               $start      Start time on the first day.
	 * @param string               $end        End time on the first day.
	 * @param list<int>            $overridden Starts stored as their own event.
	 *
	 * @return list<array{0: int, 1: int}>
	 */
	private static function spans(array $event, string $start, string $end, array $overridden=[]): array {
		return self::expand(event: $event, start: self::on(time: $start)->modify('-7 days'), end: self::on(time: $end)->modify('-7 days'), overridden: $overridden);
	}//end spans()

	/**
	 * The spans an event with the given start and end has on the day.
	 *
	 * @param array<string, mixed> $event      The event's other properties.
	 * @param DateTimeImmutable    $start      The first occurrence's start.
	 * @param DateTimeImmutable    $end        The first occurrence's end.
	 * @param list<int>            $overridden Starts stored as their own event.
	 *
	 * @return list<array{0: int, 1: int}>
	 */
	private static function expand(array $event, DateTimeImmutable $start, DateTimeImmutable $end, array $overridden=[]): array {
		return (new RecurringOccurrences())->spans(
			appointment: new AppointmentEvent(event: ($event + ['DTSTART' => [$start, []], 'DTEND' => [$end, []]]), overridden: $overridden),
			day: new TimelineDay(userId: 'alice', from: self::on(time: '00:00')->setTime(0, 0), until: self::on(time: '00:00')->setTime(0, 0)->modify('+1 day'))
		);
	}//end expand()

	/**
	 * An event without a rule is its own single span, wherever it lies.
	 *
	 * @return void
	 */
	public function testAnEventWithoutARuleIsOneSpan(): void {
		self::assertSame(
			expected: [[self::on(time: '09:00')->modify('-7 days')->getTimestamp(), self::on(time: '10:00')->modify('-7 days')->getTimestamp()]],
			actual: self::spans(event: [], start: '09:00', end: '10:00')
		);
		self::assertCount(expectedCount: 1, haystack: self::spans(event: ['RRULE' => ['NOT A RULE', []]], start: '09:00', end: '10:00'));
	}//end testAnEventWithoutARuleIsOneSpan()

	/**
	 * A daily rule gives today's occurrence; an hourly one gives every hour of the day.
	 *
	 * @return void
	 */
	public function testARuleGivesTheOccurrencesOfTheDay(): void {
		self::assertSame(
			expected: [[self::on(time: '09:00')->getTimestamp(), self::on(time: '09:30')->getTimestamp()]],
			actual: self::spans(event: ['RRULE' => ['FREQ=DAILY', []]], start: '09:00', end: '09:30')
		);
		self::assertSame(expected: [], actual: self::spans(event: ['RRULE' => ['FREQ=DAILY;COUNT=3', []]], start: '09:00', end: '09:30'));
		self::assertCount(expectedCount: 24, haystack: self::spans(event: ['RRULE' => ['FREQ=HOURLY', []]], start: '00:00', end: '00:10'));
	}//end testARuleGivesTheOccurrencesOfTheDay()

	/**
	 * An occurrence that started yesterday and runs into the day counts; one that ends at midnight does not.
	 *
	 * @return void
	 */
	public function testAnOccurrenceFromTheDayBeforeCountsOnlyWhenItRunsIntoTheDay(): void {
		self::assertSame(
			expected: [[self::on(time: '23:00')->modify('-1 day')->getTimestamp(), self::on(time: '01:00')->getTimestamp()], [self::on(time: '23:00')->getTimestamp(), self::on(time: '01:00')->modify('+1 day')->getTimestamp()]],
			actual: self::expand(
				event: ['RRULE' => ['FREQ=DAILY', []]],
				start: self::on(time: '23:00')->modify('-7 days'),
				end: self::on(time: '01:00')->modify('-6 days')
			)
		);
		self::assertSame(
			expected: [[self::on(time: '23:00')->getTimestamp(), self::on(time: '00:00')->modify('+1 day')->getTimestamp()]],
			actual: self::expand(
				event: ['RRULE' => ['FREQ=DAILY', []]],
				start: self::on(time: '23:00')->modify('-7 days'),
				end: self::on(time: '00:00')->modify('-6 days')
			),
			message: 'yesterday\'s occurrence ends at midnight and is not part of the day'
		);
	}//end testAnOccurrenceFromTheDayBeforeCountsOnlyWhenItRunsIntoTheDay()

	/**
	 * An EXDATE line or an occurrence stored as its own event removes that occurrence; an override itself is never expanded.
	 *
	 * @return void
	 */
	public function testExcludedAndOverriddenOccurrencesAreSkipped(): void {
		$rule = ['RRULE' => ['FREQ=DAILY', []]];
		self::assertSame(expected: [], actual: self::spans(event: $rule + ['EXDATE' => [[self::on(time: '09:00'), []]]], start: '09:00', end: '09:30'));
		self::assertSame(expected: [], actual: self::spans(event: $rule, start: '09:00', end: '09:30', overridden: [self::on(time: '09:00')->getTimestamp()]));
		self::assertCount(expectedCount: 1, haystack: self::spans(event: $rule + ['RECURRENCE-ID' => [self::on(time: '09:00'), []]], start: '09:00', end: '09:30'));
	}//end testExcludedAndOverriddenOccurrencesAreSkipped()
}//end class
