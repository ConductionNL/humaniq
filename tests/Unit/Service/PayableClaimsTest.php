<?php

/**
 * A payroll run pays an approved payroll claim with an untaxed amount,
 * approved by the period's last day and held by no other run.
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
 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\ExpenseFold;
use OCA\Humaniq\Service\PayableClaims;
use PHPUnit\Framework\TestCase;

class PayableClaimsTest extends TestCase {

	/**
	 * The December run.
	 *
	 * @return ExpenseFold
	 */
	private static function fold(): ExpenseFold {
		$fold = new ExpenseFold();
		$fold->runId = 'run-12';
		$fold->lastDay = '2026-12-31';
		return $fold;
	}

	/**
	 * A payable claim, with overrides.
	 *
	 * @param array<string, mixed> $fields Overrides.
	 *
	 * @return array<string, mixed>
	 */
	private static function claim(array $fields=[]): array {
		return $fields + ['status' => 'approved', 'reimbursementRoute' => 'payroll', 'amount' => '25.00', 'taxableAmount' => '0', 'approvedAt' => '2026-12-15T10:00:00Z', 'payrollRunId' => ''];
	}

	public function testAnApprovedUntaxedPayrollClaimIsPaid(): void {
		$claims = new PayableClaims();

		$this->assertTrue($claims->isPayable(claim: self::claim(), fold: self::fold()));
		$this->assertTrue($claims->isPayable(claim: self::claim(['payrollRunId' => 'run-12', 'approvedAt' => '2026-12-31']), fold: self::fold()));
	}

	public function testAClaimThatIsNotAnUntaxedPayrollClaimIsNotPaid(): void {
		$claims = new PayableClaims();

		$this->assertFalse($claims->isPayable(claim: self::claim(['status' => 'submitted']), fold: self::fold()));
		$this->assertFalse($claims->isPayable(claim: self::claim(['reimbursementRoute' => 'bank']), fold: self::fold()));
		$this->assertFalse($claims->isPayable(claim: self::claim(['amount' => '0']), fold: self::fold()));
		$this->assertFalse($claims->isPayable(claim: self::claim(['taxableAmount' => '5.00']), fold: self::fold()));
	}

	public function testALateOrHeldClaimIsNotPaid(): void {
		$claims = new PayableClaims();

		$this->assertFalse($claims->isPayable(claim: self::claim(['approvedAt' => '2027-01-01']), fold: self::fold()));
		$this->assertFalse($claims->isPayable(claim: self::claim(['approvedAt' => '']), fold: self::fold()));
		$this->assertFalse($claims->isPayable(claim: self::claim(['payrollRunId' => 'run-11']), fold: self::fold()));
	}
}
