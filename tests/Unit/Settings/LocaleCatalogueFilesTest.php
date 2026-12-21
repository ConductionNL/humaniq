<?php

/**
 * Unit tests for the shipped locale catalogues: every locale the browser can ask
 * for has a catalogue file the loader finds, so the fetch never 404s.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the locale catalogue files.
 */
final class LocaleCatalogueFilesTest extends TestCase {

	/**
	 * Every browser catalogue has a server catalogue beside it, and the dutch one is non-empty.
	 *
	 * @return void
	 */
	public function testEveryBrowserCatalogueHasAServerCatalogueThatParses(): void {
		$dir     = __DIR__ . '/../../../l10n';
		$locales = array_map(static fn (string $file): string => basename($file, '.js'), glob($dir . '/*.js') ?: []);

		$this->assertContains('nl', $locales);
		$this->assertContains('en', $locales);
		foreach ($locales as $locale) {
			$path = $dir . '/' . $locale . '.json';
			$this->assertFileExists($path, $locale . '.json is served for ' . $locale);
			$decoded = json_decode((string)file_get_contents($path), true);
			$this->assertIsArray($decoded, $locale . '.json is valid JSON');
			$this->assertIsArray($decoded['translations'], $locale . '.json has translations');
		}

		$nl = json_decode((string)file_get_contents($dir . '/nl.json'), true);
		$this->assertNotEmpty($nl['translations']);
	}//end testEveryBrowserCatalogueHasAServerCatalogueThatParses()

}//end class
