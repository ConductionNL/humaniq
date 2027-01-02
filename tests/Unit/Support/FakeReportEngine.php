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
			$type = (string)($section['type'] ?? 'grouped');
			if ($type === 'rows') {
				$sections[] = $this->rowsSection(template: $template, section: $section, period: $period);
			} else if ($type === 'metric') {
				$sections[] = $this->metricSection(template: $template, section: $section, period: $period);
			} else if (isset($section['metrics']) === true) {
				$sections[] = $this->metricsTableSection(template: $template, section: $section, period: $period);
			} else {
				$sections[] = $this->pivotSection(section: $section, cells: $this->cells(template: $template, section: $section, period: $period));
			}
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
			$dateField = ($template['dateField'] ?? null);
			$date = ($dateField === null ? $period->from : substr((string)($object[$dateField] ?? ''), 0, 10));
			if ($this->passes(object: $object, filters: (array)$template['dataSource']['filters']) === false || $date < $period->from || $date > $period->to) {
				continue;
			}

			$row = (string)($object[$section['groupBy']] ?? '');
			$column = (string)($object[$section['columnBy']] ?? '');
			$value = $this->valueOf(object: $object, section: $section, period: $period);
			$cells[$row][$column] = (($cells[$row][$column] ?? 0.0) + $value);
		}

		return $cells;
	}//end cells()

	/**
	 * The value a pivot adds for one object: its field, or the section's per-object expression.
	 *
	 * @param array<string, mixed> $object  The object.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period.
	 *
	 * @return float
	 */
	private function valueOf(array $object, array $section, ReportPeriod $period): float {
		if (($section['metric'] ?? 'sum') !== 'sumexpr') {
			return (float)($object[$section['field']] ?? 0);
		}

		$value = 1.0;
		$operator = '*';
		foreach ($this->factors(expression: (string)$section['expression']) as $part) {
			if (in_array($part, ['*', '/'], true) === true) {
				$operator = $part;
				continue;
			}

			$number = $this->term(term: $part, object: $object, period: $period);
			if ($number === null) {
				return 0.0;
			}

			$value = ($operator === '*' ? $value * $number : $value / $number);
		}

		return $value;
	}//end valueOf()

	/**
	 * The expression split at its top-level `*` and `/`, operators kept.
	 *
	 * @param string $expression The expression.
	 *
	 * @return list<string>
	 */
	private function factors(string $expression): array {
		$parts = [];
		$current = '';
		$depth = 0;
		foreach (str_split($expression) as $char) {
			$depth += ($char === '(' ? 1 : ($char === ')' ? -1 : 0));
			if ($depth === 0 && ($char === '*' || $char === '/')) {
				$parts[] = trim($current);
				$parts[] = $char;
				$current = '';
				continue;
			}

			$current .= $char;
		}

		$parts[] = trim($current);
		return $parts;
	}//end factors()

	/**
	 * One factor: a number, a field, or MONTHS_IN_PERIOD(start, end); null when the object has no number there.
	 *
	 * @param string               $term   The factor.
	 * @param array<string, mixed> $object The object.
	 * @param ReportPeriod         $period The period.
	 *
	 * @return float|null
	 */
	private function term(string $term, array $object, ReportPeriod $period): ?float {
		if (is_numeric($term) === true) {
			return (float)$term;
		}

		if (preg_match('/^MONTHS_IN_PERIOD\(\s*(\w+)\s*,\s*(\w+)\s*\)$/', $term, $match) === 1) {
			return (float)$this->monthsInPeriod(start: (string)($object[$match[1]] ?? ''), end: (string)($object[$match[2]] ?? ''), period: $period);
		}

		$value = ($object[$term] ?? null);
		return (is_numeric($value) === true ? (float)$value : null);
	}//end term()

	/**
	 * The months of the period a date range touches; an empty start or end is open.
	 *
	 * @param string       $start  The range start.
	 * @param string       $end    The range end.
	 * @param ReportPeriod $period The period.
	 *
	 * @return int
	 */
	private function monthsInPeriod(string $start, string $end, ReportPeriod $period): int {
		$months = 0;
		for ($day = new \DateTimeImmutable(substr($period->from, 0, 7) . '-01'); $day->format('Y-m-d') <= $period->to; $day = $day->modify('+1 month')) {
			$first = $day->format('Y-m-d');
			$last = $day->format('Y-m-t');
			$months += (($start === '' || substr($start, 0, 10) <= $last) && ($end === '' || substr($end, 0, 10) >= $first)) ? 1 : 0;
		}

		return $months;
	}//end monthsInPeriod()

	/**
	 * Whether an object meets a section's condition; only the conditions the shipped templates use are known.
	 *
	 * @param array<string, mixed> $object    The object.
	 * @param string               $condition The condition.
	 * @param ReportPeriod         $period    The period.
	 *
	 * @return bool
	 */
	private function meets(array $object, string $condition, ReportPeriod $period): bool {
		if (preg_match('/^(\w+) IS NULL$/', $condition, $match) === 1) {
			return ($object[$match[1]] ?? null) === null || ($object[$match[1]] ?? null) === '';
		}

		if ($condition === '(startDate IS NULL OR startDate <= PERIOD_END) AND (endDate IS NULL OR endDate >= PERIOD_START)') {
			$start = substr((string)($object['startDate'] ?? ''), 0, 10);
			$end = substr((string)($object['endDate'] ?? ''), 0, 10);
			return ($start === '' || $start <= $period->to) && ($end === '' || $end >= $period->from);
		}

		throw new \LogicException('The report engine double does not know the condition: ' . $condition);
	}//end meets()

	/**
	 * The objects of the template's source that pass its filters and a section's condition.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function selected(array $template, array $section, ReportPeriod $period): array {
		$selected = [];
		foreach (($this->store->state->objects[(string)$template['dataSource']['schema']] ?? []) as $object) {
			$dateField = ($template['dateField'] ?? null);
			$date = ($dateField === null ? $period->from : substr((string)($object[$dateField] ?? ''), 0, 10));
			$condition = (string)($section['condition'] ?? '');
			if ($this->passes(object: $object, filters: (array)$template['dataSource']['filters']) === true && $date >= $period->from && $date <= $period->to && ($condition === '' || $this->meets(object: $object, condition: $condition, period: $period) === true)) {
				$selected[] = $object;
			}
		}

		return $selected;
	}//end selected()

	/**
	 * A rows section: the selected objects' columns, sorted and limited as the section says.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return array<string, mixed>
	 */
	private function rowsSection(array $template, array $section, ReportPeriod $period): array {
		$fields = array_map(static fn (mixed $column): string => (string)(is_array($column) === true ? $column['field'] : $column), (array)$section['columns']);
		$titles = array_map(static fn (mixed $column): string => (string)(is_array($column) === true ? ($column['title'] ?? $column['field']) : $column), (array)$section['columns']);
		$objects = $this->selected(template: $template, section: $section, period: $period);
		$sortField = ($section['sort']['field'] ?? null);
		if ($sortField !== null) {
			$sign = (($section['sort']['direction'] ?? 'asc') === 'desc' ? -1 : 1);
			usort($objects, static fn (array $a, array $b): int => $sign * ((float)($a[$sortField] ?? 0) <=> (float)($b[$sortField] ?? 0)));
		}

		$limit = (int)($section['limit'] ?? 1000);
		$rows  = array_map(static fn (array $object): array => array_map(static fn (string $field): mixed => ($object[$field] ?? null), $fields), array_slice($objects, 0, $limit));
		if (count($objects) > $limit) {
			// As the engine's ReportRowList::table(): a cut list ends with a one-cell row naming the limit.
			$rows[] = [sprintf('Showing the first %d of %d objects (limit %d).', $limit, count($objects), $limit)];
		}

		return ['title' => (string)($section['title'] ?? ''), 'type' => 'rows', 'groups' => [], 'table' => ['columns' => $titles, 'rows' => $rows]];
	}//end rowsSection()

	/**
	 * A metric section counting the selected objects.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return array<string, mixed>
	 */
	private function metricSection(array $template, array $section, ReportPeriod $period): array {
		$count = count($this->selected(template: $template, section: $section, period: $period));

		return ['title' => (string)($section['title'] ?? ''), 'type' => 'metric', 'groups' => [['key' => (string)($section['title'] ?? ''), 'value' => (float)$count]]];
	}//end metricSection()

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

	/**
	 * A grouped section with a `metrics` list, laid out as the engine's
	 * ReportGroupedTable::metricsTable(): the group heading and one column per
	 * metric label, one row per group. Knows sum, min and max; like the
	 * engine's ReportMetricGroups, every value is a number, so the min of a
	 * date string such as 2026-03-15 is 2026.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return array<string, mixed>
	 */
	private function metricsTableSection(array $template, array $section, ReportPeriod $period): array {
		$byGroup = [];
		foreach ($this->selected(template: $template, section: $section, period: $period) as $object) {
			$byGroup[(string)($object[$section['groupBy']] ?? '')][] = $object;
		}

		$rows = [];
		$groups = [];
		foreach ($byGroup as $key => $objects) {
			$row = [(string)$key];
			foreach ((array)$section['metrics'] as $metric) {
				$values = array_values(array_filter(array_map(static fn (array $object): mixed => ($object[$metric['field']] ?? null), $objects), static fn (mixed $value): bool => $value !== null && $value !== ''));
				$row[] = match ((string)$metric['metric']) {
					'sum' => array_sum(array_map('floatval', $values)),
					'min' => ($values === [] ? null : min(array_map('floatval', $values))),
					'max' => ($values === [] ? null : max(array_map('floatval', $values))),
				};
			}

			$rows[] = $row;
			$groups[] = ['key' => (string)$key, 'label' => (string)$key, 'value' => $row[1]];
		}

		$columns = array_merge([(string)$section['groupBy']], array_map(static fn (array $metric): string => (string)($metric['label'] ?? $metric['as']), (array)$section['metrics']));

		return ['title' => (string)($section['title'] ?? ''), 'type' => 'grouped', 'groups' => $groups, 'table' => ['columns' => $columns, 'rows' => $rows]];
	}//end metricsTableSection()
}//end class
