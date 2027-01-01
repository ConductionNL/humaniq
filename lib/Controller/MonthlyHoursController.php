<?php

/**
 * Humaniq MonthlyHoursController
 *
 * GET /api/hours/monthly?employee=&year=: the monthly norm, worked hours and
 * overtime of one employee, with the running balance per month and the year
 * total. The employee is resolved as the caller first, so the employee, their
 * manager and HR read it and anyone else gets a 404.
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
 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\MonthlyHoursService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Serves the calculated monthly hours of one employee.
 *
 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
 */
class MonthlyHoursController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request The request.
	 * @param MonthlyHoursService $hours   Composes the year.
	 */
	public function __construct(
		IRequest $request,
		private readonly MonthlyHoursService $hours,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The year of one employee.
	 *
	 * @param string $employee The Employee id.
	 * @param int    $year     The year; the current year when 0.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/calculated-monthly-overtime/specs/time-hours-and-overtime-to-payroll/spec.md
	 */
	#[NoAdminRequired]
	public function monthly(string $employee='', int $year=0): JSONResponse {
		if ($employee === '') {
			return new JSONResponse(['message' => 'employee is required.'], Http::STATUS_BAD_REQUEST);
		}

		$askedYear = ($year === 0) ? (int)date('Y') : $year;
		if ($askedYear < 1970 || $askedYear > 2200) {
			return new JSONResponse(['message' => 'year must be a four-digit year.'], Http::STATUS_BAD_REQUEST);
		}

		$answer = $this->hours->forYear(employeeId: $employee, year: $askedYear);
		if ($answer === null) {
			return new JSONResponse(['message' => 'Employee not found.'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($answer);
	}//end monthly()
}//end class
