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

use JsonSerializable;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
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
	 * OpenRegister's register and schema of report templates.
	 *
	 * @var string
	 */
	private const TEMPLATES = 'report-templates';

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
			$auditReport = $this->auditReport(runId: $runId);
			$template = $this->docudesk->selectTemplate(self::SLUG);
			if (($template['templateId'] ?? null) === null) {
				return ['status' => 'failed', 'runId' => $runId, 'auditReport' => $auditReport, 'error' => (string)($template['error'] ?? 'No docudesk template for ' . self::SLUG)];
			}

			$options = $this->docudesk->renderOptions(self::SLUG, $userId);
			$options['adHocData']['auditReport'] = $auditReport;
			$rendered = $this->docudesk->documentService()->generateDocument(
				$template['templateId'],
				[['register' => self::REGISTER, 'schema' => 'PayrollRun', 'id' => $runId]],
				$options
			);
		} catch (Throwable $e) {
			return ['status' => 'failed', 'runId' => $runId, 'error' => $e->getMessage()];
		}

		return ['status' => 'generated', 'runId' => $runId, 'auditReport' => $auditReport, 'content' => (string)($rendered['content'] ?? '')];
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
		$run = $this->toArray(row: $this->objectService()->find(id: $runId, options: new ObjectFindOptions(register: self::REGISTER, schema: 'PayrollRun')));
		if ($run === []) {
			throw new RuntimeException('Payroll run ' . $runId . ' was not found');
		}

		$payslips = array_map(fn (mixed $row): array => $this->toArray(row: $row), $this->rows(register: self::REGISTER, schema: 'Payslip', filters: ['payrollRunId' => $runId], limit: self::PAYSLIP_LIMIT));

		return (new PayrollAuditReportFigures())->report(render: $this->render(runId: $runId, run: $run), run: $run, payslips: array_values($payslips));
	}//end auditReport()

	/**
	 * The engine's json render of the template for the run, decoded.
	 *
	 * The engine narrows every section to a period on `_created`; the run and
	 * its payslips are all created between the run's creation and now.
	 *
	 * @param string               $runId The PayrollRun.
	 * @param array<string, mixed> $run   The PayrollRun object.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the template is not installed or the engine answers no json.
	 */
	private function render(string $runId, array $run): array {
		$template = (new ReportParameters())->bind(template: $this->template(), values: ['payrollRunId' => $runId]);
		$created = (string)($run['@self']['created'] ?? '');
		$from = (preg_match('/^\d{4}-\d{2}-\d{2}/', $created) === 1 ? substr($created, 0, 10) : '2000-01-01');
		$period = new ReportPeriod(from: $from, to: gmdate('Y-m-d', time() + 86400));
		$generator = $this->container->get(ReportTemplateGenerator::class);
		if (($generator instanceof ReportTemplateGenerator) === false) {
			throw new RuntimeException('OpenRegister\'s report engine is not available');
		}

		$rendered = $generator->generate(template: $template, period: $period, format: 'json');
		$document = json_decode((string)($rendered['bytes'] ?? ''), true);
		if (is_array($document) === false) {
			throw new RuntimeException('The report engine answered no json for the template ' . self::SLUG);
		}

		return $document;
	}//end render()

	/**
	 * The installed template's data.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the template is not installed.
	 */
	private function template(): array {
		$template = $this->first(rows: $this->rows(register: self::TEMPLATES, schema: self::TEMPLATES, filters: ['slug' => self::SLUG], limit: 1));
		if (($template['slug'] ?? null) !== self::SLUG) {
			throw new RuntimeException('The report template ' . self::SLUG . ' is not installed; reimport the humaniq register');
		}

		return $template;
	}//end template()

	/**
	 * Objects as the object service answers them.
	 *
	 * @param string               $register The register.
	 * @param string               $schema   The schema.
	 * @param array<string, mixed> $filters  The filters.
	 * @param int                  $limit    The most rows.
	 *
	 * @return array<int|string, mixed>
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 */
	private function rows(string $register, string $schema, array $filters, int $limit): array {
		$rows = $this->objectService()
			->setRegister($register)
			->setSchema($schema)
			->findAll(['filters' => $filters, 'limit' => $limit]);

		return (is_array($rows) === true ? $rows : []);
	}//end rows()

	/**
	 * OpenRegister's object service.
	 *
	 * @return mixed
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 */
	private function objectService(): mixed {
		if (class_exists('OCA\OpenRegister\Service\ObjectService') === false) {
			throw new RuntimeException('OpenRegister is not available to render the template ' . self::SLUG);
		}

		return $this->container->get('OCA\OpenRegister\Service\ObjectService');
	}//end objectService()

	/**
	 * The first row as an array, or an empty array.
	 *
	 * @param array<int|string, mixed> $rows The rows.
	 *
	 * @return array<string, mixed>
	 */
	private function first(array $rows): array {
		foreach ($rows as $row) {
			return $this->toArray(row: $row);
		}

		return [];
	}//end first()

	/**
	 * A row of the object service as an array.
	 *
	 * @param mixed $row An array, or an object entity.
	 *
	 * @return array<string, mixed>
	 */
	private function toArray(mixed $row): array {
		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$row = $row->getObject();
		} else if ($row instanceof JsonSerializable) {
			$row = $row->jsonSerialize();
		}

		return (is_array($row) === true ? $row : []);
	}//end toArray()
}//end class
