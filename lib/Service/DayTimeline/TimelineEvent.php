<?php

/**
 * Humaniq TimelineEvent
 *
 * One thing the caller touched at one moment: an object read or written in
 * OpenRegister, a file changed in Files, or a commit.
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
 * A moment at which the caller touched one object.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-hours-shall-be-proposed-from-blocks-of-touched-objects-req-dtl-001
 */
final class TimelineEvent {

	/**
	 * Constructor.
	 *
	 * @param int    $at     When it happened, as a Unix timestamp in seconds.
	 * @param string $object The object's key: register, schema and uuid, a file id, or a calendar event.
	 * @param string $title  The object's title, for the person reading the timeline.
	 * @param string $app    The app the object belongs to.
	 */
	public function __construct(
		public readonly int $at,
		public readonly string $object,
		public readonly string $title,
		public readonly string $app,
	) {

	}//end __construct()
}//end class
