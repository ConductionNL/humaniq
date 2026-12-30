<?php

/**
 * PayrollUnpaidInputs unit tests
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
 * @spec openspec/specs/payroll-run-checks/spec.md#REQ-PRK-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayrollUnpaidInputs;
use PHPUnit\Framework\TestCase;

/**
 * Approved timesheets and payroll expense claims that no payroll run pays are found.
 */
class PayrollUnpaidInputsTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var PayrollUnpaidInputs
	 */
	private PayrollUnpaidInputs $inputs;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->inputs = new PayrollUnpaidInputs();

	}//end setUp()

	/**
	 * An approved, unpaid timesheet of this or an earlier period is reported.
	 *
	 * @return void
	 */
	public function testReportsApprovedUnpaidTimesheetsUpToThePeriod(): void {
		$timesheets = [
			['employeeId' => 'e1', 'status' => 'approved', 'period' => '2026-03'],
			['employeeId' => 'e2', 'status' => 'approved', 'period' => '2026-02', 'payrollRunId' => ''],
			['employeeId' => 'e3', 'status' => 'approved', 'period' => '2026-04'],
			['employeeId' => 'e4', 'status' => 'approved', 'period' => '2026-03', 'payrollRunId' => 'run-1'],
			['employeeId' => 'e5', 'status' => 'submitted', 'period' => '2026-03'],
		];

		$result = $this->inputs->find('2026-03', $timesheets, []);

		self::assertSame(
			[
				['employeeId' => 'e1', 'message' => 'Een goedgekeurde urenstaat van 2026-03 wordt door geen loonrun betaald.', 'ruleId' => 'timesheet'],
				['employeeId' => 'e2', 'message' => 'Een goedgekeurde urenstaat van 2026-02 wordt door geen loonrun betaald.', 'ruleId' => 'timesheet'],
			],
			$result
		);

	}//end testReportsApprovedUnpaidTimesheetsUpToThePeriod()

	/**
	 * An approved payroll claim, unpaid and approved on or before the period's last day, is reported.
	 *
	 * @return void
	 */
	public function testReportsApprovedPayrollClaimsUpToTheLastDay(): void {
		$base   = ['status' => 'approved', 'reimbursementRoute' => 'payroll'];
		$claims = [
			$base + ['employeeId' => 'on-last-day', 'approvedAt' => '2026-02-28T17:00:00+01:00'],
			$base + ['employeeId' => 'earlier', 'approvedAt' => '2026-01-15'],
			$base + ['employeeId' => 'next-month', 'approvedAt' => '2026-03-01T00:00:00Z'],
			$base + ['employeeId' => 'no-date'],
			$base + ['employeeId' => 'paid', 'approvedAt' => '2026-02-10', 'payrollRunId' => 'run-2'],
			['employeeId' => 'bank', 'status' => 'approved', 'reimbursementRoute' => 'bank', 'approvedAt' => '2026-02-10'],
			['employeeId' => 'draft', 'status' => 'draft', 'reimbursementRoute' => 'payroll', 'approvedAt' => '2026-02-10'],
		];

		$result = $this->inputs->find('2026-02', [], $claims);

		self::assertSame(['on-last-day', 'earlier'], array_column($result, 'employeeId'));
		self::assertSame(['expense', 'expense'], array_column($result, 'ruleId'));
		self::assertSame('Een goedgekeurde declaratie voor de salarisrun wordt door geen loonrun betaald.', $result[0]['message']);

	}//end testReportsApprovedPayrollClaimsUpToTheLastDay()

	/**
	 * Timesheets come before claims in the result.
	 *
	 * @return void
	 */
	public function testListsTimesheetsBeforeClaims(): void {
		$timesheets = [['employeeId' => 'e1', 'status' => 'approved', 'period' => '2026-05']];
		$claims     = [['employeeId' => 'e2', 'status' => 'approved', 'reimbursementRoute' => 'payroll', 'approvedAt' => '2026-05-31']];

		$result = $this->inputs->find('2026-05', $timesheets, $claims);

		self::assertSame(['timesheet', 'expense'], array_column($result, 'ruleId'));
		self::assertSame(['e1', 'e2'], array_column($result, 'employeeId'));

	}//end testListsTimesheetsBeforeClaims()

	/**
	 * Without a period no claim is reported, and a timesheet has nothing to compare below.
	 *
	 * @return void
	 */
	public function testEmptyPeriodReportsNoClaims(): void {
		$claims = [['employeeId' => 'e1', 'status' => 'approved', 'reimbursementRoute' => 'payroll', 'approvedAt' => '2026-05-01']];

		self::assertSame([], $this->inputs->find('', [], $claims));
		self::assertSame([], $this->inputs->find('', [['employeeId' => 'e2', 'status' => 'approved', 'period' => '2026-05']], []));

	}//end testEmptyPeriodReportsNoClaims()

	/**
	 * Missing fields read as empty, so the employee id and period default to ''.
	 *
	 * @return void
	 */
	public function testMissingFieldsDefaultToEmpty(): void {
		$result = $this->inputs->find('2026-05', [['status' => 'approved']], []);

		self::assertSame(
			[['employeeId' => '', 'message' => 'Een goedgekeurde urenstaat van  wordt door geen loonrun betaald.', 'ruleId' => 'timesheet']],
			$result
		);

	}//end testMissingFieldsDefaultToEmpty()
}//end class
