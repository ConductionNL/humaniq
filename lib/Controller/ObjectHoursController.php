<?php
/**
 * Humaniq ObjectHoursController
 *
 * The hours booked on one object in one week, per person, for the hours
 * surface a host app places on that object.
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
 * @spec openspec/specs/hours-leaf/spec.md#requirement-the-hours-surface-shows-the-week-per-person
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use DateTimeImmutable;
use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Kernel\Contracts\ObjectWeekHoursInterface;
use OCA\Humaniq\Service\HostObjectAccess;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Answers a signed-in caller the week's hours on an object, per person.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-the-hours-surface-shows-the-week-per-person
 */
class ObjectHoursController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest        $request     The request object.
	 * @param IUserSession    $userSession The calling user.
	 * @param ObjectWeekHoursInterface  $weekHours   The week's hours per person.
	 * @param HostObjectAccess $hosts       Whether the caller may read the object.
	 * @param LoggerInterface  $logger      Logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ObjectWeekHoursInterface $weekHours,
		private readonly HostObjectAccess $hosts,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `GET /api/time-entries/week` — the week holding `date` (today without one) on one object.
	 *
	 * The session is checked first, then whether the caller may read the object
	 * itself; a caller who may not gets 404, the answer for an object that is
	 * not there, and nothing about its hours is read. A failed read answers
	 * 500, never a zero.
	 *
	 * @param string|null $domainObjectType The `<app>:<schema>` literal of the object.
	 * @param string|null $domainObjectRef  The object's uuid.
	 * @param string|null $date             Any day of the week, `YYYY-MM-DD`.
	 *
	 * @return JSONResponse The week, 400 on a missing object or a bad day, 401 without a session, 404 when the caller may not read the object.
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-the-hours-surface-shows-the-week-per-person
	 */
	#[NoAdminRequired]
	public function week(?string $domainObjectType = null, ?string $domainObjectRef = null, ?string $date = null): JSONResponse {
		$query = new ObjectWeekQuery();
		$query->type = trim((string)$domainObjectType);
		$query->ref = trim((string)$domainObjectRef);
		$refusal = $this->refusalOf(query: $query, date: $date);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->weekOf(query: $query);
	}//end week()

	/**
	 * Why the request is refused, or null with the day read into the query.
	 *
	 * @param ObjectWeekQuery $query The object asked for.
	 * @param string|null $date Any day of the week, `YYYY-MM-DD`.
	 *
	 * @return JSONResponse|null
	 */
	private function refusalOf(ObjectWeekQuery $query, ?string $date): JSONResponse|null {
		$refusal = $this->accessRefusal(query: $query);
		if ($refusal !== null) {
			return $refusal;
		}

		$query->day = $this->dayOf(date: $date);

		return ($query->day === null) ? new JSONResponse(['error' => 'Geef de dag als JJJJ-MM-DD.'], Http::STATUS_BAD_REQUEST) : null;
	}//end refusalOf()

	/**
	 * The refusal for a caller without a session, a missing object, or an object the caller may not read; else null.
	 *
	 * @param ObjectWeekQuery $query The object asked for.
	 *
	 * @return JSONResponse|null
	 */
	private function accessRefusal(ObjectWeekQuery $query): JSONResponse|null {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Log in om de uren te bekijken.'], Http::STATUS_UNAUTHORIZED);
		}

		if ($query->type === '' || $query->ref === '') {
			return new JSONResponse(['error' => 'domainObjectType en domainObjectRef zijn verplicht.'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->hosts->canRead($query->type, $query->ref) === false) {
			return new JSONResponse(['error' => 'Dit item bestaat niet of u mag het niet zien.'], Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end accessRefusal()

	/**
	 * The week's hours on the object, or 500 when they cannot be read.
	 *
	 * @param ObjectWeekQuery $query The object and the day.
	 *
	 * @return JSONResponse
	 */
	private function weekOf(ObjectWeekQuery $query): JSONResponse {
		try {
			$week = $this->weekHours->forObject($query->type, $query->ref, $query->day);
		} catch (\Throwable $e) {
			$this->logger->error('ObjectHoursController: the week of an object could not be read.', ['exceptionClass' => $e::class]);

			return new JSONResponse(['error' => 'De uren konden niet worden gelezen.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse($week);
	}//end weekOf()

	/**
	 * The day asked for, today when none is given, or null when it is not a day.
	 *
	 * @param string|null $date The day, `YYYY-MM-DD`.
	 *
	 * @return DateTimeImmutable|null The day.
	 */
	private function dayOf(string|null $date): DateTimeImmutable|null {
		$date = trim((string)$date);
		if ($date === '') {
			return new DateTimeImmutable('today');
		}

		$parts = [];
		if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) !== 1
			|| checkdate((int)$parts[2], (int)$parts[3], (int)$parts[1]) === false
		) {
			return null;
		}

		return new DateTimeImmutable($date);
	}//end dayOf()
}//end class
