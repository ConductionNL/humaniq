<?php

/**
 * The register Repair import seeds every demo object exactly once.
 *
 * OpenRegister's seed import finds a stored seed object per schema by its
 * `@self.slug` and updates it instead of creating a second one. So a seed
 * that runs twice yields each object exactly once as long as every seed
 * object Humaniq ships carries a slug and no slug is used twice for the same
 * register and schema, across the base register, its register.d fragments
 * and the mock register. This test holds that half of the guarantee.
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
 * @spec openspec/specs/aor-ambtenarenrecht/spec.md
 * @spec openspec/specs/functiehuis-hr21/spec.md
 * @spec openspec/specs/leave-management/spec.md
 * @spec openspec/specs/offboarding-wizard/spec.md
 * @spec openspec/specs/onboarding-wizard/spec.md
 * @spec openspec/specs/performance-reviews/spec.md
 * @spec openspec/specs/recruiting-applications/spec.md
 * @spec openspec/specs/recruiting-vacancies/spec.md
 * @spec openspec/specs/time-attendance/spec.md
 * @spec openspec/specs/verzuim-analytics-widgets/spec.md
 * @spec openspec/specs/verzuim-wvp/spec.md
 * @spec openspec/specs/wnt-disclosure/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Every shipped seed object carries a slug that is unique per register and schema.
 */
class SeedIdempotencyTest extends TestCase {

	/**
	 * The register files the Repair import reads, relative to the app root.
	 *
	 * @return list<string>
	 */
	private function registerFiles(): array {
		$root = dirname(__DIR__, 3);
		$files = ['lib/Settings/humaniq_register.json', 'lib/Settings/humaniq_mock_register.json'];
		foreach (glob($root . '/lib/Settings/register.d/*.json') ?: [] as $fragment) {
			$files[] = substr($fragment, strlen($root) + 1);
		}

		return $files;
	}//end registerFiles()

	/**
	 * Every seed object, keyed by the file it comes from.
	 *
	 * @return list<array{file: string, object: array<string, mixed>}>
	 */
	private function seedObjects(): array {
		$seeds = [];
		foreach ($this->registerFiles() as $file) {
			$raw = file_get_contents(dirname(__DIR__, 3) . '/' . $file);
			self::assertNotFalse($raw, $file);
			$register = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
			foreach (($register['components']['objects'] ?? []) as $object) {
				$seeds[] = ['file' => $file, 'object' => $object];
			}
		}

		return $seeds;
	}//end seedObjects()

	/**
	 * The import has seed objects to check at all.
	 *
	 * @return void
	 */
	public function testTheRegisterShipsSeedObjects(): void {
		self::assertGreaterThan(100, count($this->seedObjects()));
	}//end testTheRegisterShipsSeedObjects()

	/**
	 * A seed object without a slug would be created again on every import.
	 *
	 * @return void
	 */
	public function testEverySeedObjectCarriesASchemaAndASlug(): void {
		foreach ($this->seedObjects() as $seed) {
			$self = ($seed['object']['@self'] ?? []);
			self::assertNotSame('', trim((string) ($self['schema'] ?? '')), $seed['file'] . ': a seed object names no schema');
			self::assertNotSame('', trim((string) ($self['slug'] ?? '')), $seed['file'] . ': a ' . ($self['schema'] ?? '?') . ' seed has no slug');
		}
	}//end testEverySeedObjectCarriesASchemaAndASlug()

	/**
	 * Two seeds with one slug in one schema would collapse into one object, or the second would get a new slug and be duplicated.
	 *
	 * @return void
	 */
	public function testNoSlugIsSeededTwiceForOneSchema(): void {
		$seen = [];
		foreach ($this->seedObjects() as $seed) {
			$self = $seed['object']['@self'];
			$key = strtolower(($self['register'] ?? 'humaniq') . '/' . $self['schema'] . '/' . $self['slug']);
			self::assertArrayNotHasKey($key, $seen, $key . ' is seeded in ' . ($seen[$key] ?? '') . ' and again in ' . $seed['file']);
			$seen[$key] = $seed['file'];
		}
	}//end testNoSlugIsSeededTwiceForOneSchema()
}//end class
