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
		$minutes = array_fill_keys(array_map(static fn (TimelineBlock $block): string => $block->object, $blocks), 0.0);
		$moments = self::moments(blocks: $blocks);
		$count   = count($moments);
		for ($index = 1; $index < $count; $index++) {
			foreach (self::shares(blocks: $blocks, slice: [$moments[($index - 1)], $moments[$index]]) as $object => $share) {
				$minutes[$object] += $share;
			}
		}

		return $minutes;
	}//end minutesPerObject()

	/**
	 * Every moment a block starts or ends, in order, each once.
	 *
	 * @param list<TimelineBlock> $blocks The blocks.
	 *
	 * @return list<int>
	 */
	private static function moments(array $blocks): array {
		$boundaries = [];
		foreach ($blocks as $block) {
			$boundaries[$block->start] = true;
			$boundaries[$block->end]   = true;
		}

		$moments = array_keys($boundaries);
		sort($moments);

		return $moments;
	}//end moments()

	/**
	 * The minutes of one slice of time, divided equally over the blocks that cover all of it.
	 *
	 * @param list<TimelineBlock>   $blocks The blocks.
	 * @param array{0: int, 1: int} $slice  The slice as [from, to).
	 *
	 * @return array<string, float> The minutes each object gets of the slice.
	 */
	private static function shares(array $blocks, array $slice): array {
		[$from, $to] = $slice;
		$covering    = array_filter($blocks, static fn (TimelineBlock $block): bool => $block->start <= $from && $block->end >= $to);
		$shares      = [];
		foreach ($covering as $block) {
			$shares[$block->object] = (($shares[$block->object] ?? 0.0) + ((float)($to - $from) / 60.0 / (float)count($covering)));
		}

		return $shares;
	}//end shares()
}//end class
