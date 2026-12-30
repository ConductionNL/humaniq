<?php

/**
 * Unit tests for RetroEngineInputs.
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
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RetroEngineInputs;
use PHPUnit\Framework\TestCase;

/**
 * The retro engine adapters return what the engine's own factories return.
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-001
 */
class RetroEngineInputsTest extends TestCase {

	/**
	 * The delta columns are the stored `delta*` fields, one per figure.
	 *
	 * @return void
	 */
	public function testDeltaColumnsNameEachFigure(): void {
		$columns = (new RetroEngineInputs())->deltaColumns(
			[
				'gross' => 1.5,
				'loonheffing' => 2.5,
				'net' => 3.5,
				'werknemersverzekeringen' => 4.5,
				'zvw' => 5.5,
				'volksverzekeringen' => 6.5,
				'vakantiegeldReserved' => 7.5,
			]
		);

		$this->assertSame(1.5, $columns['deltaGross']);
		$this->assertSame(3.5, $columns['deltaNet']);
		$this->assertSame(7.5, $columns['deltaVakantiegeldReserved']);
		$this->assertCount(7, $columns);
	}//end testDeltaColumnsNameEachFigure()

	/**
	 * A table set that does not exist refuses instead of loading another year.
	 *
	 * @return void
	 */
	public function testTaxTablesRefuseAnUnknownYear(): void {
		$this->expectException(\Throwable::class);
		(new RetroEngineInputs())->taxTables('nl-1800');
	}//end testTaxTablesRefuseAnUnknownYear()

}//end class
