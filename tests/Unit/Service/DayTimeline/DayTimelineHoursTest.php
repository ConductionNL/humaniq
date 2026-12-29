<?php

/**
 * Day timeline block and division unit tests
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Humaniq\Service\DayTimeline\TimeDivision;
use OCA\Humaniq\Service\DayTimeline\TimelineBlock;
use OCA\Humaniq\Service\DayTimeline\TimelineBlockBuilder;
use OCA\Humaniq\Service\DayTimeline\TimelineEvent;
use PHPUnit\Framework\TestCase;

/**
 * The worked examples of humaniq#2028: blocks from events, and minutes divided over overlaps.
 */
class DayTimelineHoursTest extends TestCase {

	/**
	 * The block builder under test.
	 *
	 * @var TimelineBlockBuilder
	 */
	private TimelineBlockBuilder $builder;

	/**
	 * The division under test.
	 *
	 * @var TimeDivision
	 */
	private TimeDivision $division;

	/**
	 * Set up the subjects.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->builder  = new TimelineBlockBuilder();
		$this->division = new TimeDivision();
	}//end setUp()

	/**
	 * A Unix timestamp for a time on the example day.
	 *
	 * @param string $time Hours and minutes, for example 09:05.
	 *
	 * @return int
	 */
	private static function at(string $time): int {
		return (new DateTimeImmutable('2026-12-29 '.$time, new DateTimeZone('UTC')))->getTimestamp();
	}//end at()

	/**
	 * Events on one object at the given times.
	 *
	 * @param string       $object The object's key.
	 * @param list<string> $times  The times, for example 09:00.
	 *
	 * @return list<TimelineEvent>
	 */
	private static function events(string $object, array $times): array {
		return array_map(
			static fn (string $time): TimelineEvent => new TimelineEvent(at: self::at(time: $time), object: $object, title: 'Title of '.$object, app: 'pipelinq'),
			$times
		);
	}//end events()

	/**
	 * A block on one object between two times.
	 *
	 * @param string $object The object's key.
	 * @param string $start  The start time.
	 * @param string $end    The end time.
	 *
	 * @return TimelineBlock
	 */
	private static function block(string $object, string $start, string $end): TimelineBlock {
		return new TimelineBlock(object: $object, title: $object, app: 'calendar', start: self::at(time: $start), end: self::at(time: $end));
	}//end block()

	/**
	 * Each block as object, start and end, for comparing.
	 *
	 * @param list<TimelineBlock> $blocks The blocks.
	 *
	 * @return list<array{0: string, 1: string, 2: string}>
	 */
	private static function spans(array $blocks): array {
		return array_map(
			static fn (TimelineBlock $block): array => [$block->object, gmdate('H:i', $block->start), gmdate('H:i', $block->end)],
			$blocks
		);
	}//end spans()

	/**
	 * Events at 09:00, 09:05 and 09:20 make one block of 20 minutes.
	 *
	 * @return void
	 */
	public function testABlockRunsFromTheFirstToTheLastEvent(): void {
		$blocks = $this->builder->blocks(events: self::events(object: 'case-A', times: ['09:05', '09:00', '09:20']));

		self::assertSame(expected: [['case-A', '09:00', '09:20']], actual: self::spans(blocks: $blocks));
		self::assertEqualsWithDelta(expected: 20.0, actual: $this->division->minutesPerObject(blocks: $blocks)['case-A'], delta: 0.0001);
	}//end testABlockRunsFromTheFirstToTheLastEvent()

	/**
	 * A 30-minute gap splits the events into two blocks of 10 minutes each.
	 *
	 * @return void
	 */
	public function testAGapLongerThanFifteenMinutesEndsABlock(): void {
		$blocks = $this->builder->blocks(events: self::events(object: 'case-A', times: ['09:00', '09:10', '09:40', '09:50']));

		self::assertSame(expected: [['case-A', '09:00', '09:10'], ['case-A', '09:40', '09:50']], actual: self::spans(blocks: $blocks));
		self::assertEqualsWithDelta(expected: 20.0, actual: $this->division->minutesPerObject(blocks: $blocks)['case-A'], delta: 0.0001);
	}//end testAGapLongerThanFifteenMinutesEndsABlock()

