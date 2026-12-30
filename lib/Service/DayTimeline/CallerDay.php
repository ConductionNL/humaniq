<?php

/**
 * Humaniq CallerDay
 *
 * The signed-in caller, and the caller on the day a request asks for.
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

use OCP\IDateTimeZone;
use OCP\IUserSession;

/**
 * Resolves the caller from the session and the day from a request parameter.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-only-the-callers-own-day-req-dtl-cd-004
 */
class CallerDay {

	/**
	 * Constructor.
	 *
	 * @param IUserSession  $session  The signed-in caller.
	 * @param IDateTimeZone $timeZone The caller's time zone, for today.
	 */
	public function __construct(
		private readonly IUserSession $session,
		private readonly IDateTimeZone $timeZone,
	) {
	}//end __construct()

	/**
	 * The signed-in caller's uid, empty for none.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-only-the-callers-own-day-req-dtl-cd-004
	 */
	public function uid(): string {
		return (string)$this->session->getUser()?->getUID();
	}//end uid()

	/**
	 * The caller on the day asked for, or null without a caller or for a malformed day.
	 *
	 * @param string $date The day as YYYY-MM-DD; empty for today.
	 *
	 * @return UserDay|null
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-only-the-callers-own-day-req-dtl-cd-004
	 */
	public function dayOf(string $date): ?UserDay {
		$uid = $this->uid();
		$at  = (new DayParameter())->parse(date: $date, zone: $this->timeZone->getTimeZone());
		if ($uid === '' || $at === null) {
			return null;
		}

		return new UserDay(uid: $uid, at: $at);
	}//end dayOf()
}//end class
