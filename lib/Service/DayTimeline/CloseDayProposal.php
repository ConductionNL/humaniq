<?php

/**
 * Humaniq CloseDayProposal
 *
 * The rows of the close-day page: the day timeline's proposal per object, less
 * what the caller already booked on that object that day, without the rows the
 * caller discarded.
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
 * Turns a day timeline into the rows the caller confirms or discards.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
 */
final class CloseDayProposal {

	/**
	 * The close-day rows and the day's totals.
	 *
	 * @param DayTimeline                       $timeline  The caller's timeline of the day.
	 * @param array<int, array<string, mixed>>  $booked    The caller's TimeEntry rows of that day.
	 * @param list<string>                      $discarded The objects the caller discarded that day.
	 *
	 * @return array{date: string, rows: list<array<string, mixed>>, proposedMinutes: int, bookedMinutes: int}
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
	 */
	public function rows(DayTimeline $timeline, array $booked, array $discarded): array {
		$bookedPerObject = self::bookedMinutes(entries: $booked);
		$rows            = [];
		foreach ($timeline->minutes as $object => $minutes) {
			$object = (string)$object;
			if (in_array($object, $discarded, true) === true) {
				continue;
			}

			$rows[] = ['date' => $timeline->date] + $this->row(object: $object, minutes: (int)round((float)$minutes), booked: ($bookedPerObject[$object] ?? 0), blocks: $timeline->blocks);
		}

		return [
			'date'            => $timeline->date,
			'rows'            => $rows,
			'proposedMinutes' => array_sum(array_column($rows, 'proposedMinutes')),
			'bookedMinutes'   => array_sum(array_column($rows, 'bookedMinutes')),
		];
	}//end rows()

	/**
	 * One row: the object, its blocks and what is left to book on it.
	 *
	 * @param string              $object  The object's key.
	 * @param int                 $minutes The minutes the timeline proposes.
	 * @param int                 $booked  The minutes already booked on it.
	 * @param list<TimelineBlock> $blocks  Every block of the day.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $object, int $minutes, int $booked, array $blocks): array {
		$own   = array_values(array_filter($blocks, static fn (TimelineBlock $block): bool => $block->object === $object));
		$first = ($own[0] ?? null);

		return [
			'object'          => $object,
			'title'           => ($first->title ?? $object),
			'app'             => ($first->app ?? ''),
			'blocks'          => array_map(static fn (TimelineBlock $block): array => ['start' => $block->start, 'end' => $block->end], $own),
			'proposedMinutes' => max(0, $minutes - $booked),
			'bookedMinutes'   => $booked,
		];
	}//end row()

	/**
	 * The minutes booked per object, read from the entries' `sourceRef` and `hours`.
	 *
	 * @param array<int, array<string, mixed>> $entries The caller's TimeEntry rows of the day.
	 *
	 * @return array<string, int>
	 */
	private static function bookedMinutes(array $entries): array {
		$minutes = [];
		foreach ($entries as $entry) {
			$object = (string)($entry['sourceRef'] ?? '');
			if ($object === '' || is_numeric($entry['hours'] ?? null) === false) {
				continue;
			}

			$minutes[$object] = (($minutes[$object] ?? 0) + (int)round((float)$entry['hours'] * 60));
		}

		return $minutes;
	}//end bookedMinutes()
}//end class
