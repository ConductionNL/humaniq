<?php

/**
 * AppointmentEvent and TimelineDay unit tests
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
use OCA\Humaniq\Service\DayTimeline\TimelineDay;
use PHPUnit\Framework\TestCase;

/**
 * What the day timeline reads from one calendar event, and the day it reads it for.
 */
class AppointmentEventTest extends TestCase {

	/**
	 * A moment on 29 December 2026 in Amsterdam.
	 *
	 * @param string $time The time of day.
	 *
	 * @return DateTimeImmutable
	 */
	private static function on(string $time): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-29 '.$time, new DateTimeZone('Europe/Amsterdam'));
	}//end on()

	/**
	 * A timed event from 09:00 to 10:30 with extra properties.
	 *
	 * @param array<string, mixed> $extra The other properties.
	 *
	 * @return AppointmentEvent
	 */
	private static function event(array $extra=[]): AppointmentEvent {
		return new AppointmentEvent(
			event: ($extra + ['DTSTART' => [self::on(time: '09:00'), []], 'DTEND' => [self::on(time: '10:30'), []], 'SUMMARY' => ['Stand-up', []]]),
			uid: 'standup',
			overridden: [11],
		);
	}//end event()

	/**
	 * A timeline day carries the caller and the stretch of the day it was made with.
	 *
	 * @return void
	 */
	public function testATimelineDayCarriesTheCallerAndTheDay(): void {
		$day = new TimelineDay(userId: 'alice', from: self::on(time: '00:00'), until: self::on(time: '00:00')->modify('+1 day'));

		self::assertSame(expected: 'alice', actual: $day->userId);
		self::assertSame(expected: '2026-12-29 00:00:00 Europe/Amsterdam', actual: $day->from->format('Y-m-d H:i:s e'));
		self::assertSame(expected: '2026-12-30 00:00:00 Europe/Amsterdam', actual: $day->until->format('Y-m-d H:i:s e'));
	}//end testATimelineDayCarriesTheCallerAndTheDay()

	/**
	 * Only an event with a start and an end that is not an all-day event is timed; a cancelled one says so.
	 *
	 * @return void
	 */
	public function testOnlyATimedEventIsTimedAndCancellationIsRead(): void {
		self::assertTrue(self::event()->isTimed());
		self::assertFalse(self::event()->isCancelled());
		self::assertTrue(self::event(extra: ['STATUS' => ['cancelled', []]])->isCancelled());
		self::assertFalse(self::event(extra: ['DTSTART' => [self::on(time: '00:00'), ['VALUE' => 'date']]])->isTimed());
		self::assertFalse((new AppointmentEvent(event: ['DTSTART' => [self::on(time: '09:00'), []]]))->isTimed());
		self::assertFalse((new AppointmentEvent(event: ['DTSTART' => ['09:00', []], 'DTEND' => [self::on(time: '10:00'), []]]))->isTimed());
	}//end testOnlyATimedEventIsTimedAndCancellationIsRead()

	/**
	 * The span, the duration and the first start come from DTSTART and DTEND; a negative duration is zero.
	 *
	 * @return void
	 */
	public function testSpanDurationAndFirstStartComeFromTheEvent(): void {
		$event = self::event();

		self::assertSame(expected: [self::on(time: '09:00')->getTimestamp(), self::on(time: '10:30')->getTimestamp()], actual: $event->span());
		self::assertSame(expected: 5400, actual: $event->duration());
		self::assertSame(expected: '2026-12-29 09:00 Europe/Amsterdam', actual: $event->firstStart()?->format('Y-m-d H:i e'));
		self::assertSame(expected: 0, actual: self::event(extra: ['DTEND' => [self::on(time: '08:00'), []]])->duration());
		self::assertNull((new AppointmentEvent(event: []))->firstStart());
	}//end testSpanDurationAndFirstStartComeFromTheEvent()

	/**
	 * The rule is read only from an event that is not itself an overridden occurrence.
	 *
	 * @return void
	 */
	public function testTheRuleIsReadOnlyFromAnEventThatIsNotAnOverride(): void {
		self::assertSame(expected: '', actual: self::event()->rule());
		self::assertSame(expected: 'FREQ=DAILY', actual: self::event(extra: ['RRULE' => ['FREQ=DAILY', []]])->rule());
		self::assertSame(expected: '', actual: self::event(extra: ['RRULE' => ['FREQ=DAILY', []], 'RECURRENCE-ID' => [self::on(time: '09:00'), []]])->rule());
		self::assertSame(expected: '', actual: self::event(extra: ['RRULE' => [42, []]])->rule());
	}//end testTheRuleIsReadOnlyFromAnEventThatIsNotAnOverride()

	/**
	 * The skipped starts are the overridden ones plus every EXDATE that is a moment.
	 *
	 * @return void
	 */
	public function testSkippedStartsAreTheOverridesAndTheExdates(): void {
		$event = self::event(extra: ['EXDATE' => [[self::on(time: '09:00'), []], self::on(time: '12:00'), ['not a moment', []]]]);

		self::assertSame(expected: [11, self::on(time: '09:00')->getTimestamp(), self::on(time: '12:00')->getTimestamp()], actual: $event->skipped());
		self::assertSame(expected: [11], actual: self::event(extra: ['EXDATE' => 'not a list'])->skipped());
	}//end testSkippedStartsAreTheOverridesAndTheExdates()

	/**
	 * An occurrence becomes a block clipped to the day; one that does not reach into the day is no block.
	 *
	 * @return void
	 */
	public function testAnOccurrenceIsClippedToTheDay(): void {
		$day   = new TimelineDay(userId: 'alice', from: self::on(time: '12:00')->setTime(0, 0), until: self::on(time: '12:00')->setTime(0, 0)->modify('+1 day'));
		$block = self::event()->blockWithin(span: [self::on(time: '23:00')->getTimestamp(), self::on(time: '23:00')->modify('+2 hours')->getTimestamp()], day: $day);

		self::assertNotNull($block);
		self::assertSame(expected: 'calendar/standup', actual: $block->object);
		self::assertSame(expected: 'Stand-up', actual: $block->title);
		self::assertSame(expected: 'calendar', actual: $block->app);
		self::assertSame(expected: self::on(time: '23:00')->getTimestamp(), actual: $block->start);
		self::assertSame(expected: $day->until->getTimestamp(), actual: $block->end);
		self::assertNull(self::event()->blockWithin(span: [$day->until->getTimestamp(), $day->until->getTimestamp() + 3600], day: $day));
	}//end testAnOccurrenceIsClippedToTheDay()

	/**
	 * The caller attends an event without attendees, one they organised, or one they accepted, matched without case or "mailto:".
	 *
	 * @return void
	 */
	public function testTheCallerAttendsWhatTheyOrganisedOrAccepted(): void {
		$alice    = ['mailto:Alice@Example.com', ['PARTSTAT' => 'ACCEPTED']];
		$declined = ['mailto:alice@example.com', ['PARTSTAT' => 'DECLINED']];
		$bob      = ['mailto:bob@example.com', ['PARTSTAT' => 'ACCEPTED']];

		self::assertTrue(self::event()->attendedBy(email: 'alice@example.com'));
		self::assertTrue(self::event(extra: ['ATTENDEE' => [$bob, $alice]])->attendedBy(email: 'alice@example.com'));
		self::assertTrue(self::event(extra: ['ATTENDEE' => [$bob], 'ORGANIZER' => ['MAILTO:alice@example.com', []]])->attendedBy(email: 'alice@example.com'));
		self::assertFalse(self::event(extra: ['ATTENDEE' => [$bob, $declined]])->attendedBy(email: 'alice@example.com'));
		self::assertFalse(self::event(extra: ['ATTENDEE' => [$alice, 'not a line']])->attendedBy(email: ''));
		self::assertFalse(self::event(extra: ['ATTENDEE' => [['mailto:alice@example.com', ['PARTSTAT' => ['ACCEPTED']]]]])->attendedBy(email: 'alice@example.com'));
	}//end testTheCallerAttendsWhatTheyOrganisedOrAccepted()
}//end class
