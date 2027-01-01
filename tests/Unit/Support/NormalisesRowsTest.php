<?php

/**
 * Tests for NormalisesRows.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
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
 * @spec exclude helper trait, no behavioural spec surface.
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Support\NormalisesRows;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;

/**
 * Tests for NormalisesRows.
 */
#[CoversTrait(NormalisesRows::class)]
class NormalisesRowsTest extends TestCase {

	/**
	 * A host of the trait whose toArray casts each row.
	 *
	 * @return object
	 */
	private function host(): object {
		return new class {
			use NormalisesRows;

			/**
			 * Cast a row to an array.
			 *
			 * @param mixed $row The row.
			 *
			 * @return array<string, mixed>
			 */
			private function toArray(mixed $row): array {
				return is_array($row) === true ? $row : ['wrapped' => $row];
			}//end toArray()

			/**
			 * Public door to the trait method.
			 *
			 * @param mixed $rows The answer.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function run(mixed $rows): array {
				return $this->normaliseRows($rows);
			}//end run()
		};
	}//end host()

	/**
	 * Every row of a list passes through toArray.
	 *
	 * @return void
	 */
	public function testEveryRowIsCast(): void {
		$this->assertSame([['a' => 1], ['wrapped' => 'x']], $this->host()->run([['a' => 1], 'x']));
	}//end testEveryRowIsCast()

	/**
	 * An answer that is no list gives an empty list.
	 *
	 * @return void
	 */
	public function testNonListGivesEmptyList(): void {
		$this->assertSame([], $this->host()->run(null));
		$this->assertSame([], $this->host()->run('rows'));
	}//end testNonListGivesEmptyList()
}//end class
