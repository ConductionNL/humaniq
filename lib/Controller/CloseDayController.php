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

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\DayTimeline\CloseDayBooking;
use OCA\Humaniq\Service\DayTimeline\CloseDayService;
use OCA\Humaniq\Service\DayTimeline\DayParameter;
use OCA\Humaniq\Service\DayTimeline\DayTimelineOffException;
use OCA\Humaniq\Service\DayTimeline\UserDay;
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
 * The caller's close-day rows, discards and bookings.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-only-the-callers-own-day-req-dtl-cd-004
 */
class CloseDayController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest        $request  The request.
	 * @param CloseDayService $closeDay The caller's rows, discards and bookings.
	 * @param IUserSession    $session  The signed-in caller.
	 * @param IDateTimeZone   $timeZone The caller's time zone, for today.
	 * @param LoggerInterface $logger   Logs a failed read or booking.
	 */
	public function __construct(
		IRequest $request,
		private readonly CloseDayService $closeDay,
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
		$rows = $this->callerRows(date: $date);
		if ($rows instanceof JSONResponse) {
			return $rows;
		}

		return new JSONResponse($rows[1]);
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
		$day = $this->userDay(date: $date);
		if ($day instanceof JSONResponse) {
			return $day;
		}

		$object = trim($object);
		if ($object === '') {
			return new JSONResponse(['error' => 'Name the row to discard.'], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['date' => $day->date, 'discarded' => $this->closeDay->discard(day: $day, object: $object)]);
	}//end discard()

	/**
	 * `POST /api/my-day/close/answer` — the decision-list answer on one row: `book` or `discard`.
	 *
	 * Reads `date`, `object`, `answer`, `minutes` and `activityCode` from the request. `book`
	 * books one TimeEntry on the row's object through the hours store, so the hours leaf's
	 * listeners stamp and validate it, for the given minutes or the proposed remainder.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	#[NoAdminRequired]
	public function answer(): JSONResponse {
		$answer = $this->param(name: 'answer');
		if ($answer === 'discard') {
			return $this->discard(date: $this->param(name: 'date'), object: $this->param(name: 'object'));
		}

		if ($answer !== 'book') {
			return new JSONResponse(['error' => 'Answer book or discard.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->bookAnswer();
	}//end answer()

	/**
	 * Book the row the request names, for the minutes it gives or the proposed remainder.
	 *
	 * @return JSONResponse
	 */
	private function bookAnswer(): JSONResponse {
		$rows = $this->callerRows(date: $this->param(name: 'date'));
		if ($rows instanceof JSONResponse) {
			return $rows;
		}

		$row = self::rowOf(rows: $rows[1]['rows'], object: $this->param(name: 'object'));
		if ($row === null) {
			return new JSONResponse(['error' => 'This row is not in your day.'], Http::STATUS_NOT_FOUND);
		}

		$minutes = self::minutesToBook(given: $this->param(name: 'minutes'), proposed: (int)$row['proposedMinutes']);
		if ($minutes === null) {
			return new JSONResponse(['error' => 'Give the minutes as a whole number from 1 to 1440.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->book(booking: new CloseDayBooking(row: $row, day: $rows[0], minutes: $minutes, activityCode: $this->param(name: 'activityCode')));
	}//end bookAnswer()

	/**
	 * The caller's day and rows, or the error response when either cannot be had.
	 *
	 * @param string $date The day as YYYY-MM-DD; empty for today.
	 *
	 * @return array{0: UserDay, 1: array{date: string, rows: list<array<string, mixed>>, proposedMinutes: int, bookedMinutes: int}}|JSONResponse
	 */
	private function callerRows(string $date): array|JSONResponse {
		$day = $this->userDay(date: $date);
		if ($day instanceof JSONResponse) {
			return $day;
		}

		try {
			return [$day, $this->closeDay->rowsFor(day: $day)];
		} catch (DayTimelineOffException $exception) {
			return new JSONResponse(['error' => $exception->getMessage(), 'reason' => 'switched_off'], Http::STATUS_FORBIDDEN);
		} catch (Throwable $e) {
			$this->logger->error('CloseDayController: the booked hours of a day could not be read.', ['exceptionClass' => $e::class]);
			return new JSONResponse(['error' => 'Your booked hours could not be read.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end callerRows()

	/**
	 * The signed-in caller on the day asked for, or 401 without a caller and 400 for a malformed day.
	 *
	 * @param string $date The day as YYYY-MM-DD; empty for today.
	 *
	 * @return UserDay|JSONResponse
	 */
	private function userDay(string $date): UserDay|JSONResponse {
		$uid = (string)$this->session->getUser()?->getUID();
		if ($uid === '') {
			return new JSONResponse(['error' => 'Sign in to close your day.'], Http::STATUS_UNAUTHORIZED);
		}

		$at = DayParameter::parse(date: $date, zone: $this->timeZone->getTimeZone());
		if ($at === null) {
			return new JSONResponse(['error' => 'Give the date as YYYY-MM-DD.'], Http::STATUS_BAD_REQUEST);
		}

		return new UserDay(uid: $uid, at: $at);
	}//end userDay()

	/**
	 * A request parameter as trimmed text, empty when absent.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string
	 */
	private function param(string $name): string {
		$value = $this->request->getParam($name, '');

		return is_scalar($value) === true ? trim((string)$value) : '';
	}//end param()

	/**
	 * The row of the object, or null when the caller's day has none.
	 *
	 * @param list<array<string, mixed>> $rows   The caller's rows.
	 * @param string                     $object The object's key.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function rowOf(array $rows, string $object): ?array {
		foreach ($rows as $row) {
			if ($object !== '' && $row['object'] === $object) {
				return $row;
			}
		}

		return null;
	}//end rowOf()

	/**
	 * The minutes to book: the given whole number, or the proposed remainder when none is given; null when invalid.
	 *
	 * @param string $given    The minutes from the request.
	 * @param int    $proposed The row's proposed remainder.
	 *
	 * @return int|null
	 */
	private static function minutesToBook(string $given, int $proposed): ?int {
		$minutes = ($given === '') ? $proposed : self::wholeMinutes(given: $given);

		return ($minutes >= 1 && $minutes <= 1440) ? $minutes : null;
	}//end minutesToBook()

	/**
	 * Typed minutes as a number, 0 when they are not a whole number of at most four digits.
	 *
	 * @param string $given The minutes from the request.
	 *
	 * @return int
	 */
	private static function wholeMinutes(string $given): int {
		return (preg_match('/^\d{1,4}$/', $given) === 1) ? (int)$given : 0;
	}//end wholeMinutes()

	/**
	 * Book a confirmed row and answer 201, 422 with the hours leaf's reason, or 500.
	 *
	 * @param CloseDayBooking $booking The row, the minutes and the activity.
	 *
	 * @return JSONResponse
	 */
	private function book(CloseDayBooking $booking): JSONResponse {
		try {
			$refusal = $this->closeDay->book(booking: $booking);
		} catch (Throwable $e) {
			$this->logger->error('CloseDayController: a confirmed row could not be booked.', ['exceptionClass' => $e::class]);
			return new JSONResponse(['error' => 'Your hours could not be booked.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($refusal !== null) {
			return new JSONResponse(['error' => $refusal], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse(['object' => $booking->row['object'], 'bookedMinutes' => $booking->minutes], Http::STATUS_CREATED);
	}//end book()
}//end class
