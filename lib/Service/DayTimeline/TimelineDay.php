<?php

/**
 * Humaniq TimelineDay
 *
 * The caller and the day a timeline is read for: whose events, and the
 * stretch [from, until) of that day.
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

/**
 * The caller and the day a timeline is read for.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class TimelineDay {

	/**
	 * Constructor.
	 *
	 * @param string            $userId The caller's own user id.
	 * @param DateTimeImmutable $from   Start of the day.
	 * @param DateTimeImmutable $until  End of the day.
	 */
	public function __construct(
		public readonly string $userId,
		public readonly DateTimeImmutable $from,
		public readonly DateTimeImmutable $until,
	) {

	}//end __construct()
}//end class
