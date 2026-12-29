<?php

/**
 * Humaniq RecurringOccurrences
 *
 * The stretches of one calendar day a recurring appointment takes. The calendar
 * search answers a recurring appointment once, with the first occurrence's start
 * and its RRULE; this expands the rule over the day, skips the dates its EXDATE
 * lines exclude and the occurrences stored as their own event (RECURRENCE-ID).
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

use Sabre\VObject\Recur\RRuleIterator;
use Throwable;

/**
 * Expands one appointment's recurrence rule over a stretch of time.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class RecurringOccurrences {

	/**
	 * The most occurrences of one appointment read for a day.
	 */
	public const LIMIT = 96;

	/**
	 * The [start, end) timestamps of the occurrences that overlap the day.
	 *
	 * An appointment without a rule, or with one that cannot be read, is its own single occurrence.
	 *
	 * @param AppointmentEvent $appointment The appointment.
	 * @param TimelineDay      $day         The day.
	 *
	 * @return list<array{0: int, 1: int}>
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function spans(AppointmentEvent $appointment, TimelineDay $day): array {
		$starts = $this->starts(appointment: $appointment, day: $day);
		if ($starts === null) {
			return [$appointment->span()];
		}

		$duration = $appointment->duration();
		$skipped  = $appointment->skipped();
		$spans    = [];
		foreach ($starts as $at) {
			if (in_array($at, $skipped, true) === false && $at + $duration > $day->from->getTimestamp()) {
				$spans[] = [$at, $at + $duration];
			}
		}

		return $spans;
	}//end spans()

	/**
	 * The starts of the occurrences from just before the day until its end, at most LIMIT of them,
	 * or null when the appointment does not recur or its rule cannot be read.
	 *
	 * @param AppointmentEvent $appointment The appointment.
	 * @param TimelineDay      $day         The day.
	 *
	 * @return list<int>|null
	 */
	private function starts(AppointmentEvent $appointment, TimelineDay $day): ?array {
		$iterator = $this->iterator(appointment: $appointment, day: $day);
		if ($iterator === null) {
			return null;
		}

		$starts = [];
		$until  = $day->until->getTimestamp();
		for ($read = 0; $read < self::LIMIT && $iterator->valid() === true && $iterator->current()->getTimestamp() < $until; $read++) {
			$starts[] = $iterator->current()->getTimestamp();
			$iterator->next();
		}

		return $starts;
	}//end starts()

	/**
	 * The appointment's occurrences, fast-forwarded to the first one that can still run into the day,
	 * or null when it has no rule or the rule cannot be read.
	 *
	 * @param AppointmentEvent $appointment The appointment.
	 * @param TimelineDay      $day         The day.
	 *
	 * @return RRuleIterator|null
	 */
	private function iterator(AppointmentEvent $appointment, TimelineDay $day): ?RRuleIterator {
		$rule  = $appointment->rule();
		$first = $appointment->firstStart();
		if ($rule === '' || $first === null) {
			return null;
		}

		try {
			$iterator = new RRuleIterator($rule, $first);
			$iterator->fastForward($day->from->modify('-'.$appointment->duration().' seconds'));
		} catch (Throwable) {
			return null;
		}

		return $iterator;
	}//end iterator()
}//end class
