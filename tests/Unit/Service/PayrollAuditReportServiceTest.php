<?php

/**
 * Tests for PayrollAuditReportService.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\DocudeskTemplates;
use OCA\Humaniq\Service\PayrollAuditReportFigures;
use OCA\Humaniq\Service\PayrollAuditReportService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Scenarios: A report assembles the full provenance picture; Absent docudesk degrades, never throws.
 */
class PayrollAuditReportServiceTest extends TestCase {

	/**
	 * What docudesk was asked to render.
	 *
	 * @var array<string, mixed>
	 */
	private array $rendered = [];

	/**
	 * What the engine was asked: the template and the period.
	 *
	 * @var array<string, mixed>
	 */
	private array $asked = [];

	/**
	 * A store with the shipped template, a calculated run and its three payslips.
	 *
	 * @return FakeObjectStore
	 */
	private function store(): FakeObjectStore {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-report-templates.json'), true, 512, JSON_THROW_ON_ERROR);
		$templates = array_column($fragment['components']['objects'], null, 'slug');
		$template = $templates[PayrollAuditReportService::SLUG];
		unset($template['@self']);

		$store = new FakeObjectStore();
		$store->seed('report-templates', 'tpl-audit', $template);
		$store->seed('PayrollRun', 'run-1', ['period' => '2026-11', 'status' => 'calculated', 'engineVersion' => 'nl-2026@3.2.0', 'calculatedAt' => '2026-11-25T10:00:00+00:00']);
		foreach (['ps-1', 'ps-2', 'ps-3'] as $index => $id) {
			$store->seed('Payslip', $id, ['payrollRunId' => 'run-1', 'employeeId' => 'emp-' . ($index + 1), 'engineInputSnapshot' => '{"grossMonthlySalaryCents":' . (300000 + $index) . '}']);
		}

		$store->seed('Payslip', 'ps-other', ['payrollRunId' => 'run-2', 'employeeId' => 'emp-9', 'engineInputSnapshot' => '{}']);

		return $store;
	}//end store()

	/**
	 * An engine double answering both chain sections as verified.
	 *
	 * @return ReportTemplateGenerator
	 */
	private function engine(): ReportTemplateGenerator {
		$json = (string)json_encode(['version' => 1, 'sections' => [
			['title' => 'Payslips in the run', 'type' => 'total', 'groups' => [['key' => 'total', 'value' => 3]]],
			['title' => PayrollAuditReportFigures::PAYSLIP_CHAIN, 'type' => 'audit-chain', 'auditChain' => ['valid' => true, 'entriesVerified' => 6, 'brokenAt' => null, 'range' => ['from' => 3, 'to' => 30]]],
			['title' => PayrollAuditReportFigures::RUN_CHAIN, 'type' => 'audit-chain', 'auditChain' => ['valid' => true, 'entriesVerified' => 2, 'brokenAt' => null, 'range' => ['from' => 1, 'to' => 31]]],
		]]);
		$generator = $this->createMock(ReportTemplateGenerator::class);
		$generator->method('generate')->willReturnCallback(
			function (array $template, ReportPeriod $period, string $format) use ($json): array {
				$this->asked = ['template' => $template, 'format' => $format, 'to' => $period->to];
				return ['mime' => 'application/json', 'filename' => 'audit.json', 'bytes' => $json];
			}
		);

		return $generator;
	}//end engine()

	/**
	 * A docudesk double whose document service records the render call.
	 *
	 * @return object
	 */
	private function documentService(): object {
		$test = $this;
		return new class($test) {
			/**
			 * @param PayrollAuditReportServiceTest $test The test recording the call.
			 */
			public function __construct(private PayrollAuditReportServiceTest $test) {
			}

			/**
			 * @param string $templateId The template.
			 * @param array<int, mixed> $dataRefs The data references.
			 * @param array<string, mixed> $options The options.
			 *
			 * @return array<string, mixed>
			 */
			public function generateDocument(string $templateId, array $dataRefs, array $options): array {
				$this->test->record(['templateId' => $templateId, 'dataRefs' => $dataRefs, 'options' => $options]);
				return ['content' => '%PDF-audit'];
			}
		};
	}//end documentService()

