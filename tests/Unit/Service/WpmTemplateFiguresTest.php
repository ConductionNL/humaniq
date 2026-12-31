<?php

/**
 * Tests for WpmTemplateFigures.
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
use PHPUnit\Framework\TestCase;

/**
 * The business kilometres read out of a rendered `wpm-report` pivot.
 */
class WpmTemplateFiguresTest extends TestCase {

	/**
	 * A render with one pivot section, laid out as the engine's json writer does.
	 *
	 * @param array<int, string>              $modes   The row keys.
	 * @param array<int, string>              $fuels   The column keys.
	 * @param array<int, array<int, float>>   $cells   The values per row and column.
	 *
	 * @return array<string, mixed>
	 */
	private function render(array $modes, array $fuels, array $cells): array {
		$groups = [];
		$rows = [];
		foreach ($modes as $i => $mode) {
			$groups[] = ['key' => $mode, 'label' => ucfirst($mode), 'value' => array_sum($cells[$i])];
			$rows[] = array_merge([ucfirst($mode)], $cells[$i], [array_sum($cells[$i])]);
		}

		$rows[] = array_merge(['Total'], array_fill(0, count($fuels), 0), [null]);

		return ['version' => 1, 'sections' => [[
			'title' => WpmTemplateFigures::BUSINESS_SECTION,
			'type' => 'grouped',
			'groups' => $groups,
			'table' => ['columns' => array_merge(['transportMode'], $fuels, ['Total']), 'rows' => $rows],
		]]];
	}//end render()

	/**
	 * Every non-empty cell becomes a row, ordered by mode and then fuel type.
	 *
	 * @return void
	 */
	public function testEveryNonEmptyCellIsARowOrderedByModeThenFuel(): void {
		$figures = (new WpmTemplateFigures())->business(
			render: $this->render(modes: ['train', 'car'], fuels: ['gasoline', 'electric'], cells: [[0, 12.0], [100.04, 50.0]])
		);

		self::assertSame([
			['transportMode' => 'car', 'fuelType' => 'electric', 'km' => 50.0],
			['transportMode' => 'car', 'fuelType' => 'gasoline', 'km' => 100.0],
			['transportMode' => 'train', 'fuelType' => 'electric', 'km' => 12.0],
		], $figures['businessKm']);
		self::assertSame(162.0, $figures['totalBusinessKm']);
	}//end testEveryNonEmptyCellIsARowOrderedByModeThenFuel()

	/**
	 * A row without a transport mode is left out and an empty fuel type is null.
	 *
	 * @return void
	 */
	public function testARowWithoutAModeIsLeftOutAndAnEmptyFuelIsNull(): void {
		$figures = (new WpmTemplateFigures())->business(
			render: $this->render(modes: ['', 'bicycle'], fuels: [''], cells: [[40.0], [7.5]])
		);

		self::assertSame([['transportMode' => 'bicycle', 'fuelType' => null, 'km' => 7.5]], $figures['businessKm']);
		self::assertSame(7.5, $figures['totalBusinessKm']);
	}//end testARowWithoutAModeIsLeftOutAndAnEmptyFuelIsNull()

	/**
	 * A render without the business section gives no kilometres.
	 *
	 * @return void
	 */
	public function testARenderWithoutTheSectionGivesNoKilometres(): void {
		$figures = (new WpmTemplateFigures())->business(render: ['version' => 1, 'sections' => [['title' => 'Other', 'groups' => []]]]);

		self::assertSame(['businessKm' => [], 'totalBusinessKm' => 0.0], $figures);
	}//end testARenderWithoutTheSectionGivesNoKilometres()

	/**
	 * The commuting render reads like the business one, under its own section title.
	 *
	 * @return void
	 */
	public function testTheCommutingKilometresAreReadFromTheirOwnSection(): void {
		$render = $this->render(modes: ['car', 'bicycle'], fuels: ['gasoline'], cells: [[1000.04], [250.0]]);
		$render['sections'][0]['title'] = WpmTemplateFigures::COMMUTE_SECTION;

		$figures = (new WpmTemplateFigures())->commuting(render: $render);

		self::assertSame([
			['transportMode' => 'bicycle', 'fuelType' => 'gasoline', 'km' => 250.0],
			['transportMode' => 'car', 'fuelType' => 'gasoline', 'km' => 1000.0],
		], $figures['commuteKm']);
		self::assertSame(1250.0, $figures['totalCommuteKm']);
		self::assertSame(['commuteKm' => [], 'totalCommuteKm' => 0.0], (new WpmTemplateFigures())->commuting(render: ['sections' => []]));
	}//end testTheCommutingKilometresAreReadFromTheirOwnSection()

	/**
	 * The headcount is the metric section's value, and zero when the section is missing.
	 *
	 * @return void
	 */
	public function testTheHeadcountIsTheMetricValue(): void {
		$render = ['sections' => [['title' => WpmTemplateFigures::HEADCOUNT_SECTION, 'type' => 'metric', 'groups' => [['key' => 'headcount', 'value' => 42.0]]]]];

		self::assertSame(42, (new WpmTemplateFigures())->headcount(render: $render));
		self::assertSame(0, (new WpmTemplateFigures())->headcount(render: ['sections' => []]));
	}//end testTheHeadcountIsTheMetricValue()

	/**
	 * A listed row keeps its id, title and rounded kilometres; the engine's "Showing the first" note row is skipped.
	 *
	 * @return void
	 */
	public function testListedRecordsKeepIdTitleAndKilometres(): void {
		$render = ['sections' => [['title' => WpmTemplateFigures::BUSINESS_MISSING_SECTION, 'table' => ['columns' => ['id', 'title', 'Kilometres'], 'rows' => [
			['c-1', 'Trip a', 12.34],
			['c-2', '', 5],
			['Showing the first 2 of 3 objects (limit 2).'],
		]]]]];

		self::assertSame(
			[
				['schema' => 'Expense', 'id' => 'c-1', 'title' => 'Trip a', 'km' => 12.3],
				['schema' => 'Expense', 'id' => 'c-2', 'title' => null, 'km' => 5.0],
			],
			(new WpmTemplateFigures())->listed(render: $render, section: ['title' => WpmTemplateFigures::BUSINESS_MISSING_SECTION, 'schema' => 'Expense'])
		);
		self::assertSame([], (new WpmTemplateFigures())->listed(render: ['sections' => []], section: ['title' => WpmTemplateFigures::BUSINESS_MISSING_SECTION, 'schema' => 'Expense']));
	}//end testListedRecordsKeepIdTitleAndKilometres()

	/**
	 * A section without a kilometres column lists its records with zero kilometres.
	 *
	 * @return void
	 */
	public function testARecordWithoutAKilometresColumnListsZero(): void {
		$render = ['sections' => [['title' => WpmTemplateFigures::COMMUTE_MISSING_SECTION, 'table' => ['columns' => ['id', 'title'], 'rows' => [['a-1', 'Arrangement']]]]]];

		self::assertSame(
			[['schema' => 'CommuteArrangement', 'id' => 'a-1', 'title' => 'Arrangement', 'km' => 0.0]],
			(new WpmTemplateFigures())->listed(render: $render, section: ['title' => WpmTemplateFigures::COMMUTE_MISSING_SECTION, 'schema' => 'CommuteArrangement'])
		);
	}//end testARecordWithoutAKilometresColumnListsZero()
}//end class
