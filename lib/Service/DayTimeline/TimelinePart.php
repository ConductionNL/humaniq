<?php

/**
 * Humaniq TimelinePart
 *
 * What one source contributes to a day timeline: events on objects, and
 * appointments that are blocks by themselves.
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

/**
 * Events and ready-made blocks from one source, or gathered from all of them.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */
final class TimelinePart {

	/**
	 * Constructor.
	 *
	 * @param list<TimelineEvent> $events       Moments the caller touched an object.
	 * @param list<TimelineBlock> $appointments Appointments, each a block from its start to its end.
	 * @param list<string>        $missing      Names of sources that could not be read (only when gathered).
	 */
	public function __construct(
		public readonly array $events=[],
		public readonly array $appointments=[],
		public readonly array $missing=[],
	) {

	}//end __construct()
}//end class
