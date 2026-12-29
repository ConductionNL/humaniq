<?php

/**
 * Humaniq AppointmentEvent
 *
 * One event of a calendar object, as the calendar search answers it, with
 * the object's uid and the starts of the occurrences the object stores as
 * their own event.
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
use Stringable;

/**
 * One calendar event and what the day timeline reads from it.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class AppointmentEvent {

	/**
	 * The event's start, or null when it has none.
	 *
	 * @var DateTimeInterface|null
	 */
	public readonly ?DateTimeInterface $start;

	/**
	 * The event's end, or null when it has none.
	 *
	 * @var DateTimeInterface|null
	 */
	public readonly ?DateTimeInterface $end;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $event      The event, as the calendar search answers it.
	 * @param string               $uid        The calendar object's uid.
	 * @param list<int>            $overridden Starts of occurrences the object stores as their own event.
	 */
	public function __construct(
		public readonly array $event,
		public readonly string $uid='',
		public readonly array $overridden=[],
	) {
		$this->start = self::moment(value: ($event['DTSTART'][0] ?? null));
		$this->end   = self::moment(value: ($event['DTEND'][0] ?? null));
	}//end __construct()

	/**
	 * Whether the event has a start and an end and is not an all-day event.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function isTimed(): bool {
		return $this->start !== null
			&& $this->end !== null
			&& strtoupper(self::parameter(property: ($this->event['DTSTART'] ?? null), name: 'VALUE')) !== 'DATE';
	}//end isTimed()

	/**
	 * Whether the event is cancelled.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function isCancelled(): bool {
		return strtoupper((string)($this->event['STATUS'][0] ?? '')) === 'CANCELLED';
	}//end isCancelled()

	/**
	 * The event's first occurrence as [start, end) timestamps.
	 *
	 * @return array{0: int, 1: int}
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function span(): array {
		return [(int)$this->start?->getTimestamp(), (int)$this->end?->getTimestamp()];
	}//end span()

	/**
	 * How long one occurrence lasts, in seconds, never negative.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function duration(): int {
		[$start, $end] = $this->span();

		return max(0, $end - $start);
	}//end duration()

	/**
	 * The first occurrence's start in the event's own time zone, or null when it has none.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function firstStart(): ?DateTimeImmutable {
		if ($this->start === null) {
			return null;
		}

		return (new DateTimeImmutable('@'.$this->start->getTimestamp()))->setTimezone($this->start->getTimezone());
	}//end firstStart()

	/**
	 * The recurrence rule, or '' when the event has none or is itself an overridden occurrence.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function rule(): string {
		$rule = ($this->event['RRULE'][0] ?? null);
		if (is_string($rule) === false || isset($this->event['RECURRENCE-ID']) === true) {
			return '';
		}

		return $rule;
	}//end rule()

	/**
	 * The starts that do not occur: the EXDATE lines and the occurrences stored as their own event.
	 *
	 * @return list<int>
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function skipped(): array {
		$skipped = $this->overridden;
		$lines   = ($this->event['EXDATE'] ?? []);
		foreach ((is_array($lines) === true ? $lines : []) as $line) {
			$value = (is_array($line) === true ? ($line[0] ?? null) : $line);
			if ($value instanceof DateTimeInterface) {
				$skipped[] = $value->getTimestamp();
			}
		}

		return $skipped;
	}//end skipped()

	/**
	 * The block one occurrence makes on the day, clipped to the day, or null when nothing of it falls on the day.
	 *
	 * @param array{0: int, 1: int} $span The occurrence as [start, end) timestamps.
	 * @param TimelineDay           $day  The day.
	 *
	 * @return TimelineBlock|null
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function blockWithin(array $span, TimelineDay $day): ?TimelineBlock {
		$start = max($span[0], $day->from->getTimestamp());
		$end   = min($span[1], $day->until->getTimestamp());
		if ($end <= $start) {
			return null;
		}

		return new TimelineBlock(
			object: 'calendar/'.$this->uid,
			title: (string)($this->event['SUMMARY'][0] ?? ''),
			app: 'calendar',
			start: $start,
			end: $end,
		);
	}//end blockWithin()

	/**
	 * Whether the caller takes part: the appointment has no attendees, the caller organised it, or accepted it.
	 *
	 * @param string $email The caller's e-mail address, lower case.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public function attendedBy(string $email): bool {
		$attendees = ($this->event['ATTENDEE'] ?? []);
		if (is_array($attendees) === false || $attendees === []) {
			return true;
		}

		if ($email === '') {
			return false;
		}

		return self::address(value: ($this->event['ORGANIZER'][0] ?? '')) === $email
			|| self::acceptedBy(attendees: $attendees, email: $email) === true;
	}//end attendedBy()

	/**
	 * Whether the attendee with the caller's address accepted.
	 *
	 * @param array<mixed> $attendees The ATTENDEE lines, each as [value, parameters].
	 * @param string       $email     The caller's e-mail address, lower case, not empty.
	 *
	 * @return bool
	 */
	private static function acceptedBy(array $attendees, string $email): bool {
		foreach ($attendees as $attendee) {
			if (is_array($attendee) === true
				&& self::address(value: ($attendee[0] ?? '')) === $email
				&& strtoupper(self::parameter(property: $attendee, name: 'PARTSTAT')) === 'ACCEPTED'
			) {
				return true;
			}
		}

		return false;
	}//end acceptedBy()

	/**
	 * An organiser or attendee value as a lower-case address without "mailto:".
	 *
	 * @param mixed $value The value, for example "mailto:Alice@example.com".
	 *
	 * @return string
	 */
	private static function address(mixed $value): string {
		$address = strtolower(is_scalar($value) === true ? (string)$value : '');
		return str_starts_with($address, 'mailto:') === true ? substr($address, 7) : $address;
	}//end address()

	/**
	 * One parameter of a property as a string, '' when absent.
	 *
	 * @param mixed  $property The property as [value, parameters].
	 * @param string $name     The parameter's name.
	 *
	 * @return string
	 */
	private static function parameter(mixed $property, string $name): string {
		$parameters = (is_array($property) === true ? ($property[1] ?? []) : []);
		$value      = (is_array($parameters) === true ? ($parameters[$name] ?? '') : '');
		return (is_scalar($value) === true || $value instanceof Stringable) ? (string)$value : '';
	}//end parameter()

	/**
	 * A value when it is a moment, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeInterface|null
	 */
	private static function moment(mixed $value): ?DateTimeInterface {
		return ($value instanceof DateTimeInterface) ? $value : null;
	}//end moment()
}//end class
