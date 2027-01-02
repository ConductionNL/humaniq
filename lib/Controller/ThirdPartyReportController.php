<?php

/**
 * Third-Party Report Controller
 *
 * `POST /api/third-party/reports/assemble` and
 * `POST /api/third-party/payees/{payeeId}/statement` (filings-ib47). Only HR,
 * payroll staff or an administrator may; the administration or payee must
 * resolve through OpenRegister under the caller's RBAC first. Everything
 * else about payees, payments and reports is the object API (ADR-022).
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
 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Controller;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Service\CallerContext;
use OCA\Humaniq\Service\PayrollDeskAccess;
use OCA\Humaniq\Service\ThirdPartyPaymentServices;
use OCA\Humaniq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Assemble a third-party payments report; generate a payee's statement.
 *
 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-001
 */
class ThirdPartyReportController extends Controller {

	/**
	 * The signed-in caller, their roles, the container and the logger.
	 *
	 * @var CallerContext
	 */
	private readonly CallerContext $caller;

	/**
	 * Constructor.
	 *
	 * @param IRequest                   $request     The request.
	 * @param SettingsService            $settings    The register slug.
	 * @param ThirdPartyPaymentServices $payments Assembles the report and generates the statement.
	 * @param CallerContext $caller The signed-in caller, their roles, the container and the logger.
	 * @param PayrollDeskAccess $access Who may use this endpoint and which administrations they can read.
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-001
	 */
	public function __construct(
		IRequest $request,
		private readonly SettingsService $settings,
		private readonly ThirdPartyPaymentServices $payments,
		CallerContext $caller,
		private readonly PayrollDeskAccess $access,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
		$this->caller = $caller;
	}//end __construct()

	/**
	 * Assemble the report of one administration and year. 403 outside HR
	 * and payroll, 400 on a blank administration or a year that is not a
	 * year, 404 when the administration does not resolve for the caller,
	 * 409 when the service refuses (a report already ready or sent, a year
	 * without payments), 503 when the report engine cannot render the figures.
	 *
	 * @param string|null $administrationId The administration (administrationId, e.g. ADM-001).
	 * @param string|null $year             The year, YYYY.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-001
	 */
	#[NoAdminRequired]
	public function assemble(string|null $administrationId = null, string|null $year = null): JSONResponse {
		$uid = $this->allowedCaller();
		if ($uid === null) {
			return $this->forbidden();
		}

		$administrationId = trim((string)$administrationId);
		$year = $this->year($year);
		$refusal = $this->assembleRefusal(administrationId: $administrationId, yearValid: $year !== null);
		if ($refusal !== null) {
			return $refusal;
		}

		// The year is refused above when malformed, so it is an int here.
		$outcome = $this->payments->reports->assemble($administrationId, (int)$year, $uid);
		return new JSONResponse($outcome, self::assembleStatus(status: (string)($outcome['status'] ?? '')));
	}//end assemble()

	/**
	 * The HTTP status of an assemble outcome: 200 assembled, 503 when the report engine cannot render, else 409.
	 *
	 * @param string $status The outcome's status.
	 *
	 * @return int
	 */
	private static function assembleStatus(string $status): int {
		return match ($status) {
			'assembled' => 200,
			'engine-unavailable' => 503,
			default => 409,
		};
	}//end assembleStatus()

	/**
	 * The response refusing a malformed assemble request or an unreadable administration, or null.
	 *
	 * @param string   $administrationId The administration asked for.
	 * @param bool   $yearValid        Whether the year is a valid JJJJ.
	 *
	 * @return JSONResponse|null
	 */
	private function assembleRefusal(string $administrationId, bool $yearValid): ?JSONResponse {
		if ($administrationId === '' || $yearValid === false) {
			return new JSONResponse(['error' => 'administrationId en year (JJJJ) zijn verplicht.'], 400);
		}

		if ($this->administrationReadable($administrationId) === false) {
			return new JSONResponse(['error' => 'Administratie niet gevonden.'], 404);
		}

		return null;
	}//end assembleRefusal()

