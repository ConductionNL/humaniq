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
	 * The title of the `wpm-commute-report` section with the commuting kilometres.
	 *
	 * @var string
	 */
	public const COMMUTE_SECTION = 'Commuting kilometres per transport mode and fuel type';

	/**
	 * The title of the `wpm-headcount-report` section with the people employed during the year.
	 *
	 * @var string
	 */
	public const HEADCOUNT_SECTION = 'People employed during the year';

	/**
	 * The title of the `wpm-report` section listing business trips without a transport mode.
	 *
	 * @var string
	 */
	public const BUSINESS_MISSING_SECTION = 'Business trips without a transport mode';

	/**
	 * The title of the `wpm-commute-report` section listing arrangements without a transport mode.
	 *
	 * @var string
	 */
	public const COMMUTE_MISSING_SECTION = 'Commuting arrangements without a transport mode';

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
	 * The commuting kilometre rows and their total from a json render of `wpm-commute-report`.
	 *
	 * @param array<string, mixed> $render The decoded json render of `wpm-commute-report`.
	 *
	 * @return array{commuteKm: list<array{transportMode: string, fuelType: string|null, km: float}>, totalCommuteKm: float}
	 *
	 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
	 */
	public function commuting(array $render): array {
		$rows = $this->rows(section: $this->section(render: $render, title: self::COMMUTE_SECTION));

		return [
			'commuteKm' => $rows,
			'totalCommuteKm' => round(array_sum(array_column($rows, 'km')), 1),
		];
	}//end commuting()

	/**
	 * The number of people employed on at least one day of the year, from a json render of `wpm-headcount-report`.
	 *
	 * @param array<string, mixed> $render The decoded json render of `wpm-headcount-report`.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
	 */
	public function headcount(array $render): int {
		$section = $this->section(render: $render, title: self::HEADCOUNT_SECTION);
		$group = (array)(((array)($section['groups'] ?? []))[0] ?? []);

		return (int)round((float)($group['value'] ?? 0));
	}//end headcount()

	/**
	 * The records a `rows` section lists: each row's id, title and, when the section has a third column, its kilometres.
	 *
	 * @param array<string, mixed>   $render  The decoded json render.
	 * @param array{title: string, schema: string} $section The title of the rows section and the record type it lists, kept on every entry.
	 *
	 * @return list<array{schema: string, id: string, title: string|null, km: float}>
	 *
	 * @spec openspec/changes/wpm-report-template/specs/expenses-travel-calculation/spec.md#requirement-the-wpm-report-is-a-report-template-on-openregisters-engine
	 */
	public function listed(array $render, array $section): array {
		$rows = (array)($this->section(render: $render, title: $section['title'])['table']['rows'] ?? []);
		$entries = array_map(fn (mixed $row): ?array => $this->entry(row: $row, schema: $section['schema']), $rows);

		return array_values(array_filter($entries));
	}//end listed()

	/**
	 * One listed record, or null for a row that is not a record (the engine's "Showing the first" note).
	 *
	 * @param mixed  $row    The table row.
	 * @param string $schema The record type.
	 *
	 * @return array{schema: string, id: string, title: string|null, km: float}|null
	 */
	private function entry(mixed $row, string $schema): ?array {
		if (is_array($row) === false || count($row) < 2) {
			return null;
		}

		$name = trim((string)$row[1]);
		return [
			'schema' => $schema,
			'id' => (string)$row[0],
			'title' => ($name === '' ? null : $name),
			'km' => (is_numeric($row[2] ?? null) === true ? round((float)$row[2], 1) : 0.0),
		];
	}//end entry()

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
				$line = array_slice((array)$tableRows[$index], 1, count($columns));
				$result = array_merge($result, $this->cells(mode: $mode, kmByFuel: array_map(null, $columns, array_pad($line, count($columns), 0))));
			}
		}

		ksort($result);
		return array_values($result);
	}//end rows()

	/**
	 * The non-empty cells of one table row, keyed by mode and fuel type.
	 *
	 * @param string                   $mode     The row's transport mode.
	 * @param array<int, array{0: mixed, 1: mixed}> $kmByFuel Each column's fuel type and kilometres.
	 *
	 * @return array<string, array{transportMode: string, fuelType: string|null, km: float}>
	 */
	private function cells(string $mode, array $kmByFuel): array {
		$cells = [];
		foreach ($kmByFuel as [$fuel, $value]) {
			$km = (float)$value;
			$fuel = trim((string)$fuel);
			if ($km !== 0.0) {
				$cells[$mode . '|' . $fuel] = ['transportMode' => $mode, 'fuelType' => ($fuel === '' ? null : $fuel), 'km' => round($km, 1)];
			}
		}

		return $cells;
	}//end cells()
}//end class
