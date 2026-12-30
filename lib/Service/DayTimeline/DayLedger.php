<?php

/**
 * Humaniq DayLedger
 *
 * What a user already did with a day: the time entries booked and the rows discarded.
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

/**
 * The booked entries and discarded objects of a user's day.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
 */
final class DayLedger {

	/**
	 * Constructor.
	 *
	 * @param array<int, array<string, mixed>> $booked    The user's TimeEntry rows of the day.
	 * @param list<string>                     $discarded The objects the user discarded that day.
	 */
	public function __construct(
		public readonly array $booked=[],
		public readonly array $discarded=[],
	) {
	}//end __construct()

	/**
	 * The minutes booked per object, read from the entries' `domainObjectType`, `domainObjectRef` and `hours`.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
	 */
	public function bookedMinutes(): array {
		$minutes = [];
		foreach ($this->booked as $entry) {
			$object = self::objectOf(entry: $entry);
			if ($object === '' || is_numeric($entry['hours'] ?? null) === false) {
				continue;
			}

			$minutes[$object] = (($minutes[$object] ?? 0) + (int)round((float)$entry['hours'] * 60));
		}

		return $minutes;
	}//end bookedMinutes()

	/**
	 * The timeline key of an entry's host object (`<register>/<schema>/<uuid>`), empty without one.
	 *
	 * @param array<string, mixed> $entry A TimeEntry row.
	 *
	 * @return string
	 */
	private static function objectOf(array $entry): string {
		$type = (string)($entry['domainObjectType'] ?? '');
		$ref  = (string)($entry['domainObjectRef'] ?? '');

		return ($type === '' || $ref === '') ? '' : str_replace(':', '/', $type).'/'.$ref;
	}//end objectOf()

	/**
	 * Whether the user discarded the object's row.
	 *
	 * @param string $object The object's key.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function isDiscarded(string $object): bool {
		return in_array($object, $this->discarded, true);
	}//end isDiscarded()
}//end class
