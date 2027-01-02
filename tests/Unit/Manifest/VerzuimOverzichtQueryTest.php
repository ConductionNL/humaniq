<?php

/**
 * The absence overview (werkvoorraad) menu query against the seed.
 *
 * `VerzuimOverzicht` is a menu entry onto the SickLeaveCases index with a
 * query: status `gemeld`, ordered by `uwv42WeekMeldingDue` ascending. This
 * applies that query to the seeded SickLeaveCase objects the way the index
 * passes it to OpenRegister (exact-match filter plus `_order`).
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Manifest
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
 * @spec openspec/specs/verzuim-analytics-widgets/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the VerzuimOverzicht werkvoorraad.
 */
class VerzuimOverzichtQueryTest extends TestCase {

	/**
	 * The VerzuimOverzicht menu entry, wherever it sits in the menu tree.
	 *
	 * @param array<int, array<string, mixed>> $items Menu items.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findEntry(array $items): ?array {
		foreach ($items as $item) {
			if (($item['id'] ?? null) === 'VerzuimOverzicht') {
				return $item;
			}
			$found = $this->findEntry(($item['children'] ?? []));
			if ($found !== null) {
				return $found;
			}
		}
		return null;
	}//end findEntry()

	/**
	 * Every seeded SickLeaveCase in the register fragments.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function seededCases(): array {
		$cases = [];
		foreach (glob(dirname(__DIR__, 3) . '/lib/Settings/{register.d,demo.d}/*.json', GLOB_BRACE) as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			foreach (($fragment['components']['objects'] ?? []) as $object) {
				if (($object['@self']['schema'] ?? null) === 'SickLeaveCase') {
					$cases[] = $object;
				}
			}
		}
		return $cases;
	}//end seededCases()

	/**
	 * Verzuim-analytics-widgets "Werkvoorraad lists open cases deadline-first": only gemeld cases are listed,
	 * ordered by uwv42WeekMeldingDue ascending, and the recovered sickcase-jansen-flu is absent.
	 *
	 * @spec openspec/specs/verzuim-analytics-widgets/spec.md
	 *
	 * @return void
	 */
	public function testTheWerkvoorraadListsOpenCasesDeadlineFirst(): void {
		$raw      = file_get_contents(dirname(__DIR__, 3) . '/src/manifest.effective.json');
		$manifest = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);

		$entry = $this->findEntry($manifest['menu']);
		self::assertNotNull($entry, 'VerzuimOverzicht is a menu entry');
		self::assertSame('SickLeaveCases', $entry['route']);
		$pages = array_column($manifest['pages'], null, 'id');
		self::assertSame('SickLeaveCase', $pages['SickLeaveCases']['config']['schema']);

		$query = $entry['query'];
		$order = json_decode($query['_order'], true, 512, JSON_THROW_ON_ERROR);
		unset($query['_order']);
		self::assertCount(1, $order);

		$cases = $this->seededCases();
		self::assertContains('sickcase-jansen-flu', array_map(static fn (array $c): string => $c['@self']['slug'], $cases));

		$listed = array_values(
			array_filter(
				$cases,
				static function (array $case) use ($query): bool {
					foreach ($query as $field => $value) {
						if (($case[$field] ?? null) !== $value) {
							return false;
						}
					}
					return true;
				}
			)
		);
		$key       = $order[0]['key'];
		$direction = ($order[0]['order'] === 'asc') ? 1 : -1;
		usort($listed, static fn (array $a, array $b): int => $direction * strcmp((string) $a[$key], (string) $b[$key]));

		$slugs = array_map(static fn (array $c): string => $c['@self']['slug'], $listed);
		self::assertNotContains('sickcase-jansen-flu', $slugs);
		self::assertNotSame([], $listed);
		foreach ($listed as $case) {
			self::assertSame('gemeld', $case['status']);
		}
		$gemeld = array_filter($cases, static fn (array $c): bool => ($c['status'] ?? null) === 'gemeld');
		self::assertCount(count($gemeld), $listed, 'every open case is listed');

		$dues = array_column($listed, 'uwv42WeekMeldingDue');
		$sorted = $dues;
		sort($sorted);
		self::assertSame($sorted, $dues, 'deadline-first: the earliest 42-week melding comes first');
		self::assertSame('sickcase-degroot-wvp42', $slugs[0]);
	}//end testTheWerkvoorraadListsOpenCasesDeadlineFirst()
}//end class
