<?php

/**
 * Unit test for the source-licensing capability: the LICENSE file and the SPDX headers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The repository ships the EUPL-1.2 text, composer.json agrees, and every PHP file under
 * lib/ declares the same licence in its header.
 */
class SourceLicensingTest extends TestCase {

	/**
	 * The LICENSE file holds the EUPL-1.2 text and composer.json declares the same licence.
	 *
	 * @spec openspec/specs/source-licensing/spec.md#scenario-a-license-file-is-present-and-is-eupl-12
	 */
	public function testLicenseFileIsEupl12AndAgreesWithComposerJson(): void {
		$root = dirname(__DIR__, 2);
		$license = (string) file_get_contents($root . '/LICENSE');
		$composer = json_decode((string) file_get_contents($root . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);

		self::assertStringStartsWith('EUROPEAN UNION PUBLIC LICENCE v. 1.2', $license);
		self::assertSame('EUPL-1.2', $composer['license']);
	}

	/**
	 * Every lib PHP file declares EUPL-1.2 and none declares another licence.
	 *
	 * @spec openspec/specs/source-licensing/spec.md#scenario-all-lib-files-declare-their-licence
	 */
	public function testEveryLibFileDeclaresEupl12(): void {
		$files = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/lib', RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($iterator as $file) {
			if ($file->getExtension() === 'php') {
				$files[] = $file->getPathname();
			}
		}

		self::assertNotEmpty($files);
		$withoutHeader = [];
		foreach ($files as $path) {
			$contents = (string) file_get_contents($path);
			$declared = [];
			preg_match_all('/SPDX-License-Identifier:\s*(\S+)/', $contents, $declared);
			if ($declared[1] === [] || array_unique($declared[1]) !== ['EUPL-1.2']) {
				$withoutHeader[] = substr($path, strlen(dirname(__DIR__, 2)) + 1);
			}
		}

		self::assertSame([], $withoutHeader, 'lib files without an EUPL-1.2 SPDX header');
	}
}
