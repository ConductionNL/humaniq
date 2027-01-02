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
use Throwable;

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
		$askedYear = self::yearOf(year: $year);
		if ($employee === '' || $askedYear === null) {
			return new JSONResponse(['message' => 'employee and a four-digit year are required.'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$answer = $this->hours->forYear(employeeId: $employee, year: $askedYear);
		} catch (Throwable) {
			return new JSONResponse(['message' => 'The hours could not be calculated.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return ($answer === null)
			? new JSONResponse(['message' => 'Employee not found.'], Http::STATUS_NOT_FOUND)
			: new JSONResponse($answer);
	}//end monthly()

	/**
	 * The year asked for: the current year when none was given, null when it is not a four-digit year.
	 *
	 * @param int $year The year parameter, 0 when left out.
	 *
	 * @return int|null
	 */
	private static function yearOf(int $year): ?int {
		$asked = ($year === 0) ? (int)date('Y') : $year;

		return ($asked >= 1970 && $asked <= 2200) ? $asked : null;
	}//end yearOf()
}//end class