	/**
	 * A gap of exactly 15 minutes keeps the block; one second more ends it.
	 *
	 * @return void
	 */
	public function testAGapOfExactlyFifteenMinutesDoesNotEndABlock(): void {
		$kept = $this->builder->blocks(events: self::events(object: 'case-A', times: ['09:00', '09:15']));
		self::assertSame(expected: [['case-A', '09:00', '09:15']], actual: self::spans(blocks: $kept));

		$split = $this->builder->blocks(
			events: [
				new TimelineEvent(at: self::at(time: '09:00'), object: 'case-A', title: 'A', app: 'pipelinq'),
				new TimelineEvent(at: (self::at(time: '09:15') + 1), object: 'case-A', title: 'A', app: 'pipelinq'),
			]
		);
		self::assertCount(expectedCount: 2, haystack: $split);
	}//end testAGapOfExactlyFifteenMinutesDoesNotEndABlock()

	/**
	 * Events on another object in between do not end a block.
	 *
	 * @return void
	 */
	public function testEventsOnAnotherObjectDoNotEndABlock(): void {
		$blocks = $this->builder->blocks(
			events: array_merge(
				self::events(object: 'case-A', times: ['09:00', '09:10']),
				self::events(object: 'lead-B', times: ['09:05'])
			)
		);

		self::assertSame(expected: [['case-A', '09:00', '09:10'], ['lead-B', '09:05', '09:05']], actual: self::spans(blocks: $blocks));
	}//end testEventsOnAnotherObjectDoNotEndABlock()

	/**
	 * A 09:00-10:00 and B 09:30-10:30 are each proposed 45 minutes, 90 in total.
	 *
	 * @return void
	 */
	public function testOverlappingTimeIsDividedNeverCountedTwice(): void {
		$minutes = $this->division->minutesPerObject(
			blocks: [self::block(object: 'case-A', start: '09:00', end: '10:00'), self::block(object: 'lead-B', start: '09:30', end: '10:30')]
		);

		self::assertEqualsWithDelta(expected: 45.0, actual: $minutes['case-A'], delta: 0.0001);
		self::assertEqualsWithDelta(expected: 45.0, actual: $minutes['lead-B'], delta: 0.0001);
		self::assertEqualsWithDelta(expected: 90.0, actual: array_sum($minutes), delta: 0.0001);
	}//end testOverlappingTimeIsDividedNeverCountedTwice()

	/**
	 * Meeting M 11:00-12:00 with case C touched 11:20-11:40 gives M 50 and C 10 minutes.
	 *
	 * @return void
	 */
	public function testACalendarAppointmentTakesPartInTheDivision(): void {
		$blocks   = $this->builder->blocks(events: self::events(object: 'case-C', times: ['11:20', '11:30', '11:40']));
		$blocks[] = self::block(object: 'meeting-M', start: '11:00', end: '12:00');

		$minutes = $this->division->minutesPerObject(blocks: $blocks);

		self::assertEqualsWithDelta(expected: 50.0, actual: $minutes['meeting-M'], delta: 0.0001);
		self::assertEqualsWithDelta(expected: 10.0, actual: $minutes['case-C'], delta: 0.0001);
		self::assertEqualsWithDelta(expected: 60.0, actual: array_sum($minutes), delta: 0.0001);
	}//end testACalendarAppointmentTakesPartInTheDivision()

	/**
	 * Three blocks over the same minutes share them in thirds.
	 *
	 * @return void
	 */
	public function testThreeOverlappingBlocksShareInThirds(): void {
		$minutes = $this->division->minutesPerObject(
			blocks: [
				self::block(object: 'a', start: '13:00', end: '13:30'),
				self::block(object: 'b', start: '13:00', end: '13:30'),
				self::block(object: 'c', start: '13:00', end: '13:30'),
			]
		);

		self::assertEqualsWithDelta(expected: 10.0, actual: $minutes['a'], delta: 0.0001);
		self::assertEqualsWithDelta(expected: 30.0, actual: array_sum($minutes), delta: 0.0001);
	}//end testThreeOverlappingBlocksShareInThirds()

	/**
	 * A single event makes a block of no length, and no events make no blocks.
	 *
	 * @return void
	 */
	public function testASingleEventIsProposedNoTime(): void {
		$blocks = $this->builder->blocks(events: self::events(object: 'doc-D', times: ['14:00']));

		self::assertSame(expected: ['doc-D' => 0.0], actual: $this->division->minutesPerObject(blocks: $blocks));
		self::assertSame(expected: [], actual: $this->builder->blocks(events: []));
		self::assertSame(expected: [], actual: $this->division->minutesPerObject(blocks: []));
	}//end testASingleEventIsProposedNoTime()
}//end class
