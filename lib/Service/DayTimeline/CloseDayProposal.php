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
	 * Constructor.
	 *
	 * @param ObjectLinkResolver|null $links Gives a row its object's address in the owning app; none leaves rows without one.
	 */
	public function __construct(private readonly ?ObjectLinkResolver $links=null) {

	}//end __construct()

	/**
	 * The close-day rows and the day's totals.
	 *
	 * A row with nothing left to propose is left out, so a fully booked day
	 * shows its empty state; its booked minutes still count in the total.
	 *
	 * @param DayTimeline $timeline The caller's timeline of the day.
	 * @param DayLedger   $ledger   What the caller booked and discarded that day.
	 *
	 * @return array{date: string, rows: list<array<string, mixed>>, proposedMinutes: int, bookedMinutes: int}
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
	 */
	public function rows(DayTimeline $timeline, DayLedger $ledger): array {
		$rows = $this->rowsOf(timeline: $timeline, ledger: $ledger);
		$open = array_values(array_filter($rows, static fn (array $row): bool => $row['proposedMinutes'] > 0));

		return [
			'date'            => $timeline->date,
			'rows'            => $open,
			'proposedMinutes' => array_sum(array_column($open, 'proposedMinutes')),
			'bookedMinutes'   => array_sum(array_column($rows, 'bookedMinutes')),
		];
	}//end rows()

	/**
	 * One row per proposed object the caller did not discard.
	 *
	 * @param DayTimeline $timeline The caller's timeline of the day.
	 * @param DayLedger   $ledger   What the caller booked and discarded that day.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rowsOf(DayTimeline $timeline, DayLedger $ledger): array {
		$booked = $ledger->bookedMinutes();
		$rows   = [];
		foreach ($timeline->minutes as $object => $minutes) {
			$object = (string)$object;
			if ($ledger->isDiscarded(object: $object) === true) {
				continue;
			}

			$own    = array_values(array_filter($timeline->blocks, static fn (TimelineBlock $block): bool => $block->object === $object));
			$row    = new CloseDayRow(object: $object, minutes: (int)round((float)$minutes), booked: ($booked[$object] ?? 0), blocks: $own);
			$rows[] = $this->withUrl(row: $row->toArray(date: $timeline->date), object: $object);
		}

		return $rows;
	}//end rowsOf()

	/**
	 * The row with its object's address in the owning app, when one is known.
	 *
	 * @param array<string, mixed> $row    The close-day row.
	 * @param string               $object The row's object key.
	 *
	 * @return array<string, mixed>
	 */
	private function withUrl(array $row, string $object): array {
		$url = $this->links?->urlFor(object: $object);
		if ($url !== null) {
			$row['url'] = $url;
		}

		return $row;
	}//end withUrl()
}//end class
