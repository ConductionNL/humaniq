<?php

/**
 * LeaveBalance remaining-hours declaration test.
 *
 * @category Tests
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
 * @spec openspec/specs/leave-management/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * OpenRegister works the remainder out on read from the expression the
 * LeaveBalance schema declares; this test pins that expression against the
 * spec's own balance, and that the balance itself is a valid create.
 */
class LeaveBalanceRemainderDeclarationTest extends TestCase {

	/**
	 * The spec's balance validates, and its declared remainder is 144.
	 *
	 * @return void
	 */
	public function testTheBalanceMaterialisesItsRemainder(): void {
		$balance = [
			'employeeId' => '0b9b1f0e-2d3c-4a5b-8c6d-7e8f9a0b1c2d',
			'year' => 2026,
			'leaveType' => 'holiday',
			'entitledHours' => 160,
			'bovenwettelijkHours' => 40,
			'usedHours' => 56,
		];

		self::assertSame([], RegisterSchemaValidator::errors('LeaveBalance', $balance));

		$schema      = RegisterSchemaValidator::schema('LeaveBalance');
		$calculation = $schema['configuration']['x-openregister-calculations']['remainingHours'];

		self::assertArrayNotHasKey('remainingHours', $schema['properties'], 'The remainder is calculated, never stored.');
		self::assertEquals(144, $this->evaluate($calculation['expression'], $balance));
		self::assertEquals(130, $this->evaluate($calculation['expression'], ($balance + ['expiredHours' => 14])));
	}//end testTheBalanceMaterialisesItsRemainder()

	/**
	 * Evaluate the operators this expression uses; any other operator fails the test.
	 *
	 * @param mixed                $node   The expression node.
	 * @param array<string, mixed> $object The object the props are read from.
	 *
	 * @return int|float|null
	 */
	private function evaluate(mixed $node, array $object): int|float|null {
		if (is_int($node) === true || is_float($node) === true) {
			return $node;
		}

		$operator = (string)array_key_first($node);
		$operands = $node[$operator];

		if ($operator === 'prop') {
			return $object[$operands] ?? null;
		}

		$values = array_map(fn (mixed $operand): int|float|null => $this->evaluate($operand, $object), $operands);

		return match ($operator) {
			'+' => array_sum($values),
			'-' => array_shift($values) - array_sum($values),
			'coalesce' => current(array_filter($values, static fn ($value): bool => $value !== null)),
			default => throw new RuntimeException('Unknown operator ' . $operator),
		};
	}//end evaluate()
}//end class
