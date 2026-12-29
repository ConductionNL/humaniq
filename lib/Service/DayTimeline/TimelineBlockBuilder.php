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
		usort(
			$events,
			static fn (TimelineEvent $left, TimelineEvent $right): int => [$left->object, $left->at] <=> [$right->object, $right->at]
		);

		$blocks = [];
		$first  = null;
		$last   = 0;
		foreach ($events as $event) {
			if ($first !== null && $first->object === $event->object && ($event->at - $last) <= self::MAX_GAP_SECONDS) {
				$last = $event->at;
				continue;
			}

			if ($first !== null) {
				$blocks[] = $this->close(first: $first, last: $last);
			}

			$first = $event;
			$last  = $event->at;
		}

		if ($first !== null) {
			$blocks[] = $this->close(first: $first, last: $last);
		}

		usort(
			$blocks,
			static fn (TimelineBlock $left, TimelineBlock $right): int => [$left->start, $left->object] <=> [$right->start, $right->object]
		);

		return $blocks;
	}//end blocks()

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
