<?php

/**
 * Humaniq CloseDayService
 *
 * Reads the caller's close-day rows (timeline, booked entries, discards) and
 * books a confirmed row as one TimeEntry through the hours store, so the hours
 * leaf's listeners stamp and validate it like any other booking.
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

use DateTimeImmutable;
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Service\HoursRegisterGateway;

/**
 * The close-day rows of one user and the booking of a confirmed row.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
 */
class CloseDayService {

	/**
	 * Constructor.
	 *
	 * @param DayTimelineService   $timelines The user's day timeline.
	 * @param CloseDayProposal     $proposal  Turns the timeline into rows.
	 * @param CloseDayDiscards     $discards  The rows the user discarded.
	 * @param HoursRegisterGateway $gateway   Reads and writes the time entries.
	 */
	public function __construct(
		private readonly DayTimelineService $timelines,
		private readonly CloseDayProposal $proposal,
		private readonly CloseDayDiscards $discards,
		private readonly HoursRegisterGateway $gateway,
	) {

	}//end __construct()

	/**
	 * The user's close-day rows of the day.
	 *
	 * @param string            $uid The user.
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return array{date: string, rows: list<array<string, mixed>>, proposedMinutes: int, bookedMinutes: int}
	 *
	 * @throws DayTimelineOffException When the day timeline is switched off.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
	 */
	public function rowsFor(string $uid, DateTimeImmutable $day): array {
		$timeline = $this->timelines->forCaller(userId: $uid, day: $day);
		$booked   = $this->gateway->findFiltered('TimeEntry', ['userId' => $uid, 'date' => $timeline->date]);

		return $this->proposal->rows(timeline: $timeline, booked: $booked, discarded: $this->discards->forDay(userId: $uid, date: $timeline->date));
	}//end rowsFor()

	/**
	 * Hide one row for the user on the day.
	 *
	 * @param string $uid    The user.
	 * @param string $date   The day, as YYYY-MM-DD.
	 * @param string $object The row's object key.
	 *
	 * @return list<string> The objects discarded on the day afterwards.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function discard(string $uid, string $date, string $object): array {
		return $this->discards->discard(userId: $uid, date: $date, object: $object);
	}//end discard()

	/**
	 * Book the row's minutes as one TimeEntry, from the row's first block, keyed to its object.
	 *
	 * @param array<string, mixed> $row          The row, as rowsFor() gives it.
	 * @param DateTimeImmutable    $day          The day, for a row without blocks.
	 * @param int                  $minutes      The minutes to book.
	 * @param string               $activityCode The activity, empty for none.
	 *
	 * @return string|null Null when booked; the hours leaf's reason when it refused.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function book(array $row, DateTimeImmutable $day, int $minutes, string $activityCode): ?string {
		$start   = (int)($row['blocks'][0]['start'] ?? $day->setTime(9, 0)->getTimestamp());
		$payload = [
			'startedAt'    => gmdate('c', $start),
			'endedAt'      => gmdate('c', $start + $minutes * 60),
			'breakMinutes' => 0,
			'description'  => (string)$row['title'],
			'sourceRef'    => (string)$row['object'],
		];
		if ($activityCode !== '') {
			$payload['activityCode'] = $activityCode;
		}

		try {
			$this->gateway->save($payload, 'TimeEntry');
		} catch (HoursWriteRefusedException $refused) {
			return $refused->getMessage();
		}

		return null;
	}//end book()
}//end class
