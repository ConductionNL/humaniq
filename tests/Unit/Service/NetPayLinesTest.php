<?php

/**
 * Unit tests for NetPayLines: the SEPA line of one payslip in a net-pay batch.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\NetPayLines;
use PHPUnit\Framework\TestCase;

/**
 * One payslip becomes a payment line, nothing, or an error naming it.
 */
class NetPayLinesTest extends TestCase {

	/**
	 * The lookup context with one employee, found by id, slug or number.
	 *
	 * @param array<string, mixed> $employee The employee.
	 *
	 * @return array<string, mixed>
	 */
	private static function context(array $employee): array {
		return ['period' => '2026-11', 'index' => [['emp-1' => $employee], ['jan' => $employee], ['E001' => $employee]]];
	}//end context()

	/**
	 * A positive net pay to an employee with an IBAN gives the SEPA line.
	 *
	 * @return void
	 */
	public function testPaidPayslipGivesItsLine(): void {
		$employee = ['id' => 'emp-1', 'firstName' => 'Jan', 'lastName' => 'Jansen', 'iban' => ' NL91ABNA0417164300 '];

		[$line, $error] = (new NetPayLines())->forPayslip(payslip: ['@self' => ['id' => 'ps-1'], 'nettoPay' => '2345.675', 'employeeId' => 'jan'], context: self::context(employee: $employee));

		$this->assertNull($error);
		$this->assertSame([
			'payeeId'          => 'emp-1',
			'payeeName'        => 'Jan Jansen',
			'creditorIban'     => 'NL91ABNA0417164300',
			'amount'           => 2345.68,
			'remittanceInfo'   => 'Salaris 2026-11',
			'apTransactionRef' => 'ps-1',
		], $line);
	}//end testPaidPayslipGivesItsLine()

	/**
	 * A zero net pay gives neither a line nor an error.
	 *
	 * @return void
	 */
	public function testZeroNetPayIsLeftOutSilently(): void {
		$this->assertSame([null, null], (new NetPayLines())->forPayslip(payslip: ['id' => 'ps-2', 'nettoPay' => 0], context: self::context(employee: [])));
	}//end testZeroNetPayIsLeftOutSilently()

	/**
	 * A missing or negative net pay is an error naming the payslip.
	 *
	 * @return void
	 */
	public function testMissingOrNegativeNetPayIsAnError(): void {
		$lines = new NetPayLines();

		$this->assertSame([null, 'Loonstrook ps-3: nettoPay ontbreekt of is niet numeriek.'], $lines->forPayslip(payslip: ['id' => 'ps-3'], context: self::context(employee: [])));
		$this->assertSame([null, 'Loonstrook onbekend: nettoPay is negatief.'], $lines->forPayslip(payslip: ['nettoPay' => -1], context: self::context(employee: [])));
	}//end testMissingOrNegativeNetPayIsAnError()

	/**
	 * An unknown employee, or one without an IBAN, is an error naming both.
	 *
	 * @return void
	 */
	public function testUnknownEmployeeOrMissingIbanIsAnError(): void {
		$lines    = new NetPayLines();
		$employee = ['id' => 'emp-1', 'tenaamstelling' => 'J. Jansen', 'iban' => ' '];

		$this->assertSame(
			[null, 'Loonstrook ps-4: werknemer "nobody" niet gevonden.'],
			$lines->forPayslip(payslip: ['id' => 'ps-4', 'nettoPay' => 10, 'employeeId' => 'nobody'], context: self::context(employee: $employee))
		);
		$this->assertSame(
			[null, 'Loonstrook ps-5: werknemer J. Jansen heeft geen IBAN.'],
			$lines->forPayslip(payslip: ['id' => 'ps-5', 'nettoPay' => 10, 'employeeId' => 'E001'], context: self::context(employee: $employee))
		);
	}//end testUnknownEmployeeOrMissingIbanIsAnError()
}//end class
