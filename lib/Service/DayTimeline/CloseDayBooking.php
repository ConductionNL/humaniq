<?php

/**
 * Humaniq CloseDayBooking
 *
 * A confirmed close-day row with the minutes and activity to book, and the TimeEntry it becomes.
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

/**
 * A row to book and how.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
 */
final class CloseDayBooking {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $row          The row, as the close-day rows give it.
	 * @param UserDay              $day          The user and day, for a row without blocks.
	 * @param int                  $minutes      The minutes to book.
	 * @param string               $activityCode The activity, empty for none.
	 */
	public function __construct(
		public readonly array $row,
		public readonly UserDay $day,
		public readonly int $minutes,
		public readonly string $activityCode='',
	) {
	}//end __construct()

	/**
	 * The TimeEntry payload: from the row's first block for the minutes, keyed to a register object by `domainObjectType`/`domainObjectRef`.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	public function payload(): array {
		$start   = (int)($this->row['blocks'][0]['start'] ?? $this->day->at->setTime(9, 0)->getTimestamp());
		$payload = [
			'startedAt'    => gmdate('c', $start),
			'endedAt'      => gmdate('c', $start + $this->minutes * 60),
			'breakMinutes' => 0,
			'description'  => (string)$this->row['title'],
		];

		return $payload + $this->extras();
	}//end payload()

	/**
	 * The optional fields: the host object of a register row and the activity, each only when there is one.
	 *
	 * @return array<string, string>
	 */
	private function extras(): array {
		$extras = [];
		$host   = $this->host();
		if ($host !== null) {
			$extras['domainObjectType'] = $host['type'];
			$extras['domainObjectRef']  = $host['ref'];
		}

		if ($this->activityCode !== '') {
			$extras['activityCode'] = $this->activityCode;
		}

		return $extras;
	}//end extras()

	/**
	 * The host object of a register row: its `<register>:<schema>` literal and uuid.
	 *
	 * A file or calendar row has no such literal and no uuid, so it books without a host.
	 *
	 * @return array{type: string, ref: string}|null Null when the row is not a register object.
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-hours-already-booked-shall-not-be-proposed-twice-req-dtl-cd-002
	 */
	public function host(): ?array {
		$parts = explode('/', (string)$this->row['object']);
		if (count($parts) !== 3 || preg_match('/^[a-z0-9-]+$/', $parts[0]) !== 1 || preg_match('/^[a-zA-Z0-9-]+$/', $parts[1]) !== 1 || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $parts[2]) !== 1) {
			return null;
		}

		return ['type' => $parts[0].':'.$parts[1], 'ref' => $parts[2]];
	}//end host()
}//end class
