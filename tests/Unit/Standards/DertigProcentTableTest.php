<?php

/**
 * The 2026 table carries the verified 30%-ruling parameters.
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
 * @spec openspec/specs/30-procent-regeling/spec.md#REQ-30P-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards;

use PHPUnit\Framework\TestCase;

/**
 * Reads parameters.dertigProcentRegeling from the 2026 table.
 */
class DertigProcentTableTest extends TestCase {

	/**
	 * The dertigProcentRegeling block of the 2026 table.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function ruling(): array {
		$raw = file_get_contents(dirname(__DIR__, 3) . '/lib/Standards/tables/nl-2026.json');
		self::assertNotFalse($raw);
		$table = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		return $table['parameters']['dertigProcentRegeling'];
	}//end ruling()

	/**
	 * The five leaves hold the published 2026 values.
	 *
	 * @return void
	 */
	public function testThe2026ValuesAreTheVerifiedOnes(): void {
		$ruling = $this->ruling();
		self::assertSame(30, $ruling['percent']['value']);
		self::assertSame(60, $ruling['maxDurationMonths']['value']);
		self::assertSame(262000, $ruling['aftoppingsgrens']['value']['jaar']);
		self::assertSame(48013, $ruling['salarisnormAlgemeen']['value']);
		self::assertSame(36497, $ruling['salarisnormMasterOnder30']['value']);
	}//end testThe2026ValuesAreTheVerifiedOnes()

	/**
	 * Every leaf is verified and sourced. The cap is the WNT norm by law, so it cites that norm; the other four cite the Belastingdienst.
	 *
	 * @return void
	 */
	public function testEveryLeafIsVerifiedAndSourced(): void {
		$ruling = $this->ruling();
		foreach (['percent', 'maxDurationMonths', 'salarisnormAlgemeen', 'salarisnormMasterOnder30'] as $leaf) {
			self::assertTrue($ruling[$leaf]['verified'], $leaf . ' is not verified');
			self::assertStringContainsString('Belastingdienst', $ruling[$leaf]['source'], $leaf . ' names no Belastingdienst source');
		}

		self::assertTrue($ruling['aftoppingsgrens']['verified']);
		self::assertStringContainsString('WNT-norm (Balkenende-norm) 2026', $ruling['aftoppingsgrens']['source']);
	}//end testEveryLeafIsVerifiedAndSourced()
}//end class
