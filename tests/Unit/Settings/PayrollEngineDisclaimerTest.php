<?php

/**
 * The payroll engine ships a prominent non-certification disclaimer.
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
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-010
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Tests for the README's payroll engine disclaimer.
 */
class PayrollEngineDisclaimerTest extends TestCase {

	/**
	 * The README carries the non-certification statement, the traceability note, the official test-set gap and the MVP limitations.
	 *
	 * @return void
	 */
	public function testTheDisclaimerIsPresentAndComplete(): void {
		$readme = (string) file_get_contents(dirname(__DIR__, 3) . '/README.md');

		self::assertStringContainsString('## Payroll engine — NOT certified', $readme);
		self::assertStringContainsString('**The engine is NOT certified.**', $readme);
		self::assertStringContainsString('every computed `PayrollRun` carries `engineVersion`', $readme);
		self::assertStringContainsString('official Belastingdienst test sets', $readme);
		self::assertStringContainsString('**Known MVP limitations**', $readme);
	}//end testTheDisclaimerIsPresentAndComplete()
}//end class
