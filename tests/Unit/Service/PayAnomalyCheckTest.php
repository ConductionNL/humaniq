<?php

/**
 * Unit tests for PayAnomalyCheck: the payslip, baseline, thresholds and explanation of one deviation check.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayAnomalyCheck;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A deviation check starts unexplained and empty, and keeps the payslip, baseline and thresholds it is given.
 *
 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-003
 */
#[CoversClass(PayAnomalyCheck::class)]
final class PayAnomalyCheckTest extends TestCase {

	/**
	 * A new check has no payslip, no baseline, no overrides and no explanation.
	 *
	 * @return void
	 */
	public function testANewCheckIsUnexplained(): void {
		$check = new PayAnomalyCheck();

		$this->assertSame(expected: [], actual: $check->payslip);
		$this->assertSame(expected: [], actual: $check->earlier);
		$this->assertSame(expected: [], actual: $check->thresholds);
		$this->assertNull(actual: $check->explanation);
	}//end testANewCheckIsUnexplained()

	/**
	 * The payslip, the baseline in its order, the overrides and the explanation are carried as given.
	 *
	 * @return void
	 */
	public function testItCarriesThePayslipBaselineAndThresholds(): void {
		$check              = new PayAnomalyCheck();
		$check->payslip     = ['period' => '2026-12', 'gross' => 4200.0];
		$check->earlier     = [['period' => '2026-11', 'gross' => 3900.0], ['period' => '2026-10', 'gross' => 3880.0]];
		$check->thresholds  = ['gross' => ['relative' => 0.1, 'absolute' => 250.0]];
		$check->explanation = 'yearEndBonus';

		$this->assertSame(expected: ['period' => '2026-12', 'gross' => 4200.0], actual: $check->payslip);
		$this->assertSame(expected: '2026-11', actual: $check->earlier[0]['period']);
		$this->assertSame(expected: '2026-10', actual: $check->earlier[1]['period']);
		$this->assertSame(expected: ['gross' => ['relative' => 0.1, 'absolute' => 250.0]], actual: $check->thresholds);
		$this->assertSame(expected: 'yearEndBonus', actual: $check->explanation);
	}//end testItCarriesThePayslipBaselineAndThresholds()
}//end class
