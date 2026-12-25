<?php

/**
 * Unit tests for RetroDeltaColumns.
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
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RetroDeltaColumns;
use PHPUnit\Framework\TestCase;

/**
 * Tests for RetroDeltaColumns.
 *
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-002
 */
class RetroDeltaColumnsTest extends TestCase {

	/**
	 * Every delta figure lands in its own PayrollAdjustment column.
	 *
	 * @return void
	 */
	public function testMapsEachDeltaFigureToItsColumn(): void {
		$columns = RetroDeltaColumns::columns(
			[
				'gross' => 1.0,
				'loonheffing' => 2.0,
				'net' => 3.0,
				'werknemersverzekeringen' => 4.0,
				'zvw' => 5.0,
				'volksverzekeringen' => 6.0,
				'vakantiegeldReserved' => 7.0,
			]
		);

		$this->assertSame(
			[
				'deltaGross' => 1.0,
				'deltaLoonheffing' => 2.0,
				'deltaNet' => 3.0,
				'deltaWerknemersverzekeringen' => 4.0,
				'deltaZvw' => 5.0,
				'deltaVolksverzekeringen' => 6.0,
				'deltaVakantiegeldReserved' => 7.0,
			],
			$columns
		);

	}//end testMapsEachDeltaFigureToItsColumn()

}//end class
