<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The asset dialect mapping matches the recorded golden for Dutch, current,
 * unknown and missing values, renamed fields with and without a clash and
 * values the mapper normalises.
 *
 * @spec openspec/specs/asset-management/spec.md#REQ-AST-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\AssetDialectMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../fixtures/golden/asset-dialect-rows.input.php';

/**
 * Golden test for {@see AssetDialectMapper::mapAssetRow()}.
 */
#[CoversClass(\OCA\Humaniq\Service\AssetDialectMapper::class)]
class AssetDialectRowsGoldenTest extends TestCase {

	/**
	 * Every row maps to the recorded result.
	 *
	 * @return void
	 */
	public function testRowsMatchTheGolden(): void {
		$golden = json_decode((string)file_get_contents(__DIR__ . '/../../fixtures/golden/asset-dialect-rows.json'), true);
		foreach (assetDialectRows() as $name => $row) {
			self::assertSame(
				json_encode($golden[$name], JSON_PRESERVE_ZERO_FRACTION),
				json_encode((new AssetDialectMapper())->mapAssetRow($row), JSON_PRESERVE_ZERO_FRACTION),
				$name
			);
		}
	}//end testRowsMatchTheGolden()

	/**
	 * A number and a plate string under the two names are a conflict, never
	 * the same calendar day, so the row is skipped rather than guessed.
	 *
	 * @return void
	 */
	public function testANonStringPairIsAConflictNotADay(): void {
		$result = (new AssetDialectMapper())->mapAssetRow(['id' => 'a9', 'category' => 'vehicle', 'status' => 'issued', 'kenteken' => 5, 'licencePlate' => 'AB-12-CD']);

		self::assertSame('both \'kenteken\' (5) and \'licencePlate\' ("AB-12-CD") present with different values, refusing to guess', $result['hardSkipReason']);
		self::assertFalse($result['nonStatusChanged']);
	}//end testANonStringPairIsAConflictNotADay()
}//end class
