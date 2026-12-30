<?php

/**
 * Unit tests for RegisterRows, which turns OpenRegister answers into plain rows.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RegisterRows;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RegisterRows.
 */
class RegisterRowsTest extends TestCase {

	/**
	 * Arrays, serialisable entities and getObject() entities all become arrays; anything else is an empty row.
	 *
	 * @return void
	 */
	public function testEveryRowShapeBecomesAnArray(): void {
		$serialisable = new class implements \JsonSerializable {

			/**
			 * The row.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 's-1'];
			}//end jsonSerialize()
		};
		$entity       = new class {

			/**
			 * The row.
			 *
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['id' => 'e-1'];
			}//end getObject()
		};

		self::assertSame([['id' => 'a-1'], ['id' => 's-1'], ['id' => 'e-1'], [], []], (new RegisterRows())->fromRows([['id' => 'a-1'], $serialisable, $entity, 'text', new \stdClass()]));
		self::assertSame([], (new RegisterRows())->fromRows(null));
		self::assertSame([], (new RegisterRows())->fromRows('rows'));
	}//end testEveryRowShapeBecomesAnArray()

	/**
	 * The id is the top-level id, else the @self id, else empty; byId finds the first match.
	 *
	 * @return void
	 */
	public function testRowsAreFoundByTheirId(): void {
		$rows = [['@self' => ['id' => 'x-1'], 'n' => 1], ['id' => 'x-2', '@self' => ['id' => 'other'], 'n' => 2], ['n' => 3], ['id' => 'x-2', 'n' => 4]];

		self::assertSame('x-1', (new RegisterRows())->idOf($rows[0]));
		self::assertSame('x-2', (new RegisterRows())->idOf($rows[1]));
		self::assertSame('', (new RegisterRows())->idOf($rows[2]));
		self::assertSame(2, (new RegisterRows())->byId($rows, 'x-2')['n']);
		self::assertSame(1, (new RegisterRows())->byId($rows, 'x-1')['n']);
		self::assertNull((new RegisterRows())->byId($rows, 'other'));
	}//end testRowsAreFoundByTheirId()
}//end class
