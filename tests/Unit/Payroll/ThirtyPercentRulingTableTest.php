<?php

/**
 * 30%-ruling table data tests.
 *
 * Reads `parameters.dertigProcentRegeling` from the bundled 2026 tax table
 * raw and pins the flat-rate shape the spec requires: one scalar percentage,
 * no stepped 30/20/10 schedule (reversed before it took effect).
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
 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll;

use PHPUnit\Framework\TestCase;

/**
 * Pins the flat 30%-ruling leaves of nl-2026.json.
 */
final class ThirtyPercentRulingTableTest extends TestCase {

	/**
	 * The `dertigProcentRegeling` group of the bundled 2026 table.
	 *
	 * @return array<string, mixed>
	 */
	private function group(): array {
		$path = __DIR__ . '/../../../lib/Standards/tables/nl-2026.json';
		$document = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $document['parameters']['dertigProcentRegeling'];

	}//end group()

	/**
	 * No stepped rate table exists: no leaf is a phase of a stepped schedule,
	 * and `percent` is one flat scalar value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-001
	 */
	public function testNoSteppedRateTableExists(): void {
		$group = $this->group();

		foreach (array_keys($group) as $leaf) {
			self::assertDoesNotMatchRegularExpression('/fase|phase|step|stap|tier|schijf/i', (string)$leaf, 'stepped-rate leaf found: ' . $leaf);
		}

		self::assertSame(
			['percent', 'maxDurationMonths', 'aftoppingsgrens', 'salarisnormAlgemeen', 'salarisnormMasterOnder30'],
			array_keys($group)
		);
		self::assertIsNotArray($group['percent']['value'], 'percent must be one flat value, not a schedule.');
		self::assertSame(30, $group['percent']['value']);

	}//end testNoSteppedRateTableExists()

}//end class
