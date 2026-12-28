<?php

/**
 * Timesheet Placement
 *
 * Decides which month and parent a time entry belongs in, read in the
 * instance time zone.
 *
 * @category Service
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
 * @spec openspec/specs/time-entry-capture/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Listener;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Local day and parent-fit decisions for a time entry.
 *
 * @spec openspec/specs/time-entry-capture/spec.md
 */
final class TimesheetPlacement {

	/**
	 * Whether the stored parent still belongs to the write's employee and month.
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
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-Entries-of-a-submitted-or-approved-timesheet-are-immutable-(REQ-TEC-005)
	 */
	public static function fits(?array $parent, string $employeeId, string $period): bool {
		if ($parent === null) {
			return true;
		}

		$parentEmployee = trim((string)($parent['employeeId'] ?? ''));
		$parentPeriod = trim((string)($parent['period'] ?? ''));

		return ($parentEmployee === '' || $parentEmployee === $employeeId) && ($parentPeriod === '' || $parentPeriod === $period);
	}//end fits()

	/**
	 * Format a timestamp in a time zone.
	 *
	 * @param DateTimeZone $zone      The zone to read the timestamp in.
	 * @param int          $timestamp The unix timestamp.
	 * @param string       $format    The date format.
	 *
	 * @return string The formatted local date or month.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#Requirement:-humaniq-captures-time-entries-under-a-submit→approve-lifecycle-(REQ-TEC-001)
	 */
	public static function localFormat(DateTimeZone $zone, int $timestamp, string $format): string {
		return (new DateTimeImmutable('@'.$timestamp))->setTimezone($zone)->format($format);
	}//end localFormat()

}//end class
