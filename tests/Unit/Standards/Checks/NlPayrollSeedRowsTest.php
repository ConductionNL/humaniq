<?php

/**
 * NL payroll seed rows test
 *
 * The seeded NL employee, contract, payslip and payroll run are the sample the
 * standards self-test runs its checks against, so their figures must agree with
 * each other: one person, one wage, and run totals that add up.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Standards\Checks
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
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Standards\Checks;

use OCA\Humaniq\Standards\Checks\NlPayrollChecks;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;

/**
 * The NL seed rows describe one consistent person and payroll run.
 */
#[CoversTrait(\OCA\Humaniq\Standards\Checks\NlPayrollSeedRows::class)]
#[UsesClass(\OCA\Humaniq\Standards\Checks\NlPayrollChecks::class)]
#[UsesTrait(\OCA\Humaniq\Standards\Checks\PayrollSampleFields::class)]
class NlPayrollSeedRowsTest extends TestCase {

	/**
	 * The four seeded schemas, one row each.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function rows(): array {
		$objects = NlPayrollChecks::seedObjects();
		$rows = [];
		foreach (['Employee', 'EmploymentContract', 'Payslip', 'PayrollRun'] as $schema) {
			$this->assertCount(1, $objects[$schema], $schema . ' seeds exactly one row.');
			$rows[$schema] = $objects[$schema][0];
		}

		return $rows;
	}//end rows()

	/**
	 * The contract and payslip belong to the seeded employee.
	 *
	 * @return void
	 */
	public function testContractAndPayslipBelongToTheSeededEmployee(): void {
		$rows = $this->rows();
		$employeeNumber = $rows['Employee']['employeeNumber'];

		$this->assertSame($employeeNumber, $rows['EmploymentContract']['employeeId']);
		$this->assertSame($employeeNumber, $rows['Payslip']['employeeId']);
		$this->assertSame($rows['Employee']['startDate'], $rows['EmploymentContract']['startDate']);
		$this->assertSame($rows['Payslip']['period'], $rows['PayrollRun']['period']);
		$this->assertSame('NL', $rows['Payslip']['jurisdiction']);
		$this->assertSame('NL', $rows['PayrollRun']['jurisdiction']);
	}//end testContractAndPayslipBelongToTheSeededEmployee()

	/**
	 * The payslip pays the employee's salary and its net is gross minus wage tax.
	 *
	 * @return void
	 */
	public function testPayslipFiguresFollowFromTheSalary(): void {
		$rows = $this->rows();
		$payslip = $rows['Payslip'];

		$this->assertEqualsWithDelta($rows['Employee']['grossMonthlySalary'], $payslip['grossPay'], 0.001);
		$this->assertEqualsWithDelta($payslip['grossPay'] - $payslip['loonheffing'], $payslip['nettoPay'], 0.001);
		$this->assertEqualsWithDelta($payslip['grossPay'] * $payslip['vakantiegeldRate'] / 100, $payslip['vakantiegeldReserved'], 0.001);
		$this->assertEqualsWithDelta($payslip['grossPay'] * $payslip['zvwRate'] / 100, $payslip['zvw'], 0.001);
		$this->assertEqualsWithDelta($payslip['nettoPay'], $payslip['netAPayer'], 0.001, 'The neutral net to pay mirrors the Dutch net.');
	}//end testPayslipFiguresFollowFromTheSalary()

	/**
	 * The payroll run totals the one payslip, and its ledger postings add up.
	 *
	 * @return void
	 */
	public function testRunTotalsAndLedgerPostingsAddUp(): void {
		$rows = $this->rows();
		$payslip = $rows['Payslip'];
		$run = $rows['PayrollRun'];
		$employerCharges = $payslip['werknemersverzekeringen'] + $payslip['zvw'];

		$this->assertEqualsWithDelta($payslip['grossPay'], $run['totalGross'], 0.001);
		$this->assertEqualsWithDelta($payslip['loonheffing'], $run['totalLoonheffing'], 0.001);
		$this->assertEqualsWithDelta($payslip['nettoPay'], $run['totalNet'], 0.001);
		$this->assertEqualsWithDelta($employerCharges, $run['totalEmployerCharges'], 0.001);
		$this->assertEqualsWithDelta($run['totalGross'] + $run['totalEmployerCharges'], $run['glExpensePosted'], 0.001);
		$this->assertEqualsWithDelta($run['totalLoonheffing'] + $run['totalEmployerCharges'], $run['glLiabilityPosted'], 0.001);
		$this->assertTrue($run['withholdingsClearedToZero']);
		$this->assertEqualsWithDelta(0.0, $run['withholdingLiabilityBalance'], 0.001);
	}//end testRunTotalsAndLedgerPostingsAddUp()

	/**
	 * The 30%-ruling sample clears the reduced salary norm it claims.
	 *
	 * @return void
	 */
	public function testThirtyPercentRulingClearsTheReducedSalaryNorm(): void {
		$employee = $this->rows()['Employee'];

		$this->assertTrue($employee['thirtyPercentRulingGranted']);
		$this->assertTrue($employee['thirtyPercentRulingReducedNormApplies']);
		$this->assertGreaterThan(36497.0, $employee['grossMonthlySalary'] * 12);
	}//end testThirtyPercentRulingClearsTheReducedSalaryNorm()
}//end class
