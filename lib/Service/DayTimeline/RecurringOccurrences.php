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

use DateTimeImmutable;
use DateTimeInterface;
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
	 * The [start, end) timestamps of the occurrences that overlap [from, until).
	 *
	 * An appointment without a rule, or with one that cannot be read, is its own single occurrence.
	 *
	 * @param array<string, mixed> $event      The event, as the calendar search answers it.
	 * @param DateTimeInterface    $start      The event's start (the first occurrence's).
	 * @param DateTimeInterface    $end        The event's end.
	 * @param DateTimeImmutable    $from       Start of the day.
	 * @param DateTimeImmutable    $until      End of the day.
	 * @param list<int>            $overridden Starts of occurrences stored as their own event.
	 *
	 * @return list<array{0: int, 1: int}>
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function spans(
		array $event,
		DateTimeInterface $start,
		DateTimeInterface $end,
		DateTimeImmutable $from,
		DateTimeImmutable $until,
		array $overridden=[]
	): array {
		$single   = [[$start->getTimestamp(), $end->getTimestamp()]];
		$rule     = ($event['RRULE'][0] ?? null);
		$duration = max(0, $end->getTimestamp() - $start->getTimestamp());
		if (is_string($rule) === false || $rule === '' || isset($event['RECURRENCE-ID']) === true) {
			return $single;
		}

		try {
			$first    = (new DateTimeImmutable('@'.$start->getTimestamp()))->setTimezone($start->getTimezone());
			$iterator = new RRuleIterator($rule, $first);
			$iterator->fastForward($from->modify('-'.$duration.' seconds'));
		} catch (Throwable) {
			return $single;
		}

		$skip  = array_merge($overridden, $this->excluded(event: $event));
		$spans = [];
		$read  = 0;
		while ($iterator->valid() === true && $read < self::LIMIT) {
			$read++;
			$at = $iterator->current()->getTimestamp();
			if ($at >= $until->getTimestamp()) {
				break;
			}

			if (in_array($at, $skip, true) === false && $at + $duration > $from->getTimestamp()) {
				$spans[] = [$at, $at + $duration];
			}

			$iterator->next();
		}

		return $spans;
	}//end spans()

	/**
	 * The starts the event's EXDATE lines exclude.
	 *
	 * @param array<string, mixed> $event The event.
	 *
	 * @return list<int>
	 */
	private function excluded(array $event): array {
		$excluded = [];
		$lines    = ($event['EXDATE'] ?? []);
		foreach ((is_array($lines) === true ? $lines : []) as $line) {
			$value = (is_array($line) === true ? ($line[0] ?? null) : $line);
			if ($value instanceof DateTimeInterface) {
				$excluded[] = $value->getTimestamp();
			}
		}

		return $excluded;
	}//end excluded()
}//end class
