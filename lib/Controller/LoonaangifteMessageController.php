<?php

/**
 * LoonaangifteMessageController
 *
 * POST /api/loonaangifte/filings/{filingId}/message makes the wage tax
 * return message of a filing (filings-wage-tax-message D1). HR, payroll or
 * an administrator only; the filing is read under the caller's RBAC first,
 * so a filing the caller cannot see is a 404.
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
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\CallerContext;
use OCA\Humaniq\Service\PayrollTaxFilingServices;
use OCA\Humaniq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Make the wage tax return message of a filing.
 *
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
 */
class LoonaangifteMessageController extends Controller {

	/**
	 * The controller.
	 *
	 * @param IRequest                   $request     The request.
	 * @param SettingsService            $settings    The register slug.
	 * @param PayrollTaxFilingServices $filings Builds the messages and the corrections.
	 * @param CallerContext $caller The signed-in caller, their roles, the container and the logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly SettingsService $settings,
		private readonly PayrollTaxFilingServices $filings,
		private readonly CallerContext $caller,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Make the message: 200 when made, 409 when refused or blocked by findings.
	 *
	 * @param string|null $filingId The LoonaangifteFiling.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
	 */
	#[NoAdminRequired]
	public function render(string|null $filingId=null): JSONResponse {
		$uid = $this->caller->userSession->getUser()?->getUID();
		if ($this->caller->roles->isHr($uid) === false && $this->caller->roles->isPayroll($uid) === false) {
			return new JSONResponse(['error' => 'Alleen HR, de salarisadministratie en beheerders mogen het aangiftebericht maken.'], 403);
		}

		$filingId = trim((string)$filingId);
		if ($filingId === '') {
			return new JSONResponse(['error' => 'filingId is verplicht.'], 400);
		}

		$filing = $this->readableFiling($filingId);
		if ($filing === null) {
			return new JSONResponse(['error' => 'Aangifte niet gevonden.'], 404);
		}

		return $this->renderedResponse(filing: $filing, uid: (string)$uid);
	}//end render()

	/**
	 * Render the message of a filing (a correction renders its own kind) and answer 200, or 409 when it was refused.
	 *
	 * @param array<string, mixed> $filing The filing.
	 * @param string               $uid    The caller.
	 *
	 * @return JSONResponse
	 */
	private function renderedResponse(array $filing, string $uid): JSONResponse {
		$isCorrection = ((string)($filing['filingType'] ?? '') === 'correctie');
		$outcome = $isCorrection ? $this->filings->corrections->render($filing, $uid) : $this->filings->messages->render($filing, $uid);
		$goodStatus = $isCorrection ? 'prepared' : 'rendered';

		return new JSONResponse($outcome, (($outcome['status'] ?? '') === $goodStatus ? 200 : 409));
	}//end renderedResponse()

	/**
	 * Correct a sent return: open a linked correction, 201, or 200 with the
	 * one already open; 409 when the filing is not a sent Dutch return.
	 *
	 * @param string|null $filingId The sent LoonaangifteFiling.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/loonaangifte-correction/spec.md#REQ-LHC-001
	 */
	#[NoAdminRequired]
	public function correction(string|null $filingId=null): JSONResponse {
		$uid = $this->caller->userSession->getUser()?->getUID();
		if ($this->caller->roles->isHr($uid) === false && $this->caller->roles->isPayroll($uid) === false) {
			return new JSONResponse(['error' => 'Alleen HR, de salarisadministratie en beheerders mogen een aangifte corrigeren.'], 403);
		}

		$filing = (trim((string)$filingId) === '' ? null : $this->readableFiling(trim((string)$filingId)));
		if ($filing === null) {
			return new JSONResponse(['error' => 'Aangifte niet gevonden.'], 404);
		}

		$outcome = $this->filings->corrections->open($filing, (string)$uid);
		$codes = ['opened' => 201, 'exists' => 200];
		return new JSONResponse($outcome, ($codes[$outcome['status']] ?? 409));
	}//end correction()

	/**
	 * The filing as the caller may read it, or null.
	 *
	 * @param string $filingId The filing.
	 *
	 * @return array<string, mixed>|null
	 */
	private function readableFiling(string $filingId): ?array {
		if ($this->settings->isOpenRegisterAvailable() === false) {
			return null;
		}

		try {
			$filing = $this->caller->container->get('OCA\OpenRegister\Service\ObjectService')->find(
				id: $filingId,
				options: new ObjectFindOptions(register: $this->settings->getRegisterSlug(), schema: 'LoonaangifteFiling')
			);
		} catch (\Throwable $e) {
			$this->caller->logger->warning('LoonaangifteMessageController: a filing lookup failed and is answered as not found.', ['exceptionClass' => $e::class]);
			return null;
		}

		if ($filing === null) {
			return null;
		}

		return $this->filingData(filing: $filing, filingId: $filingId);
	}//end readableFiling()

	/**
	 * The found filing as data, carrying its id.
	 *
	 * @param mixed  $filing   The found filing object or array.
	 * @param string $filingId The id asked for.
	 *
	 * @return array<string, mixed>
	 */
	private function filingData(mixed $filing, string $filingId): array {
		$data = (array)$filing;
		if (is_object($filing) === true && method_exists($filing, 'jsonSerialize') === true) {
			$data = (array)$filing->jsonSerialize();
		}

		$data['id'] = ($data['id'] ?? $filingId);
		return $data;
	}//end filingData()

}//end class
