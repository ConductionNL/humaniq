<?php

/**
 * Humaniq TimelineBlock
 *
 * A stretch of time spent on one object: from the first to the last event of a
 * run, or a calendar appointment from its start to its end.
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

/**
 * A stretch of time on one object.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
 */
final class TimelineBlock {

	/**
	 * Constructor.
	 *
	 * @param string $object The object's key.
	 * @param string $title  The object's title.
	 * @param string $app    The app the object belongs to.
	 * @param int    $start  The start, as a Unix timestamp in seconds.
	 * @param int    $end    The end, as a Unix timestamp in seconds; never before the start.
	 */
	public function __construct(
		public readonly string $object,
		public readonly string $title,
		public readonly string $app,
		public readonly int $start,
		public readonly int $end,
	) {

	}//end __construct()
}//end class
