<?php

/**
 * TransitionPaymentCase unit tests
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
 * @spec openspec/specs/offboarding-completion/spec.md#REQ-OFC-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Humaniq\Service\TransitionPaymentCase;
use PHPUnit\Framework\TestCase;

/**
 * A transition payment case starts empty and each one keeps its own values.
 *
 * @covers \OCA\Humaniq\Service\TransitionPaymentCase
 */
class TransitionPaymentCaseTest extends TestCase {

	/**
	 * A new case has no employee, contracts or payslips.
	 *
	 * @return void
	 */
	public function testANewCaseIsEmpty(): void {
		$case = new TransitionPaymentCase();

		$this->assertSame([], $case->employee);
		$this->assertSame([], $case->contracts);
		$this->assertSame([], $case->payslips);
	}//end testANewCaseIsEmpty()

	/**
	 * What is set on a case is read back, and two cases do not share state.
	 *
	 * @return void
	 */
	public function testEachCaseKeepsItsOwnValues(): void {
		$end  = new DateTimeImmutable('2026-12-31');
		$case = new TransitionPaymentCase();
		$case->employee    = ['grossMonthlySalary' => 3500.0, 'startDate' => '2020-01-01'];
		$case->contracts[] = ['startDate' => '2020-01-01', 'endDate' => '2026-12-31', 'hoursPerWeek' => 36, 'hourlyWage' => 22.5];
		$case->payslips[]  = ['period' => '2026-11', 'grossPay' => 3500.0, 'vakantiegeldRate' => 0.08];
		$case->end         = $end;

		$other = new TransitionPaymentCase();

		$this->assertSame(['grossMonthlySalary' => 3500.0, 'startDate' => '2020-01-01'], $case->employee);
		$this->assertCount(1, $case->contracts);
		$this->assertSame(36, $case->contracts[0]['hoursPerWeek']);
		$this->assertSame('2026-11', $case->payslips[0]['period']);
		$this->assertSame($end, $case->end);
		$this->assertSame([], $other->contracts);
		$this->assertSame([], $other->payslips);
	}//end testEachCaseKeepsItsOwnValues()
}//end class
