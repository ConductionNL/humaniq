<?php

/**
 * Payroll Check Controller
 *
 * `POST /api/payroll/check`: run the check of one payroll run on demand
 * (payroll-run-checks D2). Only HR, payroll staff or an administrator may;
 * the run must resolve through OpenRegister under the caller's RBAC first.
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
 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Kernel\Contracts\PayrollRunCheckServiceInterface;
use OCA\Humaniq\Service\CallerContext;
use OCA\Humaniq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The on-demand run check.
 *
 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
 */
class PayrollCheckController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request     The request.
	 * @param SettingsService        $settings    The register slug.
	 * @param PayrollRunCheckServiceInterface $check       The run check.
	 * @param CallerContext $caller The signed-in caller, their roles, the container and the logger.
	 *
	 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
	 */
	public function __construct(
		IRequest $request,
		private readonly SettingsService $settings,
		private readonly PayrollRunCheckServiceInterface $check,
		private readonly CallerContext $caller,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Check one run and answer its counts. 403 outside HR and payroll, 400 on
	 * a blank id, 404 when the run does not resolve for the caller.
	 *
	 * @param string|null $runId The PayrollRun id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-001
	 */
	#[NoAdminRequired]
	public function check(string|null $runId = null): JSONResponse {
		$uid = $this->caller->userSession->getUser()?->getUID();
		if ($this->caller->roles->isHr($uid) === false && $this->caller->roles->isPayroll($uid) === false) {
			return new JSONResponse(['error' => 'Alleen HR, de salarisadministratie en beheerders mogen een loonrun controleren.'], Http::STATUS_FORBIDDEN);
		}

		$runId = trim((string)$runId);
		if ($runId === '') {
			return new JSONResponse(['error' => 'runId is verplicht.'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->runExists($runId) === false) {
			return new JSONResponse(['error' => 'Loonrun niet gevonden.'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($this->check->check($runId));
	}//end check()

	/**
	 * Whether the payroll run exists and OpenRegister is available; a failed lookup counts as not found.
	 *
	 * @param string $runId The PayrollRun id.
	 *
	 * @return bool
	 */
	private function runExists(string $runId): bool {
		try {
			$run = $this->caller->container->get('OCA\OpenRegister\Service\ObjectService')->find(
				id: $runId,
				options: new ObjectFindOptions(register: $this->settings->getRegisterSlug(), schema: 'PayrollRun')
			);
		} catch (\Throwable $e) {
			$this->caller->logger->warning('PayrollCheckController: a payroll run lookup failed and is answered as not found.', ['exceptionClass' => $e::class]);
			$run = null;
		}

		return ($run !== null && $this->settings->isOpenRegisterAvailable() === true);
	}//end runExists()

}//end class
