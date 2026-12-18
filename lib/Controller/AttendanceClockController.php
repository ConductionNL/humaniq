<?php

/**
 * Attendance clock controller
 *
 * `POST /api/attendance/clock-in` and `POST /api/attendance/clock-out`: the
 * signed-in employee opens and closes their own clock day from
 * `My attendance` (REQ-TA-008). Who clocks is the caller, never a parameter.
 * `GET /api/attendance/today`: who of the caller's people is present, late,
 * away or not clocked in today (REQ-TA-007).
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
 * @spec openspec/specs/time-attendance/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\AttendanceClockService;
use OCA\Humaniq\Service\AttendanceTodayService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Clock in and clock out for the caller.
 *
 * @spec openspec/specs/time-attendance/spec.md#requirement-an-employee-shall-clock-in-and-clock-out-from-my-attendance-req-ta-008
 */
class AttendanceClockController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request     The request.
	 * @param AttendanceClockService $clock       Opens and closes the clock day.
	 * @param IUserSession           $userSession The caller.
	 * @param AttendanceTodayService|null $today Today's presence of the caller's people; null answers 403.
	 */
	public function __construct(
		IRequest $request,
		private readonly AttendanceClockService $clock,
		private readonly IUserSession $userSession,
		private readonly ?AttendanceTodayService $today = null,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `POST /api/attendance/clock-in`: open a clock day for the caller now.
	 *
	 * @return JSONResponse 201 {record}, 401 when signed out, 404 without a linked employee, 409 when a day is already open.
	 *
	 * @spec openspec/specs/time-attendance/spec.md#requirement-an-employee-shall-clock-in-and-clock-out-from-my-attendance-req-ta-008
	 */
	#[NoAdminRequired]
	public function clockIn(): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return new JSONResponse(['error' => 'Sign in to clock in.'], Http::STATUS_UNAUTHORIZED);
		}

		$answer = $this->clock->clockIn(uid: $uid);

		return new JSONResponse($answer['body'], $answer['status']);
	}//end clockIn()

	/**
	 * `POST /api/attendance/clock-out`: close the caller's open clock day now.
	 *
	 * @param int|null $breakMinutes The break taken, or null to keep the record's.
	 *
	 * @return JSONResponse 200 {record}, 400 for a negative break, 401 when signed out, 409 when no day is open.
	 *
	 * @spec openspec/specs/time-attendance/spec.md#requirement-an-employee-shall-clock-in-and-clock-out-from-my-attendance-req-ta-008
	 */
	#[NoAdminRequired]
	public function clockOut(?int $breakMinutes = null): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return new JSONResponse(['error' => 'Sign in to clock out.'], Http::STATUS_UNAUTHORIZED);
		}

		$answer = $this->clock->clockOut(uid: $uid, breakMinutes: $breakMinutes);

		return new JSONResponse($answer['body'], $answer['status']);
	}//end clockOut()

	/**
	 * `POST /api/attendance/{id}/close`: close one open clock day from its detail page.
	 *
	 * @param string $id The AttendanceRecord.
	 *
	 * @return JSONResponse 200 {record}, 401 when signed out, 404 unknown, 409 not open, 502 refused.
	 *
	 * @spec openspec/specs/time-attendance/spec.md#requirement-an-employee-shall-clock-in-and-clock-out-from-my-attendance-req-ta-008
	 *
	 * @no-admin-idor-exempt the object is scoped to the caller in AttendanceClockService::close,
	 *   which reads the record with asCaller: true (_rbac and _multitenancy) under the
	 *   AttendanceRecord authorization (read and update: humaniq-hr, or the record's own
	 *   userId), so another person's day answers 404 before any write.
	 */
	#[NoAdminRequired]
	public function close(string $id): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return new JSONResponse(['error' => 'Sign in to close a day.'], Http::STATUS_UNAUTHORIZED);
		}

		$answer = $this->clock->close(recordId: $id);

		return new JSONResponse($answer['body'], $answer['status']);
	}//end close()

	/**
	 * `GET /api/attendance/today`: today's presence of the people the caller
	 * may read: everyone for HR and accountants, a manager's own people.
	 *
	 * @return JSONResponse 200 {date, counts, people}, 401 when signed out, 403 without an administration.
	 *
	 * @spec openspec/specs/time-attendance/spec.md#requirement-a-manager-shall-see-who-is-present-absent-or-late-today-req-ta-007
	 */
	#[NoAdminRequired]
	public function today(): JSONResponse {
		$uid = $this->userSession->getUser()?->getUID();
		if ($uid === null || $uid === '') {
			return new JSONResponse(['error' => 'Sign in to see today\'s attendance.'], Http::STATUS_UNAUTHORIZED);
		}

		$view = $this->today?->today(userId: $uid);
		if ($view === null) {
			return new JSONResponse(['error' => 'You have no administration to read attendance in.'], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse($view);
	}//end today()
}//end class
