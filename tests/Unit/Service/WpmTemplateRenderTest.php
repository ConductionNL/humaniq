<?php

/**
 * Tests for WpmTemplateRender.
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
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Scenario: The screen and the route read the engine.
 */
class WpmTemplateRenderTest extends TestCase {

	/**
	 * What the engine double was asked: the template, the period and the format.
	 *
	 * @var array<string, mixed>
	 */
	private array $asked = [];

	/**
	 * A render over a store and an engine double that answers the given json.
	 *
	 * @param FakeObjectStore $store The object store.
	 * @param string          $json  The engine's answer.
	 *
	 * @return WpmTemplateRender
	 */
	private function render(FakeObjectStore $store, string $json): WpmTemplateRender {
		$generator = $this->createMock(ReportTemplateGenerator::class);
		$generator->method('generate')->willReturnCallback(
			function (array $template, ReportPeriod $period, string $format) use ($json): array {
				$this->asked = ['template' => $template, 'from' => $period->from, 'to' => $period->to, 'format' => $format];
				return ['mime' => 'application/json', 'filename' => 'wpm.json', 'bytes' => $json];
			}
		);

		return new WpmTemplateRender(container: new FakeContainer([
			'OCA\OpenRegister\Service\ObjectService' => $store,
			ReportTemplateGenerator::class => $generator,
		]));
	}//end render()

	/**
	 * A store holding the template as the register fragment ships it.
	 *
	 * @return FakeObjectStore
	 */
	private function storeWithTemplate(): FakeObjectStore {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-report-templates.json'), true, 512, JSON_THROW_ON_ERROR);
		$store = new FakeObjectStore();
		$template = $fragment['components']['objects'][0];
		unset($template['@self']);
		$store->seed('report-templates', 'tpl-1', $template);

		return $store;
	}//end storeWithTemplate()

	/**
	 * The template is rendered as json for the administration over the calendar year.
	 *
	 * @return void
	 */
	public function testTheTemplateRendersForTheAdministrationOverTheYear(): void {
		$json = (string)json_encode(['version' => 1, 'sections' => [[
			'title' => WpmTemplateFigures::BUSINESS_SECTION,
			'groups' => [['key' => 'car', 'value' => 80.0]],
			'table' => ['columns' => ['transportMode', 'electric', 'Total'], 'rows' => [['car', 80.0, 80.0], ['Total', 80.0, null]]],
		]]]);

		$figures = $this->render(store: $this->storeWithTemplate(), json: $json)->business(administrationId: 'ADM-001', year: 2026);

		self::assertSame(['businessKm' => [['transportMode' => 'car', 'fuelType' => 'electric', 'km' => 80.0]], 'totalBusinessKm' => 80.0], $figures);
		self::assertSame(['2026-01-01', '2026-12-31', 'json'], [$this->asked['from'], $this->asked['to'], $this->asked['format']]);
		self::assertSame('ADM-001', $this->asked['template']['dataSource']['filters']['administrationId']);
		self::assertSame(WpmTemplateRender::SLUG, $this->asked['template']['slug']);
	}//end testTheTemplateRendersForTheAdministrationOverTheYear()

	/**
	 * Without the installed template the render refuses, naming the template.
	 *
	 * @return void
	 */
	public function testAMissingTemplateIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('wpm-report is not installed');

		$this->render(store: new FakeObjectStore(), json: '{}')->business(administrationId: 'ADM-001', year: 2026);
	}//end testAMissingTemplateIsRefused()

	/**
	 * An engine answer that is not json is refused.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNotJsonIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no json');

		$this->render(store: $this->storeWithTemplate(), json: 'not json')->render(administrationId: 'ADM-001', year: 2026);
	}//end testAnAnswerThatIsNotJsonIsRefused()

	/**
	 * A store holding every template the register fragment ships.
	 *
	 * @return FakeObjectStore
	 */
	private function storeWithAllTemplates(): FakeObjectStore {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-report-templates.json'), true, 512, JSON_THROW_ON_ERROR);
		$store = new FakeObjectStore();
		foreach ($fragment['components']['objects'] as $index => $template) {
			unset($template['@self']);
			$store->seed('report-templates', 'tpl-' . $index, $template);
		}

		return $store;
	}//end storeWithAllTemplates()

	/**
	 * The commuting kilometres render the commuting template, not the business one.
	 *
	 * @return void
	 */
	public function testTheCommutingKilometresRenderTheCommutingTemplate(): void {
		$json = (string)json_encode(['version' => 1, 'sections' => [[
			'title' => WpmTemplateFigures::COMMUTE_SECTION,
			'groups' => [['key' => 'car', 'value' => 640.0]],
			'table' => ['columns' => ['transportMode', 'gasoline', 'Total'], 'rows' => [['car', 640.0, 640.0], ['Total', 640.0, null]]],
		]]]);

		$figures = $this->render(store: $this->storeWithAllTemplates(), json: $json)->commuting(administrationId: 'ADM-001', year: 2026);

		self::assertSame(['commuteKm' => [['transportMode' => 'car', 'fuelType' => 'gasoline', 'km' => 640.0]], 'totalCommuteKm' => 640.0], $figures);
		self::assertSame(WpmTemplateRender::COMMUTE_SLUG, $this->asked['template']['slug']);
		self::assertSame('CommuteArrangement', $this->asked['template']['dataSource']['schema']);
	}//end testTheCommutingKilometresRenderTheCommutingTemplate()

	/**
	 * The headcount renders the headcount template and reads the metric value.
	 *
	 * @return void
	 */
	public function testTheHeadcountRendersTheHeadcountTemplate(): void {
		$json = (string)json_encode(['version' => 1, 'sections' => [['title' => WpmTemplateFigures::HEADCOUNT_SECTION, 'groups' => [['key' => 'headcount', 'value' => 37.0]]]]]);

		$count = $this->render(store: $this->storeWithAllTemplates(), json: $json)->headcount(administrationId: 'ADM-001', year: 2026);

		self::assertSame(37, $count);
		self::assertSame(WpmTemplateRender::HEADCOUNT_SLUG, $this->asked['template']['slug']);
		self::assertSame('Employee', $this->asked['template']['dataSource']['schema']);
	}//end testTheHeadcountRendersTheHeadcountTemplate()
}//end class
