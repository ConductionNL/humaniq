<?php

/**
 * Payroll GL line building test
 *
 * The pure line-building steps of the payroll journal: cost lines per cost
 * centre and project, the VAT split off reimbursements, the liability credits,
 * and dropping zero lines while converting cents to euros.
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
 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-002
 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\PayrollGlLineBuilding;
use OCA\Humaniq\Service\PayrollJournalTotals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The line-building steps of PayrollGlLineBuilding.
 */
#[CoversClass(\OCA\Humaniq\Service\PayrollGlLineBuilding::class)]
#[UsesClass(\OCA\Humaniq\Service\PayrollJournalTotals::class)]
class PayrollGlLineBuildingTest extends TestCase {

	/**
	 * A host for the trait with fixed ledger accounts, exposing its private steps.
	 *
	 * @return object
	 */
	private function builder(): object {
		return new class {
			use PayrollGlLineBuilding;

			/**
			 * The ledger accounts.
			 *
			 * @var object
			 */
			public object $bookkeeping;

			/**
			 * Set fixed ledger accounts.
			 */
			public function __construct() {
				$this->bookkeeping = new class {
					/**
					 * @return string
					 */
					public function getGlPostAccountReimbursements(): string {
						return '4400';
					}

					/**
					 * @return string
					 */
					public function getGlPostAccountVat(): string {
						return '1520';
					}

					/**
					 * @return string
					 */
					public function getGlPostAccountWageTaxLiability(): string {
						return '1610';
					}

					/**
					 * @return string
					 */
					public function getGlPostAccountNetWagesLiability(): string {
						return '1620';
					}
				};
			}

			/**
			 * @param string $name The private step.
			 * @param array  $args Its named arguments.
			 *
			 * @return mixed
			 */
			public function call(string $name, array $args): mixed {
				return $this->$name(...$args);
			}
		};
	}//end builder()

	/**
	 * Allocated cents go per cost centre and project; the rest is one uncoded line.
	 *
	 * @return void
	 */
	public function testCostLinesSplitPerCostCentreAndProjectWithTheRestUncoded(): void {
		$allocations = [
			['payrollRunId' => 'run-1', 'costCenter' => 'CC1', 'projectId' => 'P1', 'gross' => 1000.10],
			['payrollRunId' => 'run-1', 'costCenter' => 'CC1', 'projectId' => 'P1', 'gross' => 500.00],
			['payrollRunId' => 'run-1', 'costCenter' => 'CC2', 'projectId' => '', 'gross' => 800.00],
			['payrollRunId' => 'run-1', 'costCenter' => '', 'projectId' => '', 'gross' => 300.00],
			['payrollRunId' => 'run-2', 'costCenter' => 'CC9', 'projectId' => '', 'gross' => 999.00],
			['payrollRunId' => 'run-1', 'costCenter' => 'CC3', 'projectId' => '', 'gross' => 'n/a'],
		];
		$cost = ['runId' => 'run-1', 'field' => 'gross', 'totalCents' => 380000, 'account' => '4000', 'description' => 'Loonkosten bruto'];

		$lines = $this->builder()->call('costLines', ['allocations' => $allocations, 'cost' => $cost]);

		$this->assertSame(
			[
				['side' => 'debit', 'accountNumber' => '4000', 'amount' => 150010, 'description' => 'Loonkosten bruto', 'costCenterCode' => 'CC1', 'projectCode' => 'P1'],
				['side' => 'debit', 'accountNumber' => '4000', 'amount' => 80000, 'description' => 'Loonkosten bruto', 'costCenterCode' => 'CC2'],
				['side' => 'debit', 'accountNumber' => '4000', 'amount' => 149990, 'description' => 'Loonkosten bruto'],
			],
			$lines
		);
		$this->assertSame(380000, array_sum(array_column($lines, 'amount')), 'The lines add up to the run total.');
	}//end testCostLinesSplitPerCostCentreAndProjectWithTheRestUncoded()

	/**
	 * Without allocations a cost total is one line.
	 *
	 * @return void
	 */
	public function testCostLinesWithoutAllocationsAreOneTotalLine(): void {
		$cost = ['runId' => 'run-1', 'field' => 'employerCharges', 'totalCents' => 64980, 'account' => '4100', 'description' => 'Werkgeverslasten sociale premies'];

		$this->assertSame(
			[['side' => 'debit', 'accountNumber' => '4100', 'amount' => 64980, 'description' => 'Werkgeverslasten sociale premies']],
			$this->builder()->call('costLines', ['allocations' => [], 'cost' => $cost])
		);
	}//end testCostLinesWithoutAllocationsAreOneTotalLine()

	/**
	 * The VAT is split off the reimbursements and clamped to them.
	 *
	 * @return void
	 */
	public function testReimbursementsSplitOffTheirVatClampedToTheReimbursement(): void {
		$builder = $this->builder();

		$this->assertSame([], $builder->call('reimbursementCandidates', ['reimbursementCents' => 0, 'vatCents' => 500]));

		$split = $builder->call('reimbursementCandidates', ['reimbursementCents' => 12100, 'vatCents' => 2100]);
		$this->assertSame(['4400', 10000], [$split[0]['accountNumber'], $split[0]['amount']]);
		$this->assertSame(['1520', 2100], [$split[1]['accountNumber'], $split[1]['amount']]);

		$clamped = $builder->call('reimbursementCandidates', ['reimbursementCents' => 1000, 'vatCents' => 5000]);
		$this->assertSame([0, 1000], array_column($clamped, 'amount'));

		$negative = $builder->call('reimbursementCandidates', ['reimbursementCents' => 1000, 'vatCents' => -50]);
		$this->assertSame([1000, 0], array_column($negative, 'amount'));
	}//end testReimbursementsSplitOffTheirVatClampedToTheReimbursement()

