<?php

/**
 * Humaniq UserDay
 *
 * One user on one day: the key the close-day rows, discards and bookings share.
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-only-the-callers-own-day-req-dtl-cd-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

use DateTimeImmutable;

/**
 * A user and a day.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-only-the-callers-own-day-req-dtl-cd-004
 */
final class UserDay {

	/**
	 * The day as YYYY-MM-DD.
	 *
	 * @var string
	 */
	public readonly string $date;

	/**
	 * Constructor.
	 *
	 * @param string            $uid The user.
	 * @param DateTimeImmutable $at  A moment of the day, in the user's zone.
	 */
	public function __construct(
		public readonly string $uid,
		public readonly DateTimeImmutable $at,
	) {
		$this->date = $at->format('Y-m-d');
	}//end __construct()
}//end class
