<?php

/**
 * The ABP affiliation flag is only ever what an administrator set.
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
 * @spec openspec/specs/abp-aansluiting/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The flag is a plain boolean defaulting to false with no derivation
 * declared, and no PHP under lib/ writes it.
 *
 * @spec openspec/specs/abp-aansluiting/spec.md
 */
class AbpFlagNotDerivedTest extends TestCase {

	/**
	 * The property declares no computed or derived value, and no lib/ code
	 * assigns abpAansluitingsplichtig: it is only read.
	 *
	 * @spec openspec/specs/abp-aansluiting/spec.md#REQ-ABP-001
	 *
	 * @return void
	 */
	public function testTheFlagIsNeverAutoDerived(): void {
		$flag = RegisterSchemaValidator::schema('hrAdministration')['properties']['abpAansluitingsplichtig'];

		$this->assertSame('boolean', $flag['type']);
		$this->assertFalse($flag['default']);
		foreach (array_keys($flag) as $key) {
			$this->assertDoesNotMatchRegularExpression('/comput|deriv|formula|calculat/i', (string)$key, 'the flag declares ' . $key);
		}

		$writes = [];
		$lib = dirname(__DIR__, 3) . '/lib';
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($lib)) as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$source = (string)file_get_contents($file->getPathname());
			if (preg_match('/[\'"]abpAansluitingsplichtig[\'"]\s*(\]\s*=[^=>]|=>)/', $source) === 1) {
				$writes[] = substr($file->getPathname(), strlen($lib) + 1);
			}
		}

		$this->assertSame([], $writes, 'lib/ code writes abpAansluitingsplichtig');

	}//end testTheFlagIsNeverAutoDerived()
}//end class