	/**
	 * Wage tax, net wages and pension are credited on their accounts.
	 *
	 * @return void
	 */
	public function testLiabilityCandidatesCreditWageTaxNetAndPension(): void {
		$lines = $this->builder()->call('liabilityCandidates', ['loonheffingCents' => 110200, 'netLiabilityCents' => 269800, 'pension' => ['cents' => 19000, 'account' => '1630', 'error' => null]]);

		$this->assertSame(['credit', 'credit', 'credit'], array_column($lines, 'side'));
		$this->assertSame(['1610', '1620', '1630'], array_column($lines, 'accountNumber'));
		$this->assertSame([110200, 269800, 19000], array_column($lines, 'amount'));
	}//end testLiabilityCandidatesCreditWageTaxNetAndPension()

	/**
	 * Zero and negative lines are dropped; the rest move from cents to euros.
	 *
	 * @return void
	 */
	public function testPositiveLinesDropEmptyLinesAndConvertToEuros(): void {
		$lines = $this->builder()->call('positiveLines', ['candidates' => [
			['side' => 'debit', 'amount' => 380001],
			['side' => 'debit', 'amount' => 0],
			['side' => 'credit', 'amount' => -5],
			['side' => 'credit', 'amount' => 99],
		]]);

		$this->assertSame([3800.01, 0.99], array_column($lines, 'amount'));
		$this->assertSame(['debit', 'credit'], array_column($lines, 'side'));
	}//end testPositiveLinesDropEmptyLinesAndConvertToEuros()

	/**
	 * The diagnostic names both totals and the excess in euros.
	 *
	 * @return void
	 */
	public function testInconsistentTotalsNamesBothTotalsAndTheExcess(): void {
		$this->assertSame(
			'Inconsistente runtotalen: loonheffing + netto (4500.00) overschrijdt bruto + werkgeverslasten (4449.80) met 50.20.',
			$this->builder()->call('inconsistentTotals', ['creditKnownCents' => 450000, 'debitTotalCents' => 444980])
		);
	}//end testInconsistentTotalsNamesBothTotalsAndTheExcess()

	/**
	 * A builder whose bookkeeping settings carry the given pension payable account.
	 *
	 * @param string $account The pension payable account ('' when none is set).
	 *
	 * @return object
	 */
	private function pensionBuilder(string $account): object {
		return new class($account) {
			use PayrollGlLineBuilding;

			public object $bookkeeping;

			public function __construct(string $account) {
				$this->bookkeeping = new class($account) {
					public function __construct(private readonly string $account) {
					}

					public function getGlPostAccountPensionPayable(): string {
						return $this->account;
					}
				};
			}

			public function call(string $name, array $args): mixed {
				return $this->$name(...$args);
			}
		};
	}//end pensionBuilder()

	/**
	 * A run without pension premium books no pension liability.
	 *
	 * @return void
	 */
	public function testNoPensionBooksNothing(): void {
		$totals = new PayrollJournalTotals(['totalPensionEmployee' => 0, 'totalPensionEmployer' => 0]);

		$this->assertSame(
			['cents' => 0, 'account' => '', 'error' => null],
			$this->pensionBuilder('2250')->call('pensionLiability', ['totals' => $totals, 'remainderCents' => 1000])
		);
	}//end testNoPensionBooksNothing()

	/**
	 * Employee and employer premium are credited together on the pension payable account when they fit the remainder.
	 *
	 * @return void
	 */
	public function testPensionIsBookedOnItsAccountWhenItFitsTheRemainder(): void {
		$totals = new PayrollJournalTotals(['totalPensionEmployee' => 100.00, 'totalPensionEmployer' => 50.00]);

		$this->assertSame(
			['cents' => 15000, 'account' => '2250', 'error' => null],
			$this->pensionBuilder('2250')->call('pensionLiability', ['totals' => $totals, 'remainderCents' => 20000])
		);
	}//end testPensionIsBookedOnItsAccountWhenItFitsTheRemainder()

	/**
	 * Premium without a pension payable account is not booked and the result says which setting is missing.
	 *
	 * @return void
	 */
	public function testPensionWithoutAnAccountIsNotBookedAndSaysSo(): void {
		$totals = new PayrollJournalTotals(['totalPensionEmployee' => 100.00, 'totalPensionEmployer' => 0]);

		$result = $this->pensionBuilder('')->call('pensionLiability', ['totals' => $totals, 'remainderCents' => 20000]);

		$this->assertSame('', $result['account']);
		$this->assertStringContainsString('glpost_account_pension_payable', (string)$result['error']);
	}//end testPensionWithoutAnAccountIsNotBookedAndSaysSo()

	/**
	 * Premium above the remainder is an inconsistent run that names the premium.
	 *
	 * @return void
	 */
	public function testPensionAboveTheRemainderIsAnInconsistentRun(): void {
		$totals = new PayrollJournalTotals(['totalPensionEmployee' => 300.00, 'totalPensionEmployer' => 0]);

		$result = $this->pensionBuilder('2250')->call('pensionLiability', ['totals' => $totals, 'remainderCents' => 20000]);

		$this->assertStringContainsString('Inconsistente runtotalen: pensioenpremie (300.00)', (string)$result['error']);
	}//end testPensionAboveTheRemainderIsAnInconsistentRun()
}//end class
