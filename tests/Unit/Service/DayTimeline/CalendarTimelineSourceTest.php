<?php

/**
 * CalendarTimelineSource unit tests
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
use OCA\Humaniq\Service\DayTimeline\CalendarTimelineSource;
use OCA\Humaniq\Service\DayTimeline\TimelineBlock;
use OCA\Humaniq\Service\DayTimeline\TimelineDay;
use OCP\Calendar\ICalendarQuery;
use OCP\Calendar\IManager;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;

/**
 * Which calendar events become blocks of the caller's day.
 */
class CalendarTimelineSourceTest extends TestCase {

	/**
	 * A moment on 29 December 2026, UTC.
	 *
	 * @param string $time Hours and minutes.
	 *
	 * @return DateTimeImmutable
	 */
	private static function on(string $time): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-29 '.$time, new DateTimeZone('UTC'));
	}//end on()

	/**
	 * An event as the calendar search answers it.
	 *
	 * @param string                                   $summary   The title.
	 * @param string                                   $start     Start time.
	 * @param string                                   $end       End time.
	 * @param array<string, mixed>                     $extra     Other properties (STATUS, ORGANIZER, ATTENDEE).
	 * @param array<string, string>                    $startParams Parameters of DTSTART.
	 *
	 * @return array<string, mixed>
	 */
	private static function event(string $summary, string $start, string $end, array $extra=[], array $startParams=[]): array {
		return array_merge(
			[
				'SUMMARY' => [$summary, []],
				'DTSTART' => [self::on(time: $start), $startParams],
				'DTEND'   => [self::on(time: $end), []],
			],
			$extra
		);
	}//end event()

	/**
	 * The blocks the source reads for alice from the given search results.
	 *
	 * @param list<array<string, mixed>> $results The search results, each with uid and objects.
	 * @param bool                       $asked   Set when the query was made for alice's principal.
	 *
	 * @return list<TimelineBlock>
	 */
	private function read(array $results, bool &$asked=false): array {
		$query    = $this->createMock(ICalendarQuery::class);
		$calendar = $this->createMock(IManager::class);
		$calendar->method('newQuery')->willReturnCallback(
			static function (string $principal) use ($query, &$asked): ICalendarQuery {
				$asked = ($principal === 'principals/users/alice');
				return $query;
			}
		);
		$calendar->method('searchForPrincipal')->willReturn($results);

		$user = $this->createMock(IUser::class);
		$user->method('getEMailAddress')->willReturn('Alice@Example.com');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('alice')->willReturn($user);

		return (new CalendarTimelineSource(calendars: $calendar, users: $users))
			->read(day: new TimelineDay(userId: 'alice', from: self::on(time: '00:00')->setTime(0, 0), until: self::on(time: '00:00')->setTime(0, 0)->modify('+1 day')))
			->appointments;
	}//end read()

	/**
	 * Own, organised and accepted appointments are blocks; declined, cancelled and all-day ones are not.
	 *
	 * @return void
	 */
	public function testOnlyAppointmentsTheCallerTakesPartInAreBlocks(): void {
		$asked  = false;
		$blocks = $this->read(
			results: [
				['uid' => 'own', 'objects' => [self::event(summary: 'Focus', start: '08:00', end: '09:00')]],
				['uid' => 'organised', 'objects' => [self::event(summary: 'Planning', start: '09:00', end: '09:30', extra: ['ORGANIZER' => ['mailto:alice@example.com', []], 'ATTENDEE' => [['mailto:bob@example.com', ['PARTSTAT' => 'NEEDS-ACTION']]]])]],
				['uid' => 'accepted', 'objects' => [self::event(summary: 'Meeting M', start: '11:00', end: '12:00', extra: ['ORGANIZER' => ['mailto:bob@example.com', []], 'ATTENDEE' => [['MAILTO:alice@example.com', ['PARTSTAT' => 'ACCEPTED']]]])]],
				['uid' => 'declined', 'objects' => [self::event(summary: 'Declined', start: '13:00', end: '14:00', extra: ['ORGANIZER' => ['mailto:bob@example.com', []], 'ATTENDEE' => [['mailto:alice@example.com', ['PARTSTAT' => 'DECLINED']]]])]],
				['uid' => 'cancelled', 'objects' => [self::event(summary: 'Cancelled', start: '14:00', end: '15:00', extra: ['STATUS' => ['CANCELLED', []]])]],
				['uid' => 'allday', 'objects' => [self::event(summary: 'Holiday', start: '00:00', end: '00:00', startParams: ['VALUE' => 'DATE'])]],
			],
			asked: $asked
		);

		self::assertTrue($asked, 'the query is made for the caller only');
		self::assertSame(
			expected: [['calendar/own', 'Focus'], ['calendar/organised', 'Planning'], ['calendar/accepted', 'Meeting M']],
			actual: array_map(static fn (TimelineBlock $block): array => [$block->object, $block->title], $blocks)
		);
		self::assertSame(expected: self::on(time: '11:00')->getTimestamp(), actual: $blocks[2]->start);
		self::assertSame(expected: self::on(time: '12:00')->getTimestamp(), actual: $blocks[2]->end);
	}//end testOnlyAppointmentsTheCallerTakesPartInAreBlocks()

	/**
	 * An appointment that runs past midnight is clipped to the day.
	 *
	 * @return void
	 */
	public function testAnAppointmentIsClippedToTheDay(): void {
		$late           = self::event(summary: 'Night shift', start: '22:00', end: '23:00');
		$late['DTEND']  = [self::on(time: '02:00')->modify('+1 day'), []];
		$blocks         = $this->read(results: [['uid' => 'night', 'objects' => [$late]]]);

		self::assertCount(expectedCount: 1, haystack: $blocks);
		self::assertSame(expected: self::on(time: '00:00')->modify('+1 day')->getTimestamp(), actual: $blocks[0]->end);
	}//end testAnAppointmentIsClippedToTheDay()

	/**
	 * A daily stand-up that started a week ago is a block today, unless today's occurrence is stored as its own event.
	 *
	 * @return void
	 */
	public function testARecurringAppointmentIsABlockOnEveryDayItRecurs(): void {
		$standUp            = self::event(summary: 'Stand-up', start: '09:00', end: '09:15', extra: ['RRULE' => ['FREQ=DAILY', []]]);
		$standUp['DTSTART'] = [self::on(time: '09:00')->modify('-7 days'), []];
		$standUp['DTEND']   = [self::on(time: '09:15')->modify('-7 days'), []];

		$blocks = $this->read(results: [['uid' => 'standup', 'objects' => [$standUp]]]);
		self::assertSame(
			expected: [['calendar/standup', self::on(time: '09:00')->getTimestamp(), self::on(time: '09:15')->getTimestamp()]],
			actual: array_map(static fn (TimelineBlock $block): array => [$block->object, $block->start, $block->end], $blocks)
		);

		$moved                  = self::event(summary: 'Stand-up', start: '10:00', end: '10:15');
		$moved['RECURRENCE-ID'] = [self::on(time: '09:00'), []];
		$blocks                 = $this->read(results: [['uid' => 'standup', 'objects' => [$standUp, $moved]]]);
		self::assertSame(
			expected: [[self::on(time: '10:00')->getTimestamp(), self::on(time: '10:15')->getTimestamp()]],
			actual: array_map(static fn (TimelineBlock $block): array => [$block->start, $block->end], $blocks)
		);
	}//end testARecurringAppointmentIsABlockOnEveryDayItRecurs()
}//end class