	/**
	 * Generate the yearly statement of every payee a report covers. 403
	 * outside HR and payroll, 400 on a blank report id, 404 when the report
	 * does not resolve for the caller, 409 when nothing was generated.
	 *
	 * @param string|null $reportId The ThirdPartyReport id.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-003
	 */
	#[NoAdminRequired]
	public function statements(string|null $reportId = null): JSONResponse {
		$uid = $this->allowedCaller();
		if ($uid === null) {
			return $this->forbidden();
		}

		$reportId = trim((string)$reportId);
		if ($reportId === '') {
			return new JSONResponse(['error' => 'reportId is verplicht.'], 400);
		}

		$report = $this->readableReport(reportId: $reportId);
		if ($report === null) {
			return new JSONResponse(['error' => 'Overzicht niet gevonden.'], 404);
		}

		$outcome = $this->payments->statements->generateForReport($report, $uid);
		if ($outcome['generated'] === 0) {
			return new JSONResponse($outcome, 409);
		}

		return new JSONResponse($outcome);
	}//end statements()

	/**
	 * The report as an array when it resolves for the caller: it exists,
	 * OpenRegister is available and its administration is readable under
	 * the caller's RBAC. Null otherwise, which the caller answers as 404.
	 *
	 * @param string $reportId The ThirdPartyReport id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-003
	 */
	private function readableReport(string $reportId): ?array {
		$report = $this->findReport(reportId: $reportId);
		if ($report === null || $this->settings->isOpenRegisterAvailable() === false) {
			return null;
		}

		$report = $this->asArray(report: $report);
		if ($this->administrationReadable(trim((string)($report['administrationId'] ?? ''))) === false) {
			return null;
		}

		return $report;
	}//end readableReport()

	/**
	 * The report as OpenRegister returns it under the caller's RBAC, or null when it is not found or the lookup fails.
	 *
	 * @param string $reportId The ThirdPartyReport.
	 *
	 * @return mixed
	 */
	private function findReport(string $reportId): mixed {
		try {
			return $this->objects()->find(
				id: $reportId,
				options: new ObjectFindOptions(register: $this->settings->getRegisterSlug(), schema: 'ThirdPartyReport')
			);
		} catch (\Throwable $e) {
			$this->caller->logger->warning('ThirdPartyReportController: a report lookup failed and is answered as not found.', ['exceptionClass' => $e::class]);
			return null;
		}
	}//end findReport()

	/**
	 * A found report as a plain array.
	 *
	 * @param mixed $report An entity or an array.
	 *
	 * @return array<string, mixed>
	 */
	private function asArray(mixed $report): array {
		return (is_object($report) === true && method_exists($report, 'jsonSerialize') === true) ? (array)$report->jsonSerialize() : (array)$report;
	}//end asArray()

	/**
	 * The year as an integer between 2000 and 2100, or null.
	 *
	 * @param string|null $year The raw year.
	 *
	 * @return int|null
	 */
	private function year(string|null $year): int|null {
		$year = trim((string)$year);
		if (preg_match('/^\d{4}$/', $year) !== 1 || (int)$year < 2000 || (int)$year > 2100) {
			return null;
		}

		return (int)$year;
	}//end year()

	/**
	 * The caller's uid when they hold HR or payroll (or are an
	 * administrator), else null.
	 *
	 * @return string|null
	 */
	private function allowedCaller(): ?string {
		return $this->access->hrOrPayrollUid();
	}//end allowedCaller()

	/**
	 * The 403 answer.
	 *
	 * @return JSONResponse
	 */
	private function forbidden(): JSONResponse {
		return new JSONResponse(['error' => 'Alleen HR, de salarisadministratie en beheerders mogen betalingen aan derden opgeven.'], 403);
	}//end forbidden()

	/**
	 * Whether the administration resolves under the caller's RBAC.
	 *
	 * @param string $administrationId The administrationId.
	 *
	 * @return bool
	 */
	private function administrationReadable(string $administrationId): bool {
		return $this->access->administrationReadable($administrationId, 'ThirdPartyReportController');
	}//end administrationReadable()

	/**
	 * OpenRegister's ObjectService.
	 *
	 * @return mixed
	 */
	private function objects(): mixed {
		return $this->caller->container->get('OCA\OpenRegister\Service\ObjectService');
	}//end objects()

}//end class
