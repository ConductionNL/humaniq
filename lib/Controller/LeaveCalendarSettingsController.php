<?php

/**
 * Humaniq LeaveCalendarSettingsController
 *
 * The leave calendar section of the humaniq admin settings.
 * `GET /api/settings/leave-calendar` reads the configured calendar and the
 * calendars the administrator can pick; `PUT` saves the choice. Both are for
 * administrators only: the methods carry no NoAdminRequired, because the
 * leave calendar is the whole organisation's.
 *
 * @category Controller
 * @package  OCA\Humaniq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use InvalidArgumentException;
use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\LeaveCalendarChoice;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The leave calendar setting, for administrators.
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
 */
class LeaveCalendarSettingsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request  The request.
	 * @param LeaveCalendarChoice $choice   Reads and saves the leave calendar.
	 * @param IUserSession        $session  The signed-in administrator.
	 */
	public function __construct(
		IRequest $request,
		private readonly LeaveCalendarChoice $choice,
		private readonly IUserSession $session,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `GET /api/settings/leave-calendar`: the configured calendar and the ones to pick from.
	 *
	 * @auth admin-only the leave calendar is organisation-wide, so only an instance administrator reads it
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	public function show(): JSONResponse {
		return new JSONResponse(data: $this->choice->read(uid: $this->uid()));
	}//end show()

	/**
	 * `PUT /api/settings/leave-calendar`: save the calendar approved leave is written to.
	 *
	 * @param mixed $principal The calendar owner's principal.
	 * @param mixed $uri       The calendar's URI.
	 *
	 * @auth admin-only the leave calendar is organisation-wide, so only an instance administrator changes it
	 *
	 * @return JSONResponse The saved setting, or 400 when the calendar cannot be chosen.
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	public function update(mixed $principal = '', mixed $uri = ''): JSONResponse {
		if (is_string($principal) === false || is_string($uri) === false) {
			return new JSONResponse(data: ['message' => 'Send the calendar as a principal and a uri.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		try {
			return new JSONResponse(data: $this->choice->save(uid: $this->uid(), calendar: ['principal' => $principal, 'uri' => $uri]));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['message' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}
	}//end update()

	/**
	 * The signed-in administrator's user id, or an empty string.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
	 */
	private function uid(): string {
		return $this->session->getUser()?->getUID() ?? '';
	}//end uid()
}//end class
