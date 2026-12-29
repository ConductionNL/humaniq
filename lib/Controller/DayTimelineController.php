<?php

/**
 * Day timeline controller
 *
 * `GET /api/my-day/timeline?date=YYYY-MM-DD`: the signed-in person's own
 * timeline for one day, with proposed minutes per object. Whose timeline is
 * always the caller, never a parameter, and there is no administrator path.
 *
 * @category Controller
 * @package  OCA\Humaniq\Controller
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-only-the-person-themself-shall-see-their-timeline-req-dtl-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use DateTimeImmutable;
use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\DayTimeline\DayTimelineOffException;
use OCA\Humaniq\Service\DayTimeline\DayTimelineService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDateTimeZone;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The caller's own day timeline.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-only-the-person-themself-shall-see-their-timeline-req-dtl-003
 */
class DayTimelineController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request     The request.
	 * @param DayTimelineService $timelines   Builds the caller's day.
	 * @param IUserSession       $userSession The caller.
	 * @param IDateTimeZone      $timeZone    The caller's time zone, in which the day is read.
	 */
	public function __construct(
		IRequest $request,
		private readonly DayTimelineService $timelines,
		private readonly IUserSession $userSession,
		private readonly IDateTimeZone $timeZone,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `GET /api/my-day/timeline`: the caller's timeline for one day, today when no date is given.
	 *
	 * @param string $date The day as YYYY-MM-DD; empty for today.
	 *
	 * @return JSONResponse 200 {date, events, blocks, proposed, missingSources}, 400 for a malformed date,
	 *                      401 when signed out, 403 while the day timeline is switched off.
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-only-the-person-themself-shall-see-their-timeline-req-dtl-003
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
	 */
	#[NoAdminRequired]
	public function timeline(string $date=''): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return new JSONResponse(['error' => 'Sign in to see your day.'], Http::STATUS_UNAUTHORIZED);
		}

		$day = $this->day(date: $date);
		if ($day === null) {
			return new JSONResponse(['error' => 'Give the date as YYYY-MM-DD.'], Http::STATUS_BAD_REQUEST);
		}

		try {
			return new JSONResponse($this->timelines->forCaller(userId: $uid, day: $day));
		} catch (DayTimelineOffException $exception) {
			return new JSONResponse(['error' => $exception->getMessage(), 'reason' => 'switched_off'], Http::STATUS_FORBIDDEN);
		}
	}//end timeline()

	/**
	 * The day asked for, at noon in the instance's time zone: now when no date is given, null for a malformed date.
	 *
	 * @param string $date The day as YYYY-MM-DD; empty for today.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function day(string $date): ?DateTimeImmutable {
		$zone = $this->timeZone->getTimeZone();
		if ($date === '') {
			return new DateTimeImmutable('now', $zone);
		}

		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1
			|| checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false
		) {
			return null;
		}

		return new DateTimeImmutable($date.' 12:00', $zone);
	}//end day()
}//end class
