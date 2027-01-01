<?php

/**
 * Humaniq CloseDayRow
 *
 * One row of the close-day page: an object, its blocks, the minutes proposed and booked.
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-the-days-proposal-per-object-req-dtl-cd-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

/**
 * A close-day row.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-the-days-proposal-per-object-req-dtl-cd-001
 */
final class CloseDayRow {

	/**
	 * Constructor.
	 *
	 * @param string              $object  The object's key.
	 * @param int                 $minutes The minutes the timeline proposes.
	 * @param int                 $booked  The minutes already booked on it.
	 * @param list<TimelineBlock> $blocks  The object's own blocks of the day.
	 * @param string|null         $url     The object's address in its own app, when one is known.
	 */
	public function __construct(
		public readonly string $object,
		public readonly int $minutes,
		public readonly int $booked,
		public readonly array $blocks,
		public readonly ?string $url=null,
	) {
	}//end __construct()

	/**
	 * The row as the page reads it, on the given day.
	 *
	 * @param string $date The day as YYYY-MM-DD.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
	 */
	public function toArray(string $date): array {
		$first = ($this->blocks[0] ?? null);
		$row   = [
			'date'            => $date,
			'object'          => $this->object,
			'title'           => ($first->title ?? $this->object),
			'app'             => ($first->app ?? ''),
			'blocks'          => array_map(static fn (TimelineBlock $block): array => ['start' => $block->start, 'end' => $block->end, 'from' => date('H:i', $block->start), 'to' => date('H:i', $block->end)], $this->blocks),
			'proposedMinutes' => max(0, $this->minutes - $this->booked),
			'bookedMinutes'   => $this->booked,
		];

		if ($this->url !== null) {
			$row['url'] = $this->url;
		}

		return $row;
	}//end toArray()
}//end class
