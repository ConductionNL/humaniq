<?php

/**
 * Parity of the `wpm-report` template with WpmReportService.
 *
 * Runs the old service over one fixture, then renders the shipped template over
 * the same objects the way OpenRegister's report engine does (the template's
 * filters and its parameter, the period on its date property, a sum grouped by
 * transport mode and fuel type, laid out as the engine's json writer lays out a
 * pivot section), reads it with WpmTemplateFigures and compares the business
 * kilometres. The render is done in the test because the engine does not run in
 * a unit test; it reads the template from the shipped register fragment, so a
 * change to the template's filters, period or grouping shows here.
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

use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Service\TravelAllowanceCalculator;
use OCA\Humaniq\Service\WpmReportService;
use OCA\Humaniq\Service\WpmTemplateFigures;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use OCA\Humaniq\Tests\Unit\Support\FakeSchemaMapper;
use PHPUnit\Framework\TestCase;

/**
 * Scenario: The template gives the same figures.
 */
class WpmReportTemplateParityTest extends TestCase {

	private const FRAGMENT = __DIR__ . '/../../../lib/Settings/register.d/hr-report-templates.json';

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
	 * The old service's report over the fixture.
	 *
	 * @return array<string, mixed>
	 */
	private function oldReport(): array {
		$store = new FakeObjectStore();
		foreach ($this->claims as $uuid => $claim) {
			$store->seed('Expense', $uuid, $claim);
		}

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$gateway = new HoursRegisterGateway(
			container: new FakeContainer([
				'OCA\OpenRegister\Service\ObjectService' => $store,
				'OCA\OpenRegister\Db\SchemaMapper' => new FakeSchemaMapper(),
			]),
			settingsService: $settings,
			orgResolution: new OrgResolutionService()
		);

		return (new WpmReportService(gateway: $gateway, calculator: new TravelAllowanceCalculator()))
			->compile(administrationId: 'ADM-001', year: 2026, userId: 'hr');
	}//end oldReport()

	/**
	 * The template rendered over the fixture for one administration and year, as the engine's json.
	 *
	 * @param string $administrationId The parameter value.
	 * @param int    $year             The calendar year the period covers.
	 *
	 * @return array<string, mixed>
	 */
	private function render(string $administrationId, int $year): array {
		$template = $this->template();
		$filters = $template['dataSource']['filters'];
		$dateField = $template['dateField'];
		$sections = [];
		foreach ($template['sections'] as $section) {
			$cells = [];
			foreach ($this->claims as $claim) {
				if ($this->passesFilters(claim: $claim, filters: $filters, parameters: ['administrationId' => $administrationId]) === false) {
					continue;
				}

				$date = substr((string)($claim[$dateField] ?? ''), 0, 10);
				if ($date < $year . '-01-01' || $date > $year . '-12-31') {
					continue;
				}

				$row = (string)($claim[$section['groupBy']] ?? '');
				$column = (string)($claim[$section['columnBy']] ?? '');
				$cells[$row][$column] = (($cells[$row][$column] ?? 0) + (float)($claim[$section['field']] ?? 0));
			}

			$sections[] = $this->pivotSection(section: $section, cells: $cells);
		}

		return ['version' => 1, 'sections' => $sections];
	}//end render()

	/**
	 * Whether a claim passes the template's filters, parameters bound.
	 *
	 * @param array<string, mixed> $claim      The claim.
	 * @param array<string, mixed> $filters    The template's data-source filters.
	 * @param array<string, mixed> $parameters The parameter values.
	 *
	 * @return bool
	 */
	private function passesFilters(array $claim, array $filters, array $parameters): bool {
		foreach ($filters as $field => $expected) {
			if (is_array($expected) === true && isset($expected['$param']) === true) {
				$expected = $parameters[$expected['$param']];
			}

			$value = ($claim[$field] ?? null);
			$ok = is_array($expected) === true ? in_array($value, $expected, true) : $value === $expected;
			if ($ok === false) {
				return false;
			}
		}

		return true;
	}//end matches()

	/**
	 * A pivot section as the engine's json writer lays it out.
	 *
	 * @param array<string, mixed>                $section The template section.
	 * @param array<string, array<string, float>> $cells   The sums per row and column key.
	 *
	 * @return array<string, mixed>
	 */
	private function pivotSection(array $section, array $cells): array {
		$columns = [];
		foreach ($cells as $byColumn) {
			$columns = array_values(array_unique(array_merge($columns, array_map('strval', array_keys($byColumn)))));
		}

		$groups = [];
		$rows = [];
		foreach ($cells as $row => $byColumn) {
			$total = array_sum($byColumn);
			$groups[] = ['key' => (string)$row, 'label' => (string)$row, 'value' => $total];
			$rows[] = array_merge([(string)$row], array_map(static fn (string $c): float|int => ($byColumn[$c] ?? 0), $columns), [$total]);
		}

		$rows[] = array_merge(['Total'], array_fill(0, count($columns), 0), [null]);

		return [
			'title' => $section['title'],
			'type' => $section['type'],
			'groups' => $groups,
			'table' => ['columns' => array_merge([$section['groupBy']], $columns, ['Total']), 'rows' => $rows],
		];
	}//end pivotSection()

	/**
	 * The template, rendered over the fixture, gives the old report's business kilometres and total.
	 *
	 * @return void
	 */
	public function testTheTemplateGivesTheSameBusinessKilometresAsTheOldReport(): void {
		$this->fixture();
		$old = $this->oldReport();

		$new = (new WpmTemplateFigures())->business(render: $this->render(administrationId: 'ADM-001', year: 2026));

		self::assertNotSame([], $old['businessKm']);
		self::assertSame($old['businessKm'], $new['businessKm']);
		self::assertSame($old['totalBusinessKm'], $new['totalBusinessKm']);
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
