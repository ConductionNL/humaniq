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
use OCA\Humaniq\Service\DayTimeline\CloseDayService;
use OCA\Humaniq\Service\DayTimeline\DayTimelineOffException;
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
		$uid = $this->callerUid();
		$day = $this->day(date: $date);
		if ($uid === '' || $day === null) {
			return $this->refusal(uid: $uid);
		}

		$proposal = $this->proposalOf(uid: $uid, day: $day);
		if ($proposal instanceof JSONResponse) {
			return $proposal;
		}

		return new JSONResponse($proposal);
	}//end rows()

	/**
	 * `POST /api/my-day/close/answer` — the decision-list answer on one row: `book` or `discard`.
	 *
	 * `book` books one TimeEntry on the row's object through the hours store, so the
	 * hours leaf's listeners stamp and validate it; it starts at the row's first block
	 * and lasts the given minutes, or the proposed remainder when none are given.
	 * `discard` hides the row for the day and books nothing.
	 *
	 * @param string $date         The day as YYYY-MM-DD; empty for today.
	 * @param string $object       The row's object key.
	 * @param string $answer       `book` or `discard`.
	 * @param string $minutes      The minutes to book; empty for the proposed remainder.
	 * @param string $activityCode The activity, empty for none.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
	 */
	#[NoAdminRequired]
	public function answer(string $date='', string $object='', string $answer='', string $minutes='', string $activityCode=''): JSONResponse {
		if ($answer === 'discard') {
			return $this->discard(date: $date, object: $object);
		}

		if ($answer !== 'book') {
			return new JSONResponse(['error' => 'Answer book or discard.'], Http::STATUS_BAD_REQUEST);
		}

		$uid = $this->callerUid();
		$day = $this->day(date: $date);
		if ($uid === '' || $day === null) {
			return $this->refusal(uid: $uid);
		}

		$proposal = $this->proposalOf(uid: $uid, day: $day);
		if ($proposal instanceof JSONResponse) {
			return $proposal;
		}

		$row = (array_values(array_filter($proposal['rows'], static fn (array $row): bool => $row['object'] === trim($object)))[0] ?? null);
		if ($row === null) {
			return new JSONResponse(['error' => 'This row is not in your day.'], Http::STATUS_NOT_FOUND);
		}

		$booked = $this->minutesToBook(given: $minutes, proposed: (int)$row['proposedMinutes']);
		if ($booked === null) {
			return new JSONResponse(['error' => 'Give the minutes as a whole number from 1 to 1440.'], Http::STATUS_BAD_REQUEST);
		}

		return $this->book(row: $row, day: $day, minutes: $booked, activityCode: trim($activityCode));
	}//end answer()

	/**
	 * The caller's close-day rows of the day, or the error response when they cannot be read.
	 *
	 * @param string            $uid The caller.
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return array{date: string, rows: list<array<string, mixed>>, proposedMinutes: int, bookedMinutes: int}|JSONResponse
	 */
	private function proposalOf(string $uid, DateTimeImmutable $day): array|JSONResponse {
		try {
			return $this->closeDay->rowsFor(uid: $uid, day: $day);
		} catch (DayTimelineOffException $exception) {
			return new JSONResponse(['error' => $exception->getMessage(), 'reason' => 'switched_off'], Http::STATUS_FORBIDDEN);
		} catch (Throwable $exception) {
			$this->logger->error('CloseDayController: the booked hours of a day could not be read.', ['exceptionClass' => $exception::class]);
			return new JSONResponse(['error' => 'Your booked hours could not be read.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end proposalOf()

	/**
	 * The minutes to book: the given whole number, or the proposed remainder when none is given; null when invalid.
	 *
	 * @param string $given    The minutes from the request.
	 * @param int    $proposed The row's proposed remainder.
	 *
	 * @return int|null
	 */
	private function minutesToBook(string $given, int $proposed): ?int {
		$given   = trim($given);
		$minutes = $proposed;
		if ($given !== '') {
			$minutes = (preg_match('/^\d{1,4}$/', $given) === 1) ? (int)$given : 0;
		}

		if ($minutes < 1 || $minutes > 1440) {
			return null;
		}

		return $minutes;
	}//end minutesToBook()

	/**
	 * Book the row's minutes for the caller and answer 201, 422 with the hours leaf's reason, or 500.
	 *
	 * @param array<string, mixed> $row          The row.
	 * @param DateTimeImmutable    $day          The day.
	 * @param int                  $minutes      The minutes to book.
	 * @param string               $activityCode The activity, empty for none.
	 *
	 * @return JSONResponse
	 */
	private function book(array $row, DateTimeImmutable $day, int $minutes, string $activityCode): JSONResponse {
		try {
			$refusal = $this->closeDay->book(row: $row, day: $day, minutes: $minutes, activityCode: $activityCode);
		} catch (Throwable $exception) {
			$this->logger->error('CloseDayController: a confirmed row could not be booked.', ['exceptionClass' => $exception::class]);
			return new JSONResponse(['error' => 'Your hours could not be booked.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($refusal !== null) {
			return new JSONResponse(['error' => $refusal], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse(['object' => $row['object'], 'bookedMinutes' => $minutes], Http::STATUS_CREATED);
	}//end book()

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

		return new JSONResponse(['date' => $date, 'discarded' => $this->closeDay->discard(uid: $uid, date: $date, object: $object)]);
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
