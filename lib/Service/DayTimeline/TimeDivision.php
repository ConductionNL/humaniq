<?php

/**
 * Humaniq TimeDivision
 *
 * Divides the time of a day over overlapping blocks: during any moment that n
 * blocks cover, each of them gets 1/n of it, so no time is counted twice.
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
 * Proposed minutes per object from blocks that may overlap.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
 */
final class TimeDivision {

	/**
	 * The minutes each object is proposed, keyed by object, in order of first appearance.
	 *
	 * @param list<TimelineBlock> $blocks The blocks of one day: runs of events and appointments.
	 *
	 * @return array<string, float>
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
	 */
	public function minutesPerObject(array $blocks): array {
		$minutes    = [];
		$boundaries = [];
		foreach ($blocks as $block) {
			$minutes[$block->object] = 0.0;
			$boundaries[$block->start] = true;
			$boundaries[$block->end]   = true;
		}

		$moments = array_keys($boundaries);
		sort($moments);
		$count = count($moments);
		for ($index = 1; $index < $count; $index++) {
			$from     = $moments[($index - 1)];
			$to       = $moments[$index];
			$covering = array_values(
				array_filter(
					$blocks,
					static fn (TimelineBlock $block): bool => $block->start <= $from && $block->end >= $to
				)
			);
			if ($covering === []) {
				continue;
			}

			$share = (($to - $from) / 60) / count($covering);
			foreach ($covering as $block) {
				$minutes[$block->object] += $share;
			}
		}

		return $minutes;
	}//end minutesPerObject()
}//end class
