<?php

/**
 * Tests for the CAO file shape check.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards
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
 * @spec openspec/specs/cao-library/spec.md#REQ-CAO-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use OCA\Humaniq\Standards\CaoFileShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A CAO file is accepted only with every key, a real id and four well-shaped leaf groups.
 */
#[CoversClass(CaoFileShape::class)]
class CaoFileShapeTest extends TestCase {

	/**
	 * A well-formed CAO file.
	 *
	 * @return array<string, mixed>
	 */
	private static function wellFormed(): array {
		$leaf = ['value' => 1, 'source' => 'cao', 'verified' => true];

		return [
			'id' => 'cao-1',
			'name' => 'CAO',
			'sector' => 'x',
			'version' => '1',
			'effectiveDate' => '2026-01-01',
			'payScales' => $leaf,
			'allowances' => $leaf,
			'leaveEntitlement' => $leaf,
			'workingTime' => $leaf,
		];
	}//end wellFormed()

	/**
	 * Each file the check sees, and whether it is accepted.
	 *
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function files(): array {
		$ok = self::wellFormed();
		$leaf = ['value' => 1, 'source' => 'cao', 'verified' => true];

		return [
			'a complete file'                  => [$ok, true],
			'a null value for a key is a key'  => [(['name' => null] + $ok), true],
			'not an array'                     => ['cao', false],
			'null'                             => [null, false],
			'empty'                            => [[], false],
			'a missing required key'           => [array_diff_key($ok, ['sector' => 1]), false],
			'a blank id'                       => [(['id' => '  '] + $ok), false],
			'a numeric id'                     => [(['id' => 7] + $ok), false],
			'a leaf without a source'          => [(['payScales' => ['value' => 1, 'verified' => true]] + $ok), false],
			'a leaf without verified'          => [(['allowances' => ['value' => 1, 'source' => 'cao']] + $ok), false],
			'a verified that is not a boolean' => [(['workingTime' => (['verified' => 'yes'] + $leaf)] + $ok), false],
			'a leaf group that is not an array' => [(['leaveEntitlement' => 5] + $ok), false],
		];
	}//end files()

	/**
	 * The check accepts exactly the complete files.
	 *
	 * @param mixed $decoded  The decoded JSON.
	 * @param bool  $accepted Whether it is accepted.
	 *
	 * @return void
	 */
	#[DataProvider('files')]
	public function testOnlyACompleteFileIsAccepted(mixed $decoded, bool $accepted): void {
		$this->assertSame(expected: $accepted, actual: (new CaoFileShape())->isWellFormed(decoded: $decoded));
	}//end testOnlyACompleteFileIsAccepted()

}//end class
