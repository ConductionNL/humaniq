<?php

/**
 * Humaniq PayrollAuditReportService
 *
 * The defensible audit report of one payroll run (REQ-AUDP-004). It renders
 * the report template `payroll-audit-report`, which humaniq ships as a seed
 * object in OpenRegister's report-templates register, through OpenRegister's
 * report engine with the caller's read rights, and assembles the report's
 * `auditReport` with PayrollAuditReportFigures. Docudesk renders the document;
 * without docudesk the request ends `skipped-no-docudesk` and never throws.
 * Humaniq computes no hash and builds no PDF: the chain check is the engine's
 * `audit-chain` section.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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
 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Requests the audit report of one payroll run.
 *
 * @spec openspec/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
 */
final class PayrollAuditReportService {

	/**
	 * The slug and docudesk document type of the report.
	 *
	 * @var string
	 */
	public const SLUG = 'payroll-audit-report';

	/**
	 * The status of a request made without docudesk.
	 *
	 * @var string
	 */
	public const SKIPPED_NO_DOCUDESK = 'skipped-no-docudesk';

	/**
	 * Humaniq's register.
	 *
	 * @var string
	 */
	private const REGISTER = 'humaniq';

	/**
	 * The most payslips one run is read with.
	 *
	 * @var int
	 */
	private const PAYSLIP_LIMIT = 10000;

	/**
	 * Build the service.
	 *
	 * @param ContainerInterface $container The server container, for OpenRegister's object service and report engine.
	 * @param DocudeskTemplates  $docudesk  Docudesk's services, resolved by name.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly DocudeskTemplates $docudesk,
	) {
	}//end __construct()

	/**
	 * Request the audit report of a run: rendered through docudesk, or skipped without it.
	 *
	 * @param string      $runId  The PayrollRun.
	 * @param string|null $userId The acting user, or null for the system.
	 *
	 * @return array{status: string, runId: string, auditReport?: array<string, mixed>, content?: string, error?: string}
	 *
	 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
	 */
	public function request(string $runId, ?string $userId = null): array {
		if ($this->docudesk->available() === false) {
			return ['status' => self::SKIPPED_NO_DOCUDESK, 'runId' => $runId];
		}

		try {
			return $this->generated(runId: $runId, userId: $userId);
		} catch (Throwable $e) {
			return ['status' => 'failed', 'runId' => $runId, 'error' => $e->getMessage()];
		}
	}//end request()

	/**
	 * The run's audit report: the engine's render joined with the run's payslips.
	 *
	 * @param string $runId The PayrollRun.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the run, the template or the engine is not available.
	 *
	 * @spec openspec/changes/payroll-audit-report/specs/audit-trail-payroll/spec.md#requirement-an-admin-facing-defensible-audit-export-shall-be-renderable-per-payrollrun-through-the-existing-docudesk-consumption-leaf-req-audp-004
	 */
	public function auditReport(string $runId): array {
		$engine = new ReportTemplateEngine(container: $this->container);
		$run = $engine->object(where: new ObjectFindOptions(register: self::REGISTER, schema: 'PayrollRun'), id: $runId);
		if ($run === []) {
			throw new RuntimeException('Payroll run ' . $runId . ' was not found');
		}

		$template = (new ReportParameters())->bind(template: $engine->installed(slug: self::SLUG), values: ['payrollRunId' => $runId]);
		$payslips = $engine->objects(query: ['register' => self::REGISTER, 'schema' => 'Payslip', 'filters' => ['payrollRunId' => $runId], 'limit' => self::PAYSLIP_LIMIT]);

		return (new PayrollAuditReportFigures())->report(
			render: $engine->rendered(template: $template, period: $this->period(run: $run)),
			subject: ['run' => $run, 'payslips' => $payslips]
		);
	}//end auditReport()

	/**
	 * Render the report through docudesk.
	 *
	 * @param string      $runId  The PayrollRun.
	 * @param string|null $userId The acting user, or null for the system.
	 *
	 * @return array{status: string, runId: string, auditReport: array<string, mixed>, content?: string, error?: string}
	 *
	 * @throws RuntimeException When the report cannot be assembled.
	 */
	private function generated(string $runId, ?string $userId): array {
		$auditReport = $this->auditReport(runId: $runId);
		$template = $this->docudesk->selectTemplate(self::SLUG);
		if (($template['templateId'] ?? null) === null) {
			return ['status' => 'failed', 'runId' => $runId, 'auditReport' => $auditReport, 'error' => (string)($template['error'] ?? 'No docudesk template for ' . self::SLUG)];
		}

		$options = $this->docudesk->renderOptions(self::SLUG, $userId);
		$options['adHocData']['auditReport'] = $auditReport;
		$dataRefs = [['register' => self::REGISTER, 'schema' => 'PayrollRun', 'id' => $runId]];
		$rendered = $this->docudesk->documentService()->generateDocument($template['templateId'], $dataRefs, $options);

		return ['status' => 'generated', 'runId' => $runId, 'auditReport' => $auditReport, 'content' => (string)($rendered['content'] ?? '')];
	}//end generated()

	/**
	 * The render's period: from the run's creation to tomorrow.
	 *
	 * The engine narrows every section to a period on `_created`; the run and
	 * its payslips are all created between the run's creation and now.
	 *
	 * @param array<string, mixed> $run The PayrollRun object.
	 *
	 * @return ReportPeriod
	 */
	private function period(array $run): ReportPeriod {
		$created = (string)($run['@self']['created'] ?? '');
		$from = (preg_match('/^\d{4}-\d{2}-\d{2}/', $created) === 1 ? substr($created, 0, 10) : '2000-01-01');

		return new ReportPeriod(from: $from, to: gmdate('Y-m-d', time() + 86400));
	}//end period()
}//end class