	/**
	 * Record a docudesk render call.
	 *
	 * @param array<string, mixed> $call The call.
	 *
	 * @return void
	 */
	public function record(array $call): void {
		$this->rendered = $call;
	}//end record()

	/**
	 * The service over a container; docudesk's template id comes from the settings.
	 *
	 * @param array<string, mixed> $services The container's services.
	 *
	 * @return PayrollAuditReportService
	 */
	private function service(array $services): PayrollAuditReportService {
		$container = new FakeContainer($services);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getDocumentsTemplateId')->willReturn('tpl-docudesk-audit');
		$settings->method('getDocumentsEmployerBlock')->willReturn([]);

		return new PayrollAuditReportService(container: $container, docudesk: new DocudeskTemplates($container, $settings));
	}//end service()

	/**
	 * Scenario: A report assembles the full provenance picture.
	 *
	 * @return void
	 */
	public function testAReportAssemblesTheFullProvenancePicture(): void {
		$result = $this->service([
			'OCA\OpenRegister\Service\ObjectService' => $this->store(),
			ReportTemplateGenerator::class => $this->engine(),
			'OCA\Filinq\Service\DocumentService' => $this->documentService(),
			'OCA\Filinq\Service\TemplateService' => new \stdClass(),
		])->request(runId: 'run-1', userId: 'admin');

		self::assertSame('generated', $result['status']);
		$report = $result['auditReport'];
		self::assertSame(['ps-1', 'ps-2', 'ps-3'], array_column($report['payslips'], 'payslipId'));
		self::assertSame(['nl-2026@3.2.0'], array_values(array_unique(array_column($report['payslips'], 'engineVersion'))));
		self::assertSame(['2026-11-25T10:00:00+00:00'], array_values(array_unique(array_column($report['payslips'], 'calculatedAt'))));
		self::assertSame('{"grossMonthlySalaryCents":300001}', $report['payslips'][1]['engineInputSnapshot']);
		self::assertTrue($report['chainVerification']['valid']);
		self::assertSame(['entries' => 6, 'range' => ['from' => 3, 'to' => 30]], $report['auditTrail']['payslips']);

		// The engine rendered the shipped template for this run, as json.
		self::assertSame(PayrollAuditReportService::SLUG, $this->asked['template']['slug']);
		self::assertSame('run-1', $this->asked['template']['dataSource']['filters']['payrollRunId']);
		self::assertSame('json', $this->asked['format']);

		// Docudesk rendered the document for the run, with the report as its data.
		self::assertSame('tpl-docudesk-audit', $this->rendered['templateId']);
		self::assertSame([['register' => 'humaniq', 'schema' => 'PayrollRun', 'id' => 'run-1']], $this->rendered['dataRefs']);
		self::assertSame($report, $this->rendered['options']['adHocData']['auditReport']);
		self::assertSame('%PDF-audit', $result['content']);
	}//end testAReportAssemblesTheFullProvenancePicture()

	/**
	 * Scenario: Absent docudesk degrades, never throws.
	 *
	 * @return void
	 */
	public function testAbsentDocudeskDegradesNeverThrows(): void {
		$store = $this->store();
		$result = $this->service([
			'OCA\OpenRegister\Service\ObjectService' => $store,
			ReportTemplateGenerator::class => $this->engine(),
		])->request(runId: 'run-1');

		self::assertSame(['status' => PayrollAuditReportService::SKIPPED_NO_DOCUDESK, 'runId' => 'run-1'], $result);
		self::assertSame([], $this->asked, 'nothing is rendered without docudesk');
	}//end testAbsentDocudeskDegradesNeverThrows()

	/**
	 * A run that does not exist fails the request with a reason, without throwing.
	 *
	 * @return void
	 */
	public function testAMissingRunFailsWithAReason(): void {
		$result = $this->service([
			'OCA\OpenRegister\Service\ObjectService' => $this->store(),
			ReportTemplateGenerator::class => $this->engine(),
			'OCA\Filinq\Service\DocumentService' => $this->documentService(),
			'OCA\Filinq\Service\TemplateService' => new \stdClass(),
		])->request(runId: 'run-missing');

		self::assertSame('failed', $result['status']);
		self::assertStringContainsString('run-missing was not found', $result['error']);
		self::assertSame([], $this->rendered);
	}//end testAMissingRunFailsWithAReason()
}//end class
