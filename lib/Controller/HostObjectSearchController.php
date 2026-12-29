<?php
/**
 * Humaniq HostObjectSearchController
 *
 * Finds the case, ticket or project an hours entry can be linked to.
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
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\HostObjectSearch;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Answers a signed-in caller the objects their words match, per provider app.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */
class HostObjectSearchController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest         $request     The request object.
	 * @param IUserSession     $userSession The calling user.
	 * @param HostObjectSearch $search      The search over the providers.
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	public function __construct(
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly HostObjectSearch $search,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `GET /api/time-entries/host-objects` — objects whose title matches `text`.
	 *
	 * @param string|null $text The words typed by the employee.
	 *
	 * @return JSONResponse `{results: [{type, ref, title, provider}]}`, 401 without a session.
	 *
	 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
	 */
	#[NoAdminRequired]
	public function search(?string $text = null): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['error' => 'Log in om een item te zoeken.'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(['results' => $this->search->search(text: (string)$text)]);
	}//end search()
}//end class
