<?php

/**
 * Humaniq TimeEntryPlacement
 *
 * Decides where a TimeEntry belongs: the day it is booked on, read in the
 * instance time zone, and whether a timesheet still belongs to the entry's
 * employee and month.
 *
 * @category Listener
 * @package  OCA\Humaniq\Listener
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
 * @spec openspec/changes/time-entry-follows-employee-and-month/specs/time-entry-capture/spec.md#Requirement:-A-time-entry-SHALL-follow-its-employee-and-month-to-the-right-timesheet-(REQ-TEC-020)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Humaniq\Service\RecordStoreInterface;

/**
 * The day and the timesheet a TimeEntry write belongs to.
 *
 * @spec openspec/changes/time-entry-follows-employee-and-month/specs/time-entry-capture/spec.md#Requirement:-A-time-entry-SHALL-follow-its-employee-and-month-to-the-right-timesheet-(REQ-TEC-020)
 */
final class TimeEntryPlacement {

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $store Reads the stored parent timesheet.
	 */
	public function __construct(
		private readonly RecordStoreInterface $store,
	) {

	}//end __construct()

	/**
	 * The parent a write keeps, or '' when it must be found for its employee
	 * and month.
	 *
	 * A named parent other than the stored one is an explicit move. A parent
	 * the write merely carries over from the stored entry is not a choice: the
	 * stored parent is kept only while it fits the write's employee and month.
	 *
	 * @param string $named          The parent the write names, trimmed, or ''.
	 * @param string $storedParentId The stored parent, or ''.
	 * @param string $employeeId     The employee the write resolves to.
	 * @param string $period         The month the write books into, `YYYY-MM`.
	 *
	 * @return string The parent to book into, or ''.
	 *
	 * @spec openspec/changes/time-entry-follows-employee-and-month/specs/time-entry-capture/spec.md#Requirement:-A-time-entry-SHALL-follow-its-employee-and-month-to-the-right-timesheet-(REQ-TEC-020)
	 */
	public function parentFor(string $named, string $storedParentId, string $employeeId, string $period): string {
		if ($named !== '' && $named !== $storedParentId) {
			return $named;
		}

		if ($storedParentId !== '' && $this->fits(parent: $this->store->findObjectData($storedParentId, 'Timesheet'), employeeId: $employeeId, period: $period) === true) {
			return $storedParentId;
		}

		return '';
	}//end parentFor()

	/**
	 * The booking's day, `YYYY-MM-DD`.
	 *
	 * A clocked entry's day is its start read in the instance time zone. A
	 * booking without start and end keeps the date it was booked on: the
	 * deriver parsed that date in PHP's default zone, so it is formatted back
	 * in the same zone and never shifts by the instance offset.
	 *
	 * @param TimeEntryWrite $write    The write, its start resolved.
	 * @param DateTimeZone   $timeZone The instance time zone.
	 *
	 * @return string The local day.
	 *
	 * @spec openspec/changes/time-entry-follows-employee-and-month/specs/time-entry-capture/spec.md#Requirement:-A-time-entry-SHALL-follow-its-employee-and-month-to-the-right-timesheet-(REQ-TEC-020)
	 */
	public function day(TimeEntryWrite $write, DateTimeZone $timeZone): string {
		$rawStart = (string)($write->incoming['startedAt'] ?? ($write->stored['startedAt'] ?? ''));
		$rawEnd = (string)($write->incoming['endedAt'] ?? ($write->stored['endedAt'] ?? ''));
		if ($rawStart === '' && $rawEnd === '') {
			return date('Y-m-d', $write->startedAt);
		}

		return (new DateTimeImmutable('@'.$write->startedAt))->setTimezone($timeZone)->format('Y-m-d');
	}//end day()

	/**
	 * Whether a stored parent still belongs to the write's employee and month.
	 *
	 * A parent that cannot be read, or that does not record an employee or a
	 * period, is kept: a dangling reference is a data problem, not a move.
	 *
	 * @param array<string, mixed>|null $parent     The stored parent's data, or null.
	 * @param string                    $employeeId The employee the write resolves to.
	 * @param string                    $period     The month the write books into, `YYYY-MM`.
	 *
	 * @return bool True when the entry may stay in its stored parent.
	 *
	 * @spec openspec/changes/time-entry-follows-employee-and-month/specs/time-entry-capture/spec.md#Requirement:-A-time-entry-SHALL-follow-its-employee-and-month-to-the-right-timesheet-(REQ-TEC-020)
	 */
	public function fits(?array $parent, string $employeeId, string $period): bool {
		if ($parent === null) {
			return true;
		}

		$parentEmployee = trim((string)($parent['employeeId'] ?? ''));
		$parentPeriod = trim((string)($parent['period'] ?? ''));

		return ($parentEmployee === '' || $parentEmployee === $employeeId) && ($parentPeriod === '' || $parentPeriod === $period);
	}//end fits()

}//end class
