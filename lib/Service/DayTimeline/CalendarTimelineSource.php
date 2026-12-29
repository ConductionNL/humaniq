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
	 * @param TimelineDay $day The caller and the day.
	 *
	 * @return TimelinePart
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
	 */
	#[Override]
	public function read(TimelineDay $day): TimelinePart {
		$query = $this->calendars->newQuery('principals/users/'.$day->userId);
		$query->setTimerangeStart($day->from);
		$query->setTimerangeEnd($day->until);

		$email        = strtolower((string)$this->users->get($day->userId)?->getEMailAddress());
		$appointments = [];
		foreach ($this->calendars->searchForPrincipal($query) as $result) {
			foreach ($this->attended(result: $result, email: $email) as $appointment) {
				array_push($appointments, ...$this->blocks(appointment: $appointment, day: $day));
			}
		}

		return new TimelinePart(appointments: $appointments);
	}//end read()

	/**
	 * The events of one search result that the caller attends and that are timed and not cancelled.
	 *
	 * @param array<string, mixed> $result The search result: the calendar object's uid and its events.
	 * @param string               $email  The caller's e-mail address, lower case.
	 *
	 * @return list<AppointmentEvent>
	 */
	private function attended(array $result, string $email): array {
		$objects      = ($result['objects'] ?? []);
		$overridden   = $this->overridden(objects: $objects);
		$appointments = [];
		foreach ((is_array($objects) === true ? $objects : []) as $event) {
			$appointment = new AppointmentEvent(event: (is_array($event) === true ? $event : []), uid: (string)($result['uid'] ?? ''), overridden: $overridden);
			if ($this->counts(appointment: $appointment, email: $email) === true) {
				$appointments[] = $appointment;
			}
		}

		return $appointments;
	}//end attended()

	/**
	 * Whether an appointment counts: it is timed, not cancelled, and the caller takes part.
	 *
	 * @param AppointmentEvent $appointment The appointment.
	 * @param string           $email       The caller's e-mail address, lower case.
	 *
	 * @return bool
	 */
	private function counts(AppointmentEvent $appointment, string $email): bool {
		return $appointment->isTimed() === true
			&& $appointment->isCancelled() === false
			&& $appointment->attendedBy(email: $email) === true;
	}//end counts()

	/**
	 * The blocks one appointment makes on the day: one per occurrence that falls on it.
	 *
	 * @param AppointmentEvent $appointment The appointment.
	 * @param TimelineDay      $day         The day.
	 *
	 * @return list<TimelineBlock>
	 */
	private function blocks(AppointmentEvent $appointment, TimelineDay $day): array {
		$blocks = [];
		foreach ($this->occurrences->spans(appointment: $appointment, day: $day) as $span) {
			$block = $appointment->blockWithin(span: $span, day: $day);
			if ($block !== null) {
				$blocks[] = $block;
			}
		}

		return $blocks;
	}//end blocks()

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
}//end class
