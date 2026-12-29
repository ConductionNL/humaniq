<?php

/**
 * Humaniq CalendarTimelineSource
 *
 * The appointments of the caller's day from their own calendars: the ones
 * they organised, have to themselves, or accepted. Declined, cancelled and
 * all-day appointments make no block. A recurring appointment makes a block for
 * each of its occurrences on the day (RecurringOccurrences).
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
use OCP\Calendar\IManager;
use OCP\IUserManager;
use Override;

/**
 * Calendar appointments as blocks of the caller's day.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class CalendarTimelineSource implements TimelineSourceInterface {

	/**
	 * Constructor.
	 *
	 * @param IManager             $calendars   The calendar manager.
	 * @param IUserManager         $users       Finds the caller's e-mail address, as organiser and attendee name them.
	 * @param RecurringOccurrences $occurrences Expands a recurring appointment over the day.
	 */
	public function __construct(
		private readonly IManager $calendars,
		private readonly IUserManager $users,
		private readonly RecurringOccurrences $occurrences=new RecurringOccurrences(),
	) {

	}//end __construct()

	/**
	 * The source's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function name(): string {
		return 'calendar';
	}//end name()

	/**
	 * Whether a calendar backend is enabled.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	#[Override]
	public function isAvailable(): bool {
		return $this->calendars->isEnabled();
	}//end isAvailable()

	/**
	 * The caller's appointments of the day, each clipped to the day.
	 *
	 * @param string            $userId The caller.
	 * @param DateTimeImmutable $from   Start of the day.
	 * @param DateTimeImmutable $until  End of the day.
	 *
	 * @return TimelinePart
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
	 */
	#[Override]
	public function read(string $userId, DateTimeImmutable $from, DateTimeImmutable $until): TimelinePart {
		$query = $this->calendars->newQuery('principals/users/'.$userId);
		$query->setTimerangeStart($from);
		$query->setTimerangeEnd($until);

		$email        = strtolower((string)$this->users->get($userId)?->getEMailAddress());
		$appointments = [];
		foreach ($this->calendars->searchForPrincipal($query) as $result) {
			$objects    = ($result['objects'] ?? []);
			$overridden = $this->overridden(objects: $objects);
			foreach ($objects as $event) {
				$blocks = $this->appointment(
					event: $event,
					uid: (string)($result['uid'] ?? ''),
					email: $email,
					day: [$from, $until],
					overridden: $overridden
				);
				array_push($appointments, ...$blocks);
			}
		}

		return new TimelinePart(appointments: $appointments);
	}//end read()

	/**
	 * The starts of the occurrences that a calendar object stores as their own event.
	 *
	 * @param mixed $objects The object's events, as the calendar search answers them.
	 *
	 * @return list<int>
	 */
	private function overridden(mixed $objects): array {
		$starts = [];
		foreach ((is_array($objects) === true ? $objects : []) as $event) {
			$recurrenceId = (is_array($event) === true ? ($event['RECURRENCE-ID'][0] ?? null) : null);
			if ($recurrenceId instanceof DateTimeInterface) {
				$starts[] = $recurrenceId->getTimestamp();
			}
		}

		return $starts;
	}//end overridden()

	/**
	 * The blocks one event makes on the day: none, one, or one per occurrence of a recurring appointment.
	 *
	 * @param array<string, mixed>                       $event      The event, as the calendar search answers it.
	 * @param string                                     $uid        The calendar object's uid.
	 * @param string                                     $email      The caller's e-mail address, lower case.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $day The day as [start, end).
	 * @param list<int>                                  $overridden Starts of occurrences stored as their own event.
	 *
	 * @return list<TimelineBlock>
	 */
	private function appointment(array $event, string $uid, string $email, array $day, array $overridden): array {
		[$from, $until] = $day;
		$start          = ($event['DTSTART'][0] ?? null);
		$end            = ($event['DTEND'][0] ?? null);
		if (($start instanceof DateTimeInterface) === false || ($end instanceof DateTimeInterface) === false) {
			return [];
		}

		if (strtoupper($this->parameter(property: $event['DTSTART'], name: 'VALUE')) === 'DATE'
			|| strtoupper((string)($event['STATUS'][0] ?? '')) === 'CANCELLED'
			|| $this->attends(event: $event, email: $email) === false
		) {
			return [];
		}

		$blocks = [];
		$spans  = $this->occurrences->spans(event: $event, start: $start, end: $end, from: $from, until: $until, overridden: $overridden);
		foreach ($spans as [$spanStart, $spanEnd]) {
			$startAt = max($spanStart, $from->getTimestamp());
			$endAt   = min($spanEnd, $until->getTimestamp());
			if ($endAt > $startAt) {
				$blocks[] = new TimelineBlock(
					object: 'calendar/'.$uid,
					title: (string)($event['SUMMARY'][0] ?? ''),
					app: 'calendar',
					start: $startAt,
					end: $endAt,
				);
			}
		}

		return $blocks;
	}//end appointment()

	/**
	 * Whether the caller takes part: the appointment has no attendees, the caller organised it, or accepted it.
	 *
	 * @param array<string, mixed> $event The event.
	 * @param string               $email The caller's e-mail address, lower case.
	 *
	 * @return bool
	 */
	private function attends(array $event, string $email): bool {
		$attendees = ($event['ATTENDEE'] ?? []);
		if (is_array($attendees) === false || $attendees === []) {
			return true;
		}

		if ($email !== '' && $this->address(value: ($event['ORGANIZER'][0] ?? '')) === $email) {
			return true;
		}

		foreach ($attendees as $attendee) {
			if (is_array($attendee) === true
				&& $email !== ''
				&& $this->address(value: ($attendee[0] ?? '')) === $email
				&& strtoupper($this->parameter(property: $attendee, name: 'PARTSTAT')) === 'ACCEPTED'
			) {
				return true;
			}
		}

		return false;
	}//end attends()

	/**
	 * An organiser or attendee value as a lower-case address without "mailto:".
	 *
	 * @param mixed $value The value, for example "mailto:Alice@example.com".
	 *
	 * @return string
	 */
	private function address(mixed $value): string {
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
	private function parameter(mixed $property, string $name): string {
		$parameters = (is_array($property) === true ? ($property[1] ?? []) : []);
		$value      = (is_array($parameters) === true ? ($parameters[$name] ?? '') : '');
		return (is_scalar($value) === true || $value instanceof \Stringable) ? (string)$value : '';
	}//end parameter()
}//end class
