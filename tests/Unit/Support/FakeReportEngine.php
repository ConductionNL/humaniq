<?php

/**
 * A report engine double that renders a template over a FakeObjectStore.
 *
 * It does what OpenRegister's ReportTemplateGenerator does for the sections
 * humaniq's templates use: the data source's filters (parameters already
 * bound; a list value means one of), the period on the template's date
 * property, and a grouped section summed per `groupBy` with a column per
 * `columnBy`, laid out as the engine's json writer lays out a pivot section
 * (groups per row key; a table whose columns are the row field, the column
 * keys and Total, and whose last row holds the column totals).
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;

/**
 * Renders a report template's pivot sections over the fake store, as json.
 */
class FakeReportEngine extends ReportTemplateGenerator {

	/**
	 * Build the double over a store.
	 *
	 * @param FakeObjectStore $store The objects the template counts.
	 */
	public function __construct(private readonly FakeObjectStore $store) {
	}//end __construct()

	/**
	 * Seed the report templates humaniq's register fragment ships into the store.
	 *
	 * @param FakeObjectStore $store The store.
	 *
	 * @return void
	 */
	public static function seedShippedTemplates(FakeObjectStore $store): void {
		$fragment = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/hr-report-templates.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach ($fragment['components']['objects'] as $template) {
			$schema = (string)$template['@self']['schema'];
			$slug = (string)$template['@self']['slug'];
			unset($template['@self']);
			$store->seed($schema, 'template-' . $slug, $template);
		}
	}//end seedShippedTemplates()

	/**
	 * Render the template over the period as json.
	 *
	 * @param array<string, mixed> $template The template, parameters bound.
	 * @param ReportPeriod         $period   The period.
	 * @param string               $format   The format; json is answered for any.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 */
	public function generate(array $template, ReportPeriod $period, string $format): array {
		$sections = [];
		foreach ((array)($template['sections'] ?? []) as $section) {
			$sections[] = $this->pivotSection(section: $section, cells: $this->cells(template: $template, section: $section, period: $period));
		}

		return ['mime' => 'application/json', 'filename' => 'report.json', 'bytes' => (string)json_encode(['version' => 1, 'sections' => $sections])];
	}//end generate()

	/**
	 * The sums per row key and column key.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return array<string, array<string, float>>
	 */
	private function cells(array $template, array $section, ReportPeriod $period): array {
		$cells = [];
		$schema = (string)($section['schema'] ?? $template['dataSource']['schema']);
		foreach (($this->store->state->objects[$schema] ?? []) as $object) {
			$date = substr((string)($object[$template['dateField']] ?? ''), 0, 10);
			if ($this->passes(object: $object, filters: (array)$template['dataSource']['filters']) === false || $date < $period->from || $date > $period->to) {
				continue;
			}

			$row = (string)($object[$section['groupBy']] ?? '');
			$column = (string)($object[$section['columnBy']] ?? '');
			$cells[$row][$column] = (($cells[$row][$column] ?? 0.0) + (float)($object[$section['field']] ?? 0));
		}

		return $cells;
	}//end cells()

	/**
	 * Whether an object passes the filters; a list value means one of.
	 *
	 * @param array<string, mixed> $object  The object.
	 * @param array<string, mixed> $filters The bound filters.
	 *
	 * @return bool
	 */
	private function passes(array $object, array $filters): bool {
		foreach ($filters as $field => $expected) {
			$value = ($object[$field] ?? null);
			$passes = is_array($expected) === true ? in_array($value, $expected, true) : $value === $expected;
			if ($passes === false) {
				return false;
			}
		}

		return true;
	}//end passes()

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
			$rows[] = array_merge([(string)$row], array_map(static fn (string $column): float => ($byColumn[$column] ?? 0.0), $columns), [$total]);
		}

		$rows[] = array_merge(['Total'], array_fill(0, count($columns), 0.0), [null]);

		return [
			'title' => (string)($section['title'] ?? ''),
			'type' => (string)($section['type'] ?? 'grouped'),
			'groups' => $groups,
			'table' => ['columns' => array_merge([(string)$section['groupBy']], $columns, ['Total']), 'rows' => $rows],
		];
	}//end pivotSection()
}//end class
