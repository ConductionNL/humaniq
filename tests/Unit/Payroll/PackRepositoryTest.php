<?php

/**
 * Unit tests for PackRepository: the bundled-pack cache and a malformed
 * bundled pack.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll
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
 * @spec openspec/specs/jurisdiction-packs/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\PackRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for PackRepository.
 */
#[CoversClass(\OCA\Humaniq\Payroll\PackRepository::class)]
#[UsesClass(\OCA\Humaniq\Payroll\JurisdictionPack::class)]
#[UsesClass(\OCA\Humaniq\Payroll\Dsl\DslException::class)]
class PackRepositoryTest extends TestCase {

	/**
	 * The bundled packs are read once, and read again after a reset.
	 *
	 * @return void
	 */
	public function testTheBundledPacksAreCachedUntilReset(): void {
		$repository = new PackRepository();
		$cache = new \ReflectionProperty(PackRepository::class, 'bundledCache');

		$first = $repository->bundled();
		self::assertArrayHasKey('NL-2026', $first);
		self::assertSame($first, $cache->getValue($repository));
		self::assertSame($first['NL-2026'], $repository->bundled()['NL-2026'], 'the memoised list is the same instances');

		$repository->resetCache();
		self::assertNull($cache->getValue($repository));
		$again = $repository->bundled();
		self::assertNotSame($first['NL-2026'], $again['NL-2026'], 'a reset reads the files anew');
		self::assertSame($first['NL-2026']->engineVersion(), $again['NL-2026']->engineVersion());
	}//end testTheBundledPacksAreCachedUntilReset()

	/**
	 * A bundled pack file that is not JSON is refused with the file named.
	 *
	 * @return void
	 */
	public function testAMalformedPackFileIsRefused(): void {
		$file = tempnam(sys_get_temp_dir(), 'pack');
		file_put_contents($file, '{"id": "broken"');
		$read = new \ReflectionMethod(PackRepository::class, 'read');

		try {
			$read->invoke(new PackRepository(), $file);
			self::fail('A malformed pack must be refused.');
		} catch (DslException $e) {
			self::assertStringStartsWith('Pack: kon het meegeleverde pack niet parsen: ' . $file, $e->getMessage());
		} finally {
			unlink($file);
		}
	}//end testAMalformedPackFileIsRefused()

}//end class
