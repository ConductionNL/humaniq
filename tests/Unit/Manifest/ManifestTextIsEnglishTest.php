<?php

/**
 * Menu labels and page titles are English source strings with a Dutch
 * translation, not Dutch literals used as keys.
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
 * @spec openspec/specs/hrmq-i18n-locale-completeness/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Manifest;

use PHPUnit\Framework\TestCase;

/**
 * Every menu label and page title of the effective manifest is a key of the
 * Dutch frontend catalogue whose Dutch text differs from it, so the key is
 * the English source. The only identical pairs are words Dutch uses as is.
 */
class ManifestTextIsEnglishTest extends TestCase {

	/**
	 * English words Dutch HR software uses unchanged.
	 */
	private const COGNATES = ['Contract', 'Dashboard', 'Document', 'Flow', 'Flows', 'Offboarding', 'Offboardings', 'Onboarding', 'Onboardings', 'Resource', 'Resources'];

	/**
	 * Every menu label (any depth) and page title in the effective manifest.
	 *
	 * @return list<string>
	 */
	private function manifestText(): array {
		$manifest = json_decode((string)file_get_contents(__DIR__ . '/../../../src/manifest.effective.json'), true);

		$text = [];
		$walk = static function (array $menu) use (&$walk, &$text): void {
			foreach ($menu as $entry) {
				if (is_string($entry['label'] ?? null) === true) {
					$text[] = $entry['label'];
				}

				$walk($entry['children'] ?? []);
			}
		};
		$walk($manifest['menu']);

		foreach ($manifest['pages'] as $page) {
			if (is_string($page['title'] ?? null) === true) {
				$text[] = $page['title'];
			}
		}

		return array_values(array_unique($text));

	}//end manifestText()

	/**
	 * The Dutch frontend catalogue, key => translation.
	 *
	 * @return array<string, mixed>
	 */
	private function dutch(): array {
		$source = (string)file_get_contents(__DIR__ . '/../../../l10n/nl.js');
		$json = substr($source, (int)strpos($source, '{'), ((int)strrpos($source, '}') - (int)strpos($source, '{') + 1));
		$catalogue = json_decode($json, true);
		$this->assertIsArray($catalogue, 'l10n/nl.js must hold a JSON object');

		return $catalogue;

	}//end dutch()

	/**
	 * Each label and title is sentence case and translated into Dutch.
	 *
	 * @return void
	 */
	public function testMenuLabelsAndPageTitlesAreEnglishSourceStrings(): void {
		$text = $this->manifestText();
		$dutch = $this->dutch();
		$this->assertGreaterThan(100, count($text));

		foreach ($text as $value) {
			$this->assertMatchesRegularExpression('/^[A-Z0-9]/', $value, $value . ' starts in sentence case');
			$this->assertArrayHasKey($value, $dutch, $value . ' has a Dutch translation');
			if (in_array($value, self::COGNATES, true) === false) {
				$this->assertNotSame($value, $dutch[$value], $value . ' is translated, so it is not itself Dutch');
			}
		}

	}//end testMenuLabelsAndPageTitlesAreEnglishSourceStrings()
}//end class
