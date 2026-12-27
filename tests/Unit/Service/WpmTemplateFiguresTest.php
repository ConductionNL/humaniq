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
}//end class
