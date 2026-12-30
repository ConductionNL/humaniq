<?php

/**
 * Humaniq CloseDayController
 *
 * The close-day page's two endpoints: the caller's rows of a day, and
 * discarding one of them. Both resolve the caller from the session and take no
 * user parameter, so nobody reads or changes another person's day.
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-only-the-callers-own-day-req-dtl-cd-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use DateTimeImmutable;
use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\DayTimeline\CloseDayDiscards;
use OCA\Humaniq\Service\DayTimeline\CloseDayProposal;
use OCA\Humaniq\Service\DayTimeline\DayTimelineOffException;
use OCA\Humaniq\Service\DayTimeline\DayTimelineService;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDateTimeZone;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The caller's close-day rows and discards.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-only-the-callers-own-day-req-dtl-cd-004
 */
class CloseDayController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request   The request.
	 * @param DayTimelineService   $timelines The caller's day timeline.
	 * @param CloseDayProposal     $proposal  Turns the timeline into rows.
	 * @param CloseDayDiscards     $discards  The rows the caller discarded.
	 * @param HoursRegisterGateway $gateway   The caller's booked time entries.
	 * @param IUserSession         $session   The signed-in caller.
	 * @param IDateTimeZone        $timeZone  The caller's time zone, for today.
	 * @param LoggerInterface      $logger    Logs a failed read.
	 */
	public function __construct(
		IRequest $request,
		private readonly DayTimelineService $timelines,
		private readonly CloseDayProposal $proposal,
		private readonly CloseDayDiscards $discards,
		private readonly HoursRegisterGateway $gateway,
		private readonly IUserSession $session,
		private readonly IDateTimeZone $timeZone,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `GET /api/my-day/close` — the caller's rows of the day: proposed less booked, without discarded.
	 *
	 * @param string $date The day as YYYY-MM-DD; empty for today.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-the-days-proposal-per-object-req-dtl-cd-001
	 */
	#[NoAdminRequired]
	public function rows(string $date=''): JSONResponse {
		$uid = $this->callerUid();
		$day = $this->day(date: $date);
		if ($uid === '' || $day === null) {
			return $this->refusal(uid: $uid);
		}

		try {
			$timeline = $this->timelines->forCaller(userId: $uid, day: $day);
		} catch (DayTimelineOffException $exception) {
			return new JSONResponse(['error' => $exception->getMessage(), 'reason' => 'switched_off'], Http::STATUS_FORBIDDEN);
		}

		try {
			$booked = $this->gateway->findFiltered('TimeEntry', ['userId' => $uid, 'date' => $timeline->date]);
		} catch (Throwable $exception) {
			$this->logger->error('CloseDayController: the booked hours of a day could not be read.', ['exceptionClass' => $exception::class]);
			return new JSONResponse(['error' => 'Your booked hours could not be read.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		$discarded = $this->discards->of(userId: $uid, date: $timeline->date);

		return new JSONResponse($this->proposal->rows(timeline: $timeline, booked: $booked, discarded: $discarded));
	}//end rows()

	/**
	 * `POST /api/my-day/close/discard` — hide one object's row for the caller on the day. Books nothing.
	 *
	 * @param string $date   The day as YYYY-MM-DD; empty for today.
	 * @param string $object The object's key, as the rows give it.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	#[NoAdminRequired]
	public function discard(string $date='', string $object=''): JSONResponse {
		$uid = $this->callerUid();
		$day = $this->day(date: $date);
		if ($uid === '' || $day === null) {
			return $this->refusal(uid: $uid);
		}

		$object = trim($object);
		if ($object === '') {
			return new JSONResponse(['error' => 'Name the row to discard.'], Http::STATUS_BAD_REQUEST);
		}

		$date = $day->format('Y-m-d');

		return new JSONResponse(['date' => $date, 'discarded' => $this->discards->discard(userId: $uid, date: $date, object: $object)]);
	}//end discard()

	/**
	 * The signed-in caller's uid, or an empty string for none.
	 *
	 * @return string
	 */
	private function callerUid(): string {
		return (string)$this->session->getUser()?->getUID();
	}//end callerUid()

	/**
	 * The answer to a request without a caller or with a malformed day.
	 *
	 * @param string $uid The caller's uid, empty for none.
	 *
	 * @return JSONResponse
	 */
	private function refusal(string $uid): JSONResponse {
		if ($uid === '') {
			return new JSONResponse(['error' => 'Sign in to close your day.'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(['error' => 'Give the date as YYYY-MM-DD.'], Http::STATUS_BAD_REQUEST);
	}//end refusal()

	/**
	 * The day asked for, at noon in the caller's zone, today when empty, or null when malformed.
	 *
	 * @param string $date The day from the request.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function day(string $date): ?DateTimeImmutable {
		$zone = $this->timeZone->getTimeZone();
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
	}//end day()
}//end class
