<?php

/**
 * The WPM report takes its business kilometres from OpenRegister's report engine, not from its own aggregation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Service\WpmReportService;
use OCA\Humaniq\Service\WpmTemplateRender;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeReportEngine;
use OCA\Humaniq\Tests\Unit\Support\FakeSchemaMapper;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Compiling the report asks the engine for the installed `wpm-report` template and reports what it rendered.
 */
class WpmReportReadsEngineTest extends TestCase {

	/**
	 * The register double.
	 *
	 * @var FakeObjectStore
	 */
	private FakeObjectStore $store;

	/**
	 * Set up the fake register with one business claim.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new FakeObjectStore();
		$this->store->seed('Employee', 'emp-1', ['administrationId' => 'ADM-001', 'startDate' => '2020-01-01']);
		$this->store->seed(
			'Expense',
			'c-1',
			[
				'employeeId' => 'emp-1',
				'title' => 'Trip c-1',
				'category' => 'travel',
				'travelType' => 'business',
				'distanceKm' => 80,
				'status' => 'approved',
				'expenseDate' => '2026-06-10',
				'administrationId' => 'ADM-001',
				'transportMode' => 'car',
				'fuelType' => 'gasoline',
			]
		);
	}//end setUp()

	/**
	 * The service over the double register and the given engine.
	 *
	 * @param FakeReportEngine $engine The report engine double.
	 *
	 * @return WpmReportService
	 */
	private function service(FakeReportEngine $engine): WpmReportService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$gateway = new HoursRegisterGateway(
			container: new FakeContainer(
				[
					'OCA\OpenRegister\Service\ObjectService' => $this->store,
					'OCA\OpenRegister\Db\SchemaMapper' => new FakeSchemaMapper(),
				]
			),
			settingsService: $settings,
			orgResolution: new OrgResolutionService()
		);
		$render = new WpmTemplateRender(
			container: new FakeContainer(
				[
					'OCA\OpenRegister\Service\ObjectService' => $this->store,
					'OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator' => $engine,
				]
			)
		);

		return new WpmReportService(gateway: $gateway, engine: $render);
	}//end service()

	/**
	 * One compile makes one engine render of each of the three installed templates, as json, for the year, and reports its kilometres.
	 *
	 * @return void
	 */
	public function testCompileAsksTheEngineForTheTemplateAndReportsItsFigures(): void {
		FakeReportEngine::seedShippedTemplates($this->store);
		$calls = [];
		$engine = new class($this->store, $calls) extends FakeReportEngine {

			/**
			 * Build the recording double.
			 *
			 * @param FakeObjectStore $store The objects the template counts.
			 * @param array           $calls Receives one entry per render.
			 */
			public function __construct(FakeObjectStore $store, private array &$calls) {
				parent::__construct(store: $store);
			}//end __construct()

			/**
			 * Record the render, then answer as the double does.
			 *
			 * @param array<string, mixed> $template The template.
			 * @param ReportPeriod         $period   The period.
			 * @param string               $format   The format.
			 *
			 * @return array{mime: string, filename: string, bytes: string}
			 */
			public function generate(array $template, ReportPeriod $period, string $format): array {
				$this->calls[] = ['slug' => $template['slug'] ?? null, 'from' => $period->from, 'to' => $period->to, 'format' => $format];
				return parent::generate(template: $template, period: $period, format: $format);
			}//end generate()
		};

		$report = $this->service(engine: $engine)->compile(administrationId: 'ADM-001', year: 2026, userId: 'hr');

		self::assertSame(
			[
				['slug' => 'wpm-report', 'from' => '2026-01-01', 'to' => '2026-12-31', 'format' => 'json'],
				['slug' => 'wpm-commute-report', 'from' => '2026-01-01', 'to' => '2026-12-31', 'format' => 'json'],
				['slug' => 'wpm-headcount-report', 'from' => '2026-01-01', 'to' => '2026-12-31', 'format' => 'json'],
			],
			$calls
		);
		self::assertSame([['transportMode' => 'car', 'fuelType' => 'gasoline', 'km' => 80.0]], $report['businessKm']);
		self::assertSame(80.0, $report['totalBusinessKm']);
	}//end testCompileAsksTheEngineForTheTemplateAndReportsItsFigures()

	/**
	 * Without the installed template there is no report: the service has no aggregation of its own to fall back on.
	 *
	 * @return void
	 */
	public function testWithoutTheInstalledTemplateTheReportIsRefusedWhateverTheClaimsSay(): void {
		$service = $this->service(engine: new FakeReportEngine($this->store));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The report template wpm-report is not installed');

		$service->compile(administrationId: 'ADM-001', year: 2026, userId: 'hr');
	}//end testWithoutTheInstalledTemplateTheReportIsRefusedWhateverTheClaimsSay()
}
