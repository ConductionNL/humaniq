<?php

/**
 * Humaniq WpmTemplateFigures
 *
 * Reads the business kilometres of the WPM report out of the engine's json
 * render of the report template `wpm-report`. The template's `businessKm`
 * section is a pivot: one row per transport mode, one column per fuel type,
 * the summed kilometres in each cell. This class turns that table into the
 * report's own rows (transport mode, fuel type, kilometres) and its total.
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
 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * The business kilometres of a rendered `wpm-report` template.
 *
 * A row without a transport mode is left out, as the report lists those trips
 * instead of counting them. A fuel type column with an empty key is a trip
 * without a fuel type, reported as null. Each cell is rounded once to one
 * decimal, and the total is the rounded sum of the kept cells.
 *
 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
 */
final class WpmTemplateFigures {

	/**
	 * The title of the template section with the business kilometres.
	 *
	 * The engine's json output names a section by its title, not by its key.
	 *
	 * @var string
	 */
	public const BUSINESS_SECTION = 'Business kilometres per transport mode and fuel type';

	/**
	 * The business kilometre rows and their total from a json render.
	 *
	 * @param array<string, mixed> $render The decoded json render of `wpm-report`.
	 *
	 * @return array{businessKm: list<array{transportMode: string, fuelType: string|null, km: float}>, totalBusinessKm: float}
	 *
	 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
	 */
	public function business(array $render): array {
		$rows = $this->rows(section: $this->section(render: $render, title: self::BUSINESS_SECTION));

		return [
			'businessKm' => $rows,
			'totalBusinessKm' => round(array_sum(array_column($rows, 'km')), 1),
		];
	}//end business()

	/**
	 * The section with the given title, or an empty section.
	 *
	 * @param array<string, mixed> $render The decoded json render.
	 * @param string               $title  The section title.
	 *
	 * @return array<string, mixed>
	 */
	private function section(array $render, string $title): array {
		foreach ((array)($render['sections'] ?? []) as $section) {
			if (is_array($section) === true && ($section['title'] ?? null) === $title) {
				return $section;
			}
		}

		return [];
	}//end section()

	/**
	 * The report rows of a pivot section, ordered by mode and then fuel type.
	 *
	 * The table's rows follow the section's groups, so row i belongs to the
	 * transport mode of group i; its first and last cells are the label and
	 * the row total, and the table's last row is the column totals.
	 *
	 * @param array<string, mixed> $section The rendered pivot section.
	 *
	 * @return list<array{transportMode: string, fuelType: string|null, km: float}>
	 */
	private function rows(array $section): array {
		$columns = array_slice((array)($section['table']['columns'] ?? []), 1, -1);
		$tableRows = array_values((array)($section['table']['rows'] ?? []));
		$result = [];
		foreach (array_values((array)($section['groups'] ?? [])) as $index => $group) {
			$mode = trim((string)(is_array($group) === true ? ($group['key'] ?? '') : ''));
			if ($mode !== '' && isset($tableRows[$index]) === true) {
				$result = array_merge($result, $this->cells(mode: $mode, line: (array)$tableRows[$index], columns: $columns));
			}
		}

		ksort($result);
		return array_values($result);
	}//end rows()

	/**
	 * The non-empty cells of one table row, keyed by mode and fuel type.
	 *
	 * The row's first cell is its label; the cells after it follow the columns.
	 *
	 * @param string            $mode    The row's transport mode.
	 * @param array<int, mixed> $line    The table row.
	 * @param array<int, mixed> $columns The fuel type of each column.
	 *
	 * @return array<string, array{transportMode: string, fuelType: string|null, km: float}>
	 */
	private function cells(string $mode, array $line, array $columns): array {
		$cells = [];
		foreach (array_values($columns) as $position => $fuel) {
			$km = (float)($line[$position + 1] ?? 0);
			$fuel = trim((string)$fuel);
			if ($km !== 0.0) {
				$cells[$mode . '|' . $fuel] = ['transportMode' => $mode, 'fuelType' => ($fuel === '' ? null : $fuel), 'km' => round($km, 1)];
			}
		}

		return $cells;
	}//end cells()
}//end class
