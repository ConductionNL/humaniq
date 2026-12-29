<?php

/**
 * Time Entry Controller
 *
 * The three timer endpoints behind the hours leaf: ask what is running, start a
 * timer against a host object, stop the one that is running.
 *
 * ONE THING ONLY, no CRUD (ADR-022). Time entries are read and written
 * declaratively through OpenRegister's object API by the pages and by the leaf
 * itself; the only thing that cannot be expressed that way is the constraint
 * "one running timer per user", because it spans rows the caller does not send
 * and has to be decided from the caller's identity.
 *
 * EVERY METHOD RESOLVES FROM THE CALLER (ADR-005 Rule 3). None of the three
 * accepts a time-entry id, so there is no reference a caller could swap for
 * someone else's entry: `stop()` takes no parameters at all, and `start()` takes
 * only the host object's reference, which the integration supplies and no
 * employee ever types. The `#[NoAdminRequired]` posture is therefore safe by
 * construction rather than by a check that could be forgotten.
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
 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use DateTimeImmutable;
use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Kernel\Contracts\RunningTimerServiceInterface;
use OCA\Humaniq\Kernel\Contracts\TimeEstimateServiceInterface;
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Start, stop and resolve the calling user's running timer.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
 */
class TimeEntryController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request      The request object.
	 * @param IUserSession        $userSession  The calling user, the only identity any of these methods trusts.
	 * @param RunningTimerServiceInterface $timers       Start, stop and resolve the running timer.
	 * @param LoggerInterface     $logger       Logger.
	 * @param HoursRegisterGateway $gateway     The shared register plumbing (the estimate read).
	 * @param TimeEstimateServiceInterface $estimates    Derives estimated, spent and remaining.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly RunningTimerServiceInterface $timers,
		private readonly LoggerInterface $logger,
		private readonly HoursRegisterGateway $gateway,
		private readonly TimeEstimateServiceInterface $estimates,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);

	}//end __construct()

	/**
	 * `GET /api/time-entries/estimate` — estimated, spent and remaining for one
	 * host object, in total and per role.
	 *
	 * Computed on read from the entries that exist at this moment, so deleting
	 * a booking moves the remainder at once and no recomputation job stands in
	 * between. Nothing here is stored (REQ-HL-EST-002).
	 *
	 * @param string|null $domainObjectType The `<app>:<schema>` literal of the host object.
	 * @param string|null $domainObjectRef The host object's uuid.
	 *
	 * @return JSONResponse The summary, or 400 when the object is not named.
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#REQ-HL-EST-002
	 */
	#[NoAdminRequired]
	public function estimate(string|null $domainObjectType = null, string|null $domainObjectRef = null): JSONResponse {
		$domainObjectType = trim((string)$domainObjectType);
		$domainObjectRef = trim((string)$domainObjectRef);
		if ($domainObjectType === '' || $domainObjectRef === '') {
			return new JSONResponse(
				['error' => 'domainObjectType en domainObjectRef zijn verplicht.'],
				Http::STATUS_BAD_REQUEST
			);
		}

		if ($this->callerUid() === '') {
			return new JSONResponse(['error' => 'Log in om de uren te bekijken.'], Http::STATUS_UNAUTHORIZED);
		}

		return $this->estimateResponse(domainObjectType: $domainObjectType, domainObjectRef: $domainObjectRef);
	}//end estimate()

	/**
	 * The estimate summary of one object, or 500 when it cannot be read.
	 *
	 * @param string $domainObjectType The object type.
	 * @param string $domainObjectRef  The object reference.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#REQ-HL-EST-002
	 */
	private function estimateResponse(string $domainObjectType, string $domainObjectRef): JSONResponse {
		try {
			$filter = ['domainObjectRef' => $domainObjectRef];

			return new JSONResponse(
				$this->estimates->summary(estimates: $this->gateway->findFiltered('TimeEstimate', $filter), entries: $this->gateway->findFiltered('TimeEntry', $filter), domainObjectType: $domainObjectType, domainObjectRef: $domainObjectRef)
			);
		} catch (\Throwable $e) {
			$this->logger->error('TimeEntryController: the estimate of an object could not be read.', ['exceptionClass' => $e::class]);

			return new JSONResponse(
				['error' => 'De schatting kon niet worden gelezen.'],
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}
	}//end estimateResponse()


	/**
	 * `GET /api/time-entries/timer` — the caller's running timer, or none.
	 *
	 * This is what lets a timer survive leaving the page: the surface asks on
	 * mount rather than remembering, so a timer started before navigating away
	 * is still running on return, on any device.
	 *
	 * @return JSONResponse `{status: 'running', entry: {...}}` or `{status: 'none'}`.
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-running-timer-survives-leaving-the-page
	 */
	#[NoAdminRequired]
	public function timer(): JSONResponse {
		$uid = $this->callerUid();
		if ($uid === '') {
			return new JSONResponse(['error' => 'Log in om je timer te gebruiken.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$running = $this->timers->running($uid);
		} catch (HoursWriteRefusedException $e) {
			return $this->refused($e);
		}

		if ($running === null) {
			return new JSONResponse(['status' => RunningTimerServiceInterface::STATUS_NONE]);
		}

		return new JSONResponse(['status' => RunningTimerServiceInterface::STATUS_RUNNING, 'entry' => $running]);
	}//end timer()

	/**
	 * `POST /api/time-entries/timer/start` — start a timer against a host object,
	 * or a general timer when neither reference is given.
	 *
	 * Refuses a second timer with 409 and hands back the entry that is already
	 * running, so the caller can say WHICH object is being timed rather than
	 * only that something is.
	 *
	 * @param string|null $domainObjectType The `<app>:<schema>` literal of the host object; omit both for a general timer.
	 * @param string|null $domainObjectRef  The host object's uuid; omit both for a general timer.
	 *
	 * @return JSONResponse The started entry, 400 on half a reference, 409 when one is already running.
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	#[NoAdminRequired]
	public function startTimer(string|null $domainObjectType = null, string|null $domainObjectRef = null): JSONResponse {
		$uid = $this->callerUid();
		if ($uid === '') {
			return new JSONResponse(['error' => 'Log in om je timer te gebruiken.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$result = $this->timers->start($uid, (string)$domainObjectType, (string)$domainObjectRef);
		} catch (HoursWriteRefusedException $e) {
			return $this->refused($e);
		}

		return match ((string)$result['status']) {
			RunningTimerServiceInterface::STATUS_INVALID => new JSONResponse($result, Http::STATUS_BAD_REQUEST),
			RunningTimerServiceInterface::STATUS_ALREADY_RUNNING => new JSONResponse($result, Http::STATUS_CONFLICT),
			default => new JSONResponse($result),
		};
	}//end startTimer()

	/**
	 * `POST /api/time-entries/timer/stop` — stop the caller's running timer.
	 *
	 * Takes nothing. The entry is resolved from the caller, so stopping someone
	 * else's timer is not a request that can be phrased.
	 *
	 * @return JSONResponse The stopped entry, or 404 when nothing was running.
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	#[NoAdminRequired]
	public function stopTimer(): JSONResponse {
		$uid = $this->callerUid();
		if ($uid === '') {
			return new JSONResponse(['error' => 'Log in om je timer te gebruiken.'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$result = $this->timers->stop($uid);
		} catch (HoursWriteRefusedException $e) {
			return $this->refused($e);
		}

		if ((string)$result['status'] === RunningTimerServiceInterface::STATUS_NONE) {
			return new JSONResponse(
				['status' => RunningTimerServiceInterface::STATUS_NONE, 'error' => 'Er loopt geen timer om te stoppen.'],
				Http::STATUS_NOT_FOUND
			);
		}

		return new JSONResponse($result);
	}//end stopTimer()

	/**
	 * `GET /api/time-entries/summary` — the caller's own hours of one day.
	 *
	 * Resolves from the CALLER only: there is no user parameter, and a row the
	 * store hands back for anyone else is dropped before it is counted. An
	 * entry without hours (a timer still running) adds nothing. A failed read
	 * answers 500, never a zero that would read as "no hours today".
	 *
	 * @param string|null $date The day, `YYYY-MM-DD`; today when left out.
	 *
	 * @return JSONResponse `{date, hours, entries}`, 400 on a date that is not a day, 401 without a session.
	 *
	 * @spec openspec/specs/time-entries-summary/spec.md#requirement-a-user-reads-their-own-hours-of-a-day
	 */
	#[NoAdminRequired]
	public function summary(?string $date = null): JSONResponse {
		$uid = $this->callerUid();
		if ($uid === '') {
			return new JSONResponse(['error' => 'Log in om je uren te bekijken.'], Http::STATUS_UNAUTHORIZED);
		}

		$day = self::dayOrToday(date: $date);
		if (self::isDay(day: $day) === false) {
			return new JSONResponse(['error' => 'Geef de dag als JJJJ-MM-DD.'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$rows = $this->gateway->findFiltered('TimeEntry', ['userId' => $uid, 'date' => $day]);
		} catch (\Throwable $e) {
			$this->logger->error('TimeEntryController: the hours of a day could not be read.', ['exceptionClass' => $e::class]);

			return new JSONResponse(['error' => 'Je uren konden niet worden gelezen.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(['date' => $day] + self::totalsOf(rows: $rows, uid: $uid));
	}//end summary()

	/**
	 * The trimmed day asked for, or today when none was given.
	 *
	 * @param string|null $date The day from the request.
	 *
	 * @return string
	 */
	private static function dayOrToday(?string $date): string {
		$day = trim((string)$date);
		if ($day === '') {
			return (new DateTimeImmutable('now'))->format('Y-m-d');
		}

		return $day;
	}//end dayOrToday()

	/**
	 * Whether the text is a calendar day written as YYYY-MM-DD.
	 *
	 * @param string $day The day to judge.
	 *
	 * @return bool
	 */
	private static function isDay(string $day): bool {
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $day, $parts) !== 1) {
			return false;
		}

		return checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === true;
	}//end isDay()

	/**
	 * The summed hours and the entry count of the caller's own rows with numeric hours.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows the store returned.
	 * @param string                           $uid  The caller.
	 *
	 * @return array{hours: float, entries: int}
	 */
	private static function totalsOf(array $rows, string $uid): array {
		$hours   = 0.0;
		$entries = 0;
		foreach ($rows as $row) {
			if (($row['userId'] ?? null) !== $uid || is_numeric($row['hours'] ?? null) === false) {
				continue;
			}

			$hours += (float)$row['hours'];
			$entries++;
		}

		return ['hours' => round($hours, 2), 'entries' => $entries];
	}//end totalsOf()

	/**
	 * The calling user's id, or '' when there is no session.
	 *
	 * @return string The Nextcloud user id.
	 */
	private function callerUid(): string {
		$user = $this->userSession->getUser();

		return $user === null ? '' : trim((string)$user->getUID());
	}//end callerUid()

	/**
	 * Turn a deliberate refusal into the message it carries.
	 *
	 * The exception's message is written for a person to read and is the whole
	 * point of raising it, so it is passed through rather than replaced with a
	 * generic failure.
	 *
	 * @param HoursWriteRefusedException $e The refusal.
	 *
	 * @return JSONResponse The refusal, as 400.
	 */
	private function refused(HoursWriteRefusedException $e): JSONResponse {
		$this->logger->info('TimeEntryController: a timer request was refused.', ['exceptionClass' => $e::class]);

		return new JSONResponse(
			['status' => RunningTimerServiceInterface::STATUS_INVALID, 'error' => $e->getMessage()],
			Http::STATUS_BAD_REQUEST
		);
	}//end refused()

}//end class
