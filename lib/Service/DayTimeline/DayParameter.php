<?php

/**
 * Humaniq DayParameter
 *
 * Reads the `date` request parameter of the caller-scoped day endpoints.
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
use DateTimeZone;

/**
 * A day from a request: now when empty, noon of a valid YYYY-MM-DD, null otherwise.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class DayParameter {

	/**
	 * The day asked for, at noon in the zone: now when no date is given, null for a malformed date.
	 *
	 * @param string       $date The day as YYYY-MM-DD; empty for today.
	 * @param DateTimeZone $zone The zone the day is read in.
	 *
	 * @return DateTimeImmutable|null
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
	 */
	public static function parse(string $date, DateTimeZone $zone): ?DateTimeImmutable {
		$date = trim($date);
		if ($date === '') {
			return new DateTimeImmutable('now', $zone);
		}

		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1
			|| checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false
		) {
			return null;
		}

		return new DateTimeImmutable($date.' 12:00', $zone);
	}//end parse()
}//end class
