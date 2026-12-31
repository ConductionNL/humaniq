<?php

/**
 * Every form-facing enum declares a label for each of its values.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/humaniq-i18n-form-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The schema surface check of humaniq-i18n-form-surface: a schema property
 * with an `enum` must map every stored value to a display label in
 * `x-enum-labels`, and an omission is reported against its file and property.
 * Only a schema's own properties are walked (what the create and edit forms
 * render); enums inside embedded `items` arrays are engine output, not form
 * fields.
 */
class SchemaEnumLabelsTest extends TestCase {

	/**
	 * The enum values of each property that have no `x-enum-labels` entry.
	 *
	 * @param array<string, mixed> $schemas The `components.schemas` of one register file.
	 * @param string               $file    The file the schemas come from.
	 *
	 * @return list<string> One line per property: `<file>: <Schema>.<property> misses <values>`.
	 *
	 * @spec openspec/specs/humaniq-i18n-form-surface/spec.md
	 */
	public static function missingEnumLabels(array $schemas, string $file): array {
		$missing = [];
		foreach ($schemas as $schemaName => $schema) {
			foreach (($schema['properties'] ?? []) as $property => $definition) {
				if (is_array($definition) === false || is_array($definition['enum'] ?? null) === false) {
					continue;
				}

				$labels = (array)($definition['x-enum-labels'] ?? []);
				$values = array_filter($definition['enum'], static fn ($value): bool => is_string($value) === true && array_key_exists($value, $labels) === false);
				if ($values !== []) {
					$missing[] = $file . ': ' . $schemaName . '.' . $property . ' misses ' . implode(', ', $values);
				}
			}
		}

		return $missing;
	}//end missingEnumLabels()

	/**
	 * The shipped register files: the base register and every fragment.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function registerFiles(): array {
		$root = dirname(__DIR__, 3) . '/lib/Settings/';
		$files = ['humaniq_register.json' => [$root . 'humaniq_register.json']];
		foreach ((glob($root . 'register.d/*.json') ?: []) as $file) {
			$files['register.d/' . basename($file)] = [$file];
		}

		return $files;
	}//end registerFiles()

	/**
	 * Scenario "An enum with a missing label fails the build": an omitted
	 * value is reported against that file and property, and only that one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-i18n-form-surface/spec.md
	 */
	public function testAnOmittedLabelIsReportedAgainstItsFileAndProperty(): void {
		$schemas = [
			'Timesheet' => [
				'properties' => [
					'status' => ['type' => 'string', 'enum' => ['concept', 'ingediend', 'goedgekeurd'], 'x-enum-labels' => ['concept' => 'Draft', 'goedgekeurd' => 'Approved']],
					'kind' => ['type' => 'string', 'enum' => ['week', 'month'], 'x-enum-labels' => ['week' => 'Week', 'month' => 'Month']],
					'note' => ['type' => 'string'],
				],
			],
			'Expense' => [
				'properties' => [
					'category' => ['type' => 'string', 'enum' => ['travel']],
				],
			],
		];

		self::assertSame(
			[
				'register.d/hr-timesheet.json: Timesheet.status misses ingediend',
				'register.d/hr-timesheet.json: Expense.category misses travel',
			],
			self::missingEnumLabels($schemas, 'register.d/hr-timesheet.json'),
		);
	}//end testAnOmittedLabelIsReportedAgainstItsFileAndProperty()

	/**
	 * Every shipped register file labels every value of every form enum.
	 *
	 * @param string $file The register file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/humaniq-i18n-form-surface/spec.md
	 */
	#[DataProvider('registerFiles')]
	public function testEveryShippedEnumIsFullyLabelled(string $file): void {
		$decoded = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
		$schemas = (array)($decoded['components']['schemas'] ?? []);

		self::assertSame([], self::missingEnumLabels($schemas, basename($file)));
	}//end testEveryShippedEnumIsFullyLabelled()
}//end class
