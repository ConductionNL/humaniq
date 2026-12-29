<?php

/**
 * Humaniq TimelineBlockBuilder
 *
 * Turns the events of a day into blocks: one per run of events on the same
 * object, where a gap of more than 15 minutes starts a new run.
 *
 * @category Service
 * @package  OCA\Humaniq\Service\DayTimeline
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

namespace OCA\Humaniq\Service\DayTimeline;

/**
 * Groups events per object into blocks.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
 */
final class TimelineBlockBuilder {

	/**
	 * The longest gap, in seconds, that keeps two events on one object in the same block.
	 */
	public const MAX_GAP_SECONDS = 900;

	/**
	 * The blocks the events make, ordered by start and then by object.
	 *
	 * @param list<TimelineEvent> $events The events of one day, in any order.
	 *
	 * @return list<TimelineBlock>
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
	 */
	public function blocks(array $events): array {
		$blocks = array_map(fn (array $run): TimelineBlock => $this->close(first: $run[0], last: $run[1]), self::runs(events: $events));
		usort(
			$blocks,
			static fn (TimelineBlock $left, TimelineBlock $right): int => [$left->start, $left->object] <=> [$right->start, $right->object]
		);

		return $blocks;
	}//end blocks()

	/**
	 * The runs the events make: per object, events at most MAX_GAP_SECONDS apart.
	 *
	 * @param list<TimelineEvent> $events The events, in any order.
	 *
	 * @return array<int, array{0: TimelineEvent, 1: int}> Each run's first event and the time of its last.
	 */
	private static function runs(array $events): array {
		usort($events, static fn (TimelineEvent $left, TimelineEvent $right): int => [$left->object, $left->at] <=> [$right->object, $right->at]);
		$runs = [];
		foreach ($events as $event) {
			$current = array_key_last($runs);
			if ($current !== null && self::continues(run: $runs[$current], event: $event) === true) {
				$runs[$current] = [$runs[$current][0], $event->at];
				continue;
			}

			$runs[] = [$event, $event->at];
		}

		return $runs;
	}//end runs()

	/**
	 * Whether an event continues a run: same object, and at most MAX_GAP_SECONDS after the run's last event.
	 *
	 * @param array{0: TimelineEvent, 1: int} $run   The run.
	 * @param TimelineEvent                   $event The next event.
	 *
	 * @return bool
	 */
	private static function continues(array $run, TimelineEvent $event): bool {
		return $run[0]->object === $event->object && ($event->at - $run[1]) <= self::MAX_GAP_SECONDS;
	}//end continues()

	/**
	 * The block a finished run makes.
	 *
	 * @param TimelineEvent $first The run's first event.
	 * @param int           $last  The time of the run's last event.
	 *
	 * @return TimelineBlock
	 */
	private function close(TimelineEvent $first, int $last): TimelineBlock {
		return new TimelineBlock(
			object: $first->object,
			title: $first->title,
			app: $first->app,
			start: $first->at,
			end: $last,
		);
	}//end close()
}//end class
