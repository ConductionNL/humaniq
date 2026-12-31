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

use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Service\HandoffLock;
use OCA\Humaniq\Service\HoursRegisterGateway;
use Throwable;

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
	 * @param HandoffLock|null     $lock      Serialises the bookings of one register row; none books without it.
	 */
	public function __construct(
		private readonly DayTimelineService $timelines,
		private readonly CloseDayProposal $proposal,
		private readonly CloseDayDiscards $discards,
		private readonly HoursRegisterGateway $gateway,
		private readonly ?HandoffLock $lock=null,
	) {

	}//end __construct()

	/**
	 * The user's close-day rows of the day.
	 *
	 * @param UserDay $day The user and day.
	 *
	 * @return array{date: string, rows: list<array<string, mixed>>, proposedMinutes: int, bookedMinutes: int}
	 *
	 * @throws DayTimelineOffException When the day timeline is switched off.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
	 */
	public function rowsFor(UserDay $day): array {
		$timeline = $this->timelines->forCaller(userId: $day->uid, day: $day->at);
		$booked   = $this->gateway->findFiltered('TimeEntry', ['userId' => $day->uid, 'date' => $timeline->date]);

		return $this->proposal->rows(timeline: $timeline, ledger: new DayLedger(booked: $booked, discarded: $this->discards->forDay(day: $day)));
	}//end rowsFor()

	/**
	 * Hide one row for the user on the day.
	 *
	 * @param UserDay $day    The user and day.
	 * @param string  $object The row's object key.
	 *
	 * @return list<string> The objects discarded on the day afterwards.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function discard(UserDay $day, string $object): array {
		return $this->discards->discard(day: $day, object: $object);
	}//end discard()

	/**
	 * Book a confirmed row as one TimeEntry through the hours store.
	 *
	 * @param CloseDayBooking $booking The row, the minutes and the activity.
	 *
	 * @return string|null Null when booked; the hours leaf's reason when it refused.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function book(CloseDayBooking $booking): ?string {
		$host = $booking->host();
		if ($this->lock === null || $host === null) {
			return $this->bookRow(booking: $booking);
		}

		$locked = $this->lock->holding(key: 'closeday/'.$booking->day->uid.'/'.$host['ref'], work: fn (): array => ['refusal' => $this->bookRow(booking: $booking)]);
		if ($locked === null) {
			return 'This row is being booked. Try again in a moment.';
		}

		return $locked['refusal'];
	}//end book()

	/**
	 * Book one row, after checking a register row's minutes still fit what is left of it.
	 *
	 * @param CloseDayBooking $booking The row, the minutes and the activity.
	 *
	 * @return string|null Null when booked; the reason when it was refused.
	 */
	private function bookRow(CloseDayBooking $booking): ?string {
		$left = $this->minutesLeft(booking: $booking);
		if ($left !== null && $booking->minutes > $left) {
			return 'Only '.$left.' minutes of this row are left to book.';
		}

		return $this->save(booking: $booking);
	}//end bookRow()

	/**
	 * Save the booking as a TimeEntry, hiding a hostless row first and showing it again on failure.
	 *
	 * @param CloseDayBooking $booking The row, the minutes and the activity.
	 *
	 * @return string|null Null when booked; the hours leaf's reason when it refused.
	 */
	private function save(CloseDayBooking $booking): ?string {
		$hide = $this->hideIfHostless(booking: $booking);

		try {
			$this->gateway->save($booking->payload(), 'TimeEntry');
		} catch (HoursWriteRefusedException $refused) {
			$this->unhide(hide: $hide, booking: $booking);
			return $refused->getMessage();
		} catch (Throwable $failed) {
			$this->unhide(hide: $hide, booking: $booking);
			throw $failed;
		}

		return null;
	}//end save()

	/**
	 * The minutes still proposed for a register row, read again just before it is booked.
	 *
	 * A second answer on the row that arrived while the first was booking reads the first's entry here.
	 *
	 * @param CloseDayBooking $booking The booking about to be saved.
	 *
	 * @return int|null Null when the row has no host, no lock is held or the timeline is off, so nothing is checked.
	 */
	private function minutesLeft(CloseDayBooking $booking): ?int {
		if ($this->lock === null || $booking->host() === null) {
			return null;
		}

		try {
			$rows = $this->rowsFor(day: $booking->day)['rows'];
		} catch (DayTimelineOffException) {
			return null;
		}

		return $this->proposedFor(rows: $rows, object: (string)$booking->row['object']);
	}//end minutesLeft()

	/**
	 * The minutes proposed on the row of an object; none when the row is no longer proposed.
	 *
	 * @param list<array<string, mixed>> $rows   The close-day rows.
	 * @param string                     $object The row's object key.
	 *
	 * @return int The proposed minutes.
	 */
	private function proposedFor(array $rows, string $object): int {
		foreach ($rows as $row) {
			if ($row['object'] === $object) {
				return (int)$row['proposedMinutes'];
			}
		}

		return 0;
	}//end proposedFor()

	/**
	 * Hide a row without a host object before it is booked, and say whether it was hidden.
	 *
	 * Such a row cannot be subtracted later, so booking it hides it for the day. Hiding comes
	 * first: a failing preference write then books nothing, and a retry cannot book twice.
	 *
	 * @param CloseDayBooking $booking The booking about to be saved.
	 *
	 * @return bool Whether the row was hidden.
	 */
	private function hideIfHostless(CloseDayBooking $booking): bool {
		if ($booking->host() !== null) {
			return false;
		}

		$this->discards->discard(day: $booking->day, object: (string)$booking->row['object']);

		return true;
	}//end hideIfHostless()

	/**
	 * Show a row again after its booking failed, when booking it had hidden it.
	 *
	 * @param bool            $hide    Whether the booking hid the row.
	 * @param CloseDayBooking $booking The booking that failed.
	 *
	 * @return void
	 */
	private function unhide(bool $hide, CloseDayBooking $booking): void {
		if ($hide === true) {
			$this->discards->restore(day: $booking->day, object: (string)$booking->row['object']);
		}
	}//end unhide()
}//end class
