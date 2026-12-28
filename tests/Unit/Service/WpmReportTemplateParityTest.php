<?php

/**
 * Parity of the `wpm-report` template with WpmReportService.
 *
 * Compares the business kilometres the old service compiled for one fixture
 * (kept as figures) with the shipped template, loaded from the register
 * fragment and rendered by WpmTemplateRender over the same objects. The engine
 * does not run in a unit test, so FakeReportEngine does what it does for this
 * template (filters with the parameter bound, the period on the date property,
 * a sum per transport mode with a column per fuel type, the json writer's
 * pivot layout). A change to the template's filters, period or grouping
 * shows here.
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
 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\WpmTemplateFigures;
use OCA\Humaniq\Service\WpmTemplateRender;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeReportEngine;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Scenario: The template gives the same figures.
 */
class WpmReportTemplateParityTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/hr-report-templates.json';

	/**
	 * The business kilometres the old WpmReportService (humaniq main at e2b4bf63,
	 * before this change) compiled for this fixture, ADM-001 in 2026. Kept as
	 * figures so the parity holds after the old aggregation code is removed.
	 *
	 * @var list<array{transportMode: string, fuelType: string|null, km: float}>
	 */
	private const OLD_BUSINESS_KM = [
		['transportMode' => 'bicycle', 'fuelType' => null, 'km' => 12.4],
		['transportMode' => 'car', 'fuelType' => 'electric', 'km' => 220.0],
		['transportMode' => 'car', 'fuelType' => 'gasoline', 'km' => 149.8],
		['transportMode' => 'train', 'fuelType' => null, 'km' => 310.0],
	];

	/**
	 * The old service's total business kilometres for this fixture.
	 *
	 * @var float
	 */
	private const OLD_TOTAL_BUSINESS_KM = 692.2;

	/**
	 * The fixture's expense claims.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $claims = [];

	/**
	 * The shipped `wpm-report` template.
	 *
	 * @return array<string, mixed>
	 */
	private function template(): array {
		$fragment = json_decode((string)file_get_contents(self::FRAGMENT), true, 512, JSON_THROW_ON_ERROR);
		foreach ($fragment['components']['objects'] as $object) {
			if (($object['slug'] ?? null) === 'wpm-report') {
				return $object;
			}
		}

		self::fail('The register fragment ships no wpm-report template.');
	}//end template()

	/**
	 * One expense claim of the fixture.
	 *
	 * @param string               $uuid  The claim id.
	 * @param array<string, mixed> $claim The fields on top of a counted business trip.
	 *
	 * @return void
	 */
	private function claim(string $uuid, array $claim): void {
		$this->claims[$uuid] = array_merge(
			['employeeId' => 'emp-1', 'title' => 'Trip ' . $uuid, 'category' => 'travel', 'travelType' => 'business', 'status' => 'approved', 'expenseDate' => '2026-06-10', 'administrationId' => 'ADM-001'],
			$claim
		);
	}//end claim()

	/**
	 * The fixture: counted trips over three modes and fuels, and every kind of trip the report leaves out.
	 *
	 * @return void
	 */
	private function fixture(): void {
		$this->claim('car-1', ['distanceKm' => 100.25, 'transportMode' => 'car', 'fuelType' => 'gasoline']);
		$this->claim('car-2', ['distanceKm' => 49.5, 'transportMode' => 'car', 'fuelType' => 'gasoline', 'status' => 'reimbursed']);
		$this->claim('car-ev', ['distanceKm' => 220, 'transportMode' => 'car', 'fuelType' => 'electric', 'expenseDate' => '2026-01-01']);
		$this->claim('train', ['distanceKm' => 310, 'transportMode' => 'train', 'expenseDate' => '2026-12-31']);
		$this->claim('bike', ['distanceKm' => 12.4, 'transportMode' => 'bicycle', 'fuelType' => '']);
		$this->claim('no-mode', ['distanceKm' => 40]);
		$this->claim('submitted', ['distanceKm' => 999, 'transportMode' => 'car', 'fuelType' => 'gasoline', 'status' => 'submitted']);
		$this->claim('last-year', ['distanceKm' => 999, 'transportMode' => 'car', 'fuelType' => 'gasoline', 'expenseDate' => '2025-12-31']);
		$this->claim('next-year', ['distanceKm' => 999, 'transportMode' => 'car', 'fuelType' => 'gasoline', 'expenseDate' => '2027-01-01']);
		$this->claim('commute-claim', ['distanceKm' => 999, 'transportMode' => 'car', 'fuelType' => 'gasoline', 'travelType' => 'commute']);
		$this->claim('meal', ['distanceKm' => 999, 'transportMode' => 'car', 'fuelType' => 'gasoline', 'category' => 'meal']);
		$this->claim('other-admin', ['distanceKm' => 999, 'transportMode' => 'car', 'fuelType' => 'gasoline', 'administrationId' => 'ADM-002']);
	}//end fixture()

	/**
	 * The template, rendered over the fixture, gives the old report's business kilometres and total.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheSameBusinessKilometresAsTheOldReport(): void {
		$this->fixture();
		$store = new FakeObjectStore();
		FakeReportEngine::seedShippedTemplates($store);
		foreach ($this->claims as $uuid => $claim) {
			$store->seed('Expense', $uuid, $claim);
		}

		$render = new WpmTemplateRender(container: new FakeContainer([
			'OCA\OpenRegister\Service\ObjectService' => $store,
			ReportTemplateGenerator::class => new FakeReportEngine($store),
		]));
		$new = $render->business(administrationId: 'ADM-001', year: 2026);

		self::assertSame(self::OLD_BUSINESS_KM, $new['businessKm']);
		self::assertSame(self::OLD_TOTAL_BUSINESS_KM, $new['totalBusinessKm']);
	}//end testTheTemplateGivesTheSameBusinessKilometresAsTheOldReport()

	/**
	 * The shipped template counts what the old service counted: its filters, date property and grouping.
	 *
	 * @return void
	 */
	public function testTheTemplateSumsInsidePeriodAndGroupBy(): void {
		$template = $this->template();

		self::assertSame('expenseDate', $template['dateField']);
		self::assertSame(['administrationId' => ['$param' => 'administrationId'], 'category' => 'travel', 'travelType' => 'business', 'status' => ['approved', 'reimbursed']], $template['dataSource']['filters']);
		self::assertSame(['transportMode', 'fuelType', 'sum', 'distanceKm'], [$template['sections'][0]['groupBy'], $template['sections'][0]['columnBy'], $template['sections'][0]['metric'], $template['sections'][0]['field']]);
		self::assertSame(WpmTemplateFigures::BUSINESS_SECTION, $template['sections'][0]['title']);
		self::assertSame(['register' => 'report-templates', 'schema' => 'report-templates', 'slug' => 'wpm-report'], $template['@self']);
	}//end testTheTemplateSumsInsidePeriodAndGroupBy()
}//end class
