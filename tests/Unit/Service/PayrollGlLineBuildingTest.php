<?php

/**
 * The journal line building of a payroll GL post.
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
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayrollGlLineBuilding;
use OCA\Humaniq\Service\PayrollJournalTotals;
use PHPUnit\Framework\TestCase;

/**
 * Cost lines split by cost centre and project with the uncoded remainder last,
 * reimbursements split off their VAT, zero lines drop out and a pension that
 * cannot be booked says why.
 *
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
 */
class PayrollGlLineBuildingTest extends TestCase {

	/**
	 * A host class whose bookkeeping answers fixed account numbers.
	 *
	 * @return object
	 */
	private function host(string $pensionAccount='2250'): object {
		$bookkeeping = new class($pensionAccount) {

			public function __construct(private readonly string $pension) {
			}

			public function getGlPostAccountGross(): string {
				return '4000';
			}

			public function getGlPostAccountEmployerCharges(): string {
				return '4010';
			}

			public function getGlPostAccountReimbursements(): string {
				return '4500';
			}

			public function getGlPostAccountVat(): string {
				return '1520';
			}

			public function getGlPostAccountWageTaxLiability(): string {
				return '2200';
			}

			public function getGlPostAccountNetWagesLiability(): string {
				return '2210';
			}

			public function getGlPostAccountPensionPayable(): string {
				return $this->pension;
			}
		};

		return new class($bookkeeping) {

			use PayrollGlLineBuilding;

			public function __construct(private readonly object $bookkeeping) {
			}

			public function call(string $method, mixed ...$args): mixed {
				return $this->$method(...$args);
			}
		};
	}//end host()

	public function testCostLinesSplitByCostCentreAndProjectAndKeepTheUncodedRemainderLast(): void {
		$allocations = [
			['payrollRunId' => 'r1', 'costCenter' => 'CC1', 'projectId' => 'P1', 'gross' => 1000.00],
			['payrollRunId' => 'r1', 'costCenter' => 'CC1', 'projectId' => 'P1', 'gross' => 500.00],
			['payrollRunId' => 'r1', 'costCenter' => 'CC2', 'projectId' => '', 'gross' => 250.00],
			['payrollRunId' => 'other', 'costCenter' => 'CC9', 'projectId' => '', 'gross' => 9999.00],
		];
		$cost = ['runId' => 'r1', 'field' => 'gross', 'totalCents' => 200000, 'account' => '4000', 'description' => 'Loonkosten bruto'];

		$lines = $this->host()->call('costLines', $allocations, $cost);

		$this->assertCount(3, $lines);
		$this->assertSame(150000, $lines[0]['amount']);
		$this->assertSame('CC1', $lines[0]['costCenterCode']);
		$this->assertSame('P1', $lines[0]['projectCode']);
		$this->assertSame(25000, $lines[1]['amount']);
		$this->assertArrayNotHasKey('projectCode', $lines[1]);
		$this->assertSame(25000, $lines[2]['amount']);
		$this->assertArrayNotHasKey('costCenterCode', $lines[2]);
	}

	public function testAnAllocationWithoutACostCentreJoinsTheUncodedRemainder(): void {
		$allocations = [['payrollRunId' => 'r1', 'costCenter' => '', 'projectId' => '', 'gross' => 100.00]];
		$cost        = ['runId' => 'r1', 'field' => 'gross', 'totalCents' => 30000, 'account' => '4000', 'description' => 'x'];

		$lines = $this->host()->call('costLines', $allocations, $cost);

		$this->assertCount(1, $lines);
		$this->assertSame(30000, $lines[0]['amount']);
	}

	public function testCostCandidatesCoverGrossAndEmployerCharges(): void {
		$lines = $this->host()->call('costCandidates', [], ['id' => 'r1'], ['gross' => 100000, 'charges' => 20000]);

		$this->assertSame('4000', $lines[0]['accountNumber']);
		$this->assertSame(100000, $lines[0]['amount']);
		$this->assertSame('4010', $lines[1]['accountNumber']);
		$this->assertSame(20000, $lines[1]['amount']);
	}

	public function testReimbursementIsSplitIntoNetAndReclaimableVat(): void {
		$lines = $this->host()->call('reimbursementCandidates', 12100, 2100);

		$this->assertSame('4500', $lines[0]['accountNumber']);
		$this->assertSame(10000, $lines[0]['amount']);
		$this->assertSame('1520', $lines[1]['accountNumber']);
		$this->assertSame(2100, $lines[1]['amount']);
	}

	public function testVatIsCappedAtTheReimbursementAndNothingIsBookedForZero(): void {
		$lines = $this->host()->call('reimbursementCandidates', 1000, 5000);

		$this->assertSame(0, $lines[0]['amount']);
		$this->assertSame(1000, $lines[1]['amount']);
		$this->assertSame([], $this->host()->call('reimbursementCandidates', 0, 100));
	}

	public function testLiabilityCandidatesNameTheThreeCreditAccounts(): void {
		$lines = $this->host()->call('liabilityCandidates', 900, 2900, ['account' => '2250', 'cents' => 300]);

		$this->assertSame(['2200', '2210', '2250'], array_column($lines, 'accountNumber'));
		$this->assertSame(['credit', 'credit', 'credit'], array_column($lines, 'side'));
		$this->assertSame([900, 2900, 300], array_column($lines, 'amount'));
	}

	public function testPositiveLinesDropZeroAmountsAndTurnCentsIntoEuros(): void {
		$lines = $this->host()->call('positiveLines', [['amount' => 0], ['amount' => 12345], ['amount' => -5]]);

		$this->assertSame([['amount' => 123.45]], $lines);
	}

	public function testInconsistentTotalsNameBothSidesAndTheDifference(): void {
		$message = $this->host()->call('inconsistentTotals', 150000, 100000);

		$this->assertSame('Inconsistente runtotalen: loonheffing + netto (1500.00) overschrijdt bruto + werkgeverslasten (1000.00) met 500.00.', $message);
	}

	public function testNoPensionBooksNothing(): void {
		$totals = new PayrollJournalTotals(['totalPensionEmployee' => 0, 'totalPensionEmployer' => 0]);

		$this->assertSame(['cents' => 0, 'account' => '', 'error' => null], $this->host()->call('pensionLiability', $totals, 1000));
	}

	public function testPensionIsBookedOnItsAccountWhenItFitsTheRemainder(): void {
		$totals = new PayrollJournalTotals(['totalPensionEmployee' => 100.00, 'totalPensionEmployer' => 50.00]);

		$this->assertSame(['cents' => 15000, 'account' => '2250', 'error' => null], $this->host()->call('pensionLiability', $totals, 20000));
	}

	public function testPensionWithoutAnAccountIsNotBookedAndSaysSo(): void {
		$totals = new PayrollJournalTotals(['totalPensionEmployee' => 100.00, 'totalPensionEmployer' => 0]);

		$result = $this->host('')->call('pensionLiability', $totals, 20000);

		$this->assertSame('', $result['account']);
		$this->assertStringContainsString('glpost_account_pension_payable', (string) $result['error']);
	}

	public function testPensionAboveTheRemainderIsAnInconsistentRun(): void {
		$totals = new PayrollJournalTotals(['totalPensionEmployee' => 300.00, 'totalPensionEmployer' => 0]);

		$result = $this->host()->call('pensionLiability', $totals, 20000);

		$this->assertStringContainsString('Inconsistente runtotalen: pensioenpremie (300.00)', (string) $result['error']);
	}
}
