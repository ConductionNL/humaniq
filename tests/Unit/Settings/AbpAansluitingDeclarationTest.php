<?php

/**
 * Declaration tests for the abpAansluitingsplichtig flag on hrAdministration.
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
 * @spec openspec/specs/abp-aansluiting/spec.md#REQ-ABP-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The ABP flag is a plain admin-set boolean: declared, defaulted, never derived.
 */
class AbpAansluitingDeclarationTest extends TestCase {

	/**
	 * The hrAdministration schema.
	 *
	 * @return array<string, mixed>
	 */
	private function administration(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-administratie.json');
		self::assertNotFalse($raw);
		return json_decode($raw, true, 512, JSON_THROW_ON_ERROR)['components']['schemas']['hrAdministration'];
	}//end administration()

	/**
	 * Scenario "An administratie is marked ABP-obligated": the flag is an
	 * optional, writable boolean that defaults to false, so setting it stores
	 * just that field and leaves the required identity fields alone.
	 *
	 * @return void
	 */
	public function testTheFlagIsAWritableBooleanThatDefaultsToFalse(): void {
		$schema = $this->administration();
		$flag = $schema['properties']['abpAansluitingsplichtig'];

		self::assertSame('boolean', $flag['type']);
		self::assertFalse($flag['default']);
		self::assertNotTrue($flag['readOnly'] ?? false);
		self::assertNotContains('abpAansluitingsplichtig', $schema['required']);
		self::assertSame(['administrationId', 'name'], $schema['required']);
	}//end testTheFlagIsAWritableBooleanThatDefaultsToFalse()

	/**
	 * Scenario "The flag is never auto-derived": the property carries no
	 * computed or derived declaration, and no PHP code under lib/ assigns it;
	 * the only code that touches it reads it.
	 *
	 * @return void
	 */
	public function testNothingDerivesTheFlag(): void {
		$flag = $this->administration()['properties']['abpAansluitingsplichtig'];
		foreach (array_keys($flag) as $key) {
			self::assertDoesNotMatchRegularExpression('/comput|deriv|formula|calculat/i', (string) $key);
		}

		$lib = dirname(__DIR__, 3) . '/lib';
		$writes = [];
		$reads = 0;
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib));
		foreach ($files as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			foreach (file($file->getPathname()) as $number => $line) {
				if (str_contains($line, 'abpAansluitingsplichtig') === false || preg_match('/^\s*(\*|\/\/|\/\*)/', $line) === 1) {
					continue;
				}

				if (preg_match("/'abpAansluitingsplichtig'\s*(\]\s*=(?!=)|=>)/", $line) === 1) {
					$writes[] = $file->getPathname() . ':' . ($number + 1);
					continue;
				}

				$reads++;
			}
		}

		self::assertSame([], $writes);
		self::assertGreaterThan(0, $reads);
	}//end testNothingDerivesTheFlag()
}//end class
