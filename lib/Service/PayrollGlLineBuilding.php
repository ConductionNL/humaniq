<?php

/**
 * The ledger line building of a payroll run: reimbursement, liability, cost and VAT lines.
 *
 * Kept in a trait so the owning class stays under the class-size limits.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * The ledger line building of a payroll run: reimbursement, liability, cost and VAT lines.
 *
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */
trait PayrollGlLineBuilding {

	/**
	 * The gross and employer-charge debit candidates, per cost centre and project when allocations exist.
	 *
	 * @param list<array<string, mixed>> $allocations The run's allocation lines.
	 * @param array<string, mixed>       $run         The PayrollRun object.
	 * @param array{gross: int, charges: int} $totals The run's gross and employer-charge totals in cents.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-002
	 */
	private function costCandidates(array $allocations, array $run, array $totals): array {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		return array_merge(
			$this->costLines(allocations: $allocations, cost: ['runId' => $runId, 'field' => 'gross', 'totalCents' => $totals['gross'], 'account' => $this->bookkeeping->getGlPostAccountGross(), 'description' => 'Loonkosten bruto']),
			$this->costLines(allocations: $allocations, cost: ['runId' => $runId, 'field' => 'employerCharges', 'totalCents' => $totals['charges'], 'account' => $this->bookkeeping->getGlPostAccountEmployerCharges(), 'description' => 'Werkgeverslasten sociale premies'])
		);
	}//end costCandidates()

	/**
	 * The diagnostic for a run whose credits exceed its debits.
	 *
	 * @param int $creditKnownCents The loonheffing + net credits in cents.
	 * @param int $debitTotalCents  The debit total in cents.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 */
	private function inconsistentTotals(int $creditKnownCents, int $debitTotalCents): string {
		return sprintf(
			'Inconsistente runtotalen: loonheffing + netto (%.2f) overschrijdt bruto + werkgeverslasten (%.2f) met %.2f.',
			($creditKnownCents / 100),
			($debitTotalCents / 100),
			(abs($creditKnownCents - $debitTotalCents) / 100)
		);
	}//end inconsistentTotals()

	/**
	 * The debit candidates for the reimbursements, the VAT split off the reimbursements account.
	 *
	 * @param int $reimbursementCents The run's reimbursements, in cents.
	 * @param int $vatCents           The VAT on the claims, in cents; clamped to the reimbursements.
	 *
	 * @return list<array<string, mixed>> No candidates when the run reimburses nothing.
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-004
	 */
	private function reimbursementCandidates(int $reimbursementCents, int $vatCents): array {
		if ($reimbursementCents <= 0) {
			return [];
		}

		$vatCents = min(max(0, $vatCents), $reimbursementCents);

		return [
			['side' => 'debit', 'accountNumber' => $this->bookkeeping->getGlPostAccountReimbursements(), 'amount' => ($reimbursementCents - $vatCents), 'description' => 'Declaraties en onbelaste vergoedingen'],
			['side' => 'debit', 'accountNumber' => $this->bookkeeping->getGlPostAccountVat(), 'amount' => $vatCents, 'description' => 'Te vorderen btw op declaraties'],
		];
	}//end reimbursementCandidates()

	/**
	 * The credit candidates: wage tax, net wages and the pension premium payable.
	 *
	 * @param int                                                       $loonheffingCents  The wage tax, in cents.
	 * @param int                                                       $netLiabilityCents The net wages liability, in cents.
	 * @param array{cents: int, account: string, error: string|null} $pension The pension liability.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 */
	private function liabilityCandidates(int $loonheffingCents, int $netLiabilityCents, array $pension): array {
		return [
			['side' => 'credit', 'accountNumber' => $this->bookkeeping->getGlPostAccountWageTaxLiability(), 'amount' => $loonheffingCents, 'description' => 'Loonheffing-schuld'],
			['side' => 'credit', 'accountNumber' => $this->bookkeeping->getGlPostAccountNetWagesLiability(), 'amount' => $netLiabilityCents, 'description' => 'Netto-loonschuld'],
			['side' => 'credit', 'accountNumber' => $pension['account'], 'amount' => $pension['cents'], 'description' => 'Pensioenpremie te betalen'],
		];
	}//end liabilityCandidates()

	/**
	 * The candidates with an amount, in euros; zero-amount lines are dropped
	 * (shillinq requires minItems: 2, which any run with totalGross > 0 satisfies).
	 *
	 * @param list<array<string, mixed>> $candidates The candidates, amounts in cents.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 */
	private function positiveLines(array $candidates): array {
		$lines = [];
		foreach ($candidates as $candidate) {
			if ($candidate['amount'] <= 0) {
				continue;
			}

			$candidate['amount'] = round(($candidate['amount'] / 100), 2);
			$lines[] = $candidate;
		}

		return $lines;
	}//end positiveLines()

	/**
	 * The pension payable credit of a run (payroll-engine-port-from-shillinq
	 * D4): the employee and the employer premiums together. The employer
	 * premium is already debited inside the employer charges and the
	 * employee premium is already out of net, so both sit in the balancing
	 * remainder; this credit takes them out of the net wages liability.
	 * A run with premiums and no pension payable account is refused, so no
	 * entry is written and the GL post records why.
	 *
	 * @param PayrollJournalTotals $totals         The run totals.
	 * @param int                  $remainderCents Debits minus wage tax and net, in cents.
	 *
	 * @return array{cents: int, account: string, error: string|null}
	 *
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-003
	 */
	private function pensionLiability(PayrollJournalTotals $totals, int $remainderCents): array {
		$cents = (max(0, $totals->cents('totalPensionEmployee')) + max(0, $totals->cents('totalPensionEmployer')));
		if ($cents === 0) {
			return ['cents' => 0, 'account' => '', 'error' => null];
		}

		$account = $this->bookkeeping->getGlPostAccountPensionPayable();
		if ($account === '') {
			return ['cents' => $cents, 'account' => '', 'error' => sprintf('Geen rekening voor te betalen pensioenpremie ingesteld (glpost_account_pension_payable); de run heeft %.2f pensioenpremie en wordt niet geboekt.', ($cents / 100))];
		}

		if ($cents > $remainderCents) {
			return ['cents' => $cents, 'account' => $account, 'error' => sprintf('Inconsistente runtotalen: pensioenpremie (%.2f) overschrijdt wat bruto + werkgeverslasten na loonheffing en netto overlaten (%.2f).', ($cents / 100), ($remainderCents / 100))];
		}

		return ['cents' => $cents, 'account' => $account, 'error' => null];
	}//end pensionLiability()

	/**
	 * The run's balance: its totals in cents, the debit total, and the net
	 * wages liability left after wage tax, net and the pension premiums, or
	 * the reason the run cannot be booked.
	 *
	 * payroll-expenses-and-allowances D6: reimbursements raise net with no
	 * wage cost behind them, so they carry their own debit line.
	 *
	 * @param PayrollJournalTotals $totals The run totals.
	 *
	 * @return array{error: string|null, cents: list<int>, debitTotalCents: int, netLiabilityCents: int, pension: array{cents: int, account: string, error: string|null}}
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-003
	 */
	private function ledgerBalance(PayrollJournalTotals $totals): array {
		$cents = $totals->centsInOrder();
		[$grossCents, $chargesCents, $loonheffingCents, $netCents, $reimbursementCents] = $cents;
		$debitTotalCents = ($grossCents + $chargesCents + $reimbursementCents);
		$remainderCents = ($debitTotalCents - $loonheffingCents - $netCents);
		if ($remainderCents < 0) {
			$error = $this->inconsistentTotals(creditKnownCents: ($loonheffingCents + $netCents), debitTotalCents: $debitTotalCents);
			$noPension = ['cents' => 0, 'account' => '', 'error' => null];

			return ['error' => $error, 'cents' => $cents, 'debitTotalCents' => $debitTotalCents, 'netLiabilityCents' => 0, 'pension' => $noPension];
		}

		$pension = $this->pensionLiability(totals: $totals, remainderCents: $remainderCents);
		$netLiabilityCents = ($netCents + $remainderCents - $pension['cents']);

		return ['error' => $pension['error'], 'cents' => $cents, 'debitTotalCents' => $debitTotalCents, 'netLiabilityCents' => $netLiabilityCents, 'pension' => $pension];
	}//end ledgerBalance()

	/**
	 * Every journal line the run could carry, before the zero lines are
	 * dropped: the cost lines, the reimbursement lines and the liabilities.
	 *
	 * @param array{run: array<string, mixed>, allocations: list<array<string, mixed>>, vatCents: int} $input   The run, its allocation lines and the VAT on its claims in cents.
	 * @param array{error: string|null, cents: list<int>, debitTotalCents: int, netLiabilityCents: int, pension: array{cents: int, account: string, error: string|null}} $balance The run's balance from ledgerBalance().
	 *
	 * @return list<array<string, mixed>> The candidate lines.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 */
	private function lineCandidates(array $input, array $balance): array {
		[$grossCents, $chargesCents, $loonheffingCents, , $reimbursementCents] = $balance['cents'];

		return array_merge(
			$this->costCandidates(allocations: $input['allocations'], run: $input['run'], totals: ['gross' => $grossCents, 'charges' => $chargesCents]),
			$this->reimbursementCandidates(reimbursementCents: $reimbursementCents, vatCents: $input['vatCents']),
			$this->liabilityCandidates(loonheffingCents: $loonheffingCents, netLiabilityCents: $balance['netLiabilityCents'], pension: $balance['pension'])
		);
	}//end lineCandidates()

	/**
	 * The debit lines of one cost total, per cost centre and project of the
	 * run's allocation lines in the order they first appear, plus one line
	 * without codes for whatever they do not cover (payroll-cost-allocation
	 * D4). Without allocation lines: the one total line as before.
	 *
	 * @param list<array<string, mixed>>                                                                $allocations The allocation lines.
	 * @param array{runId: string, field: string, totalCents: int, account: string, description: string} $cost        The run (so another run's lines are never booked), the allocation field (gross or employerCharges), the run total in cents, the debit account and the line description.
	 *
	 * @return list<array<string, mixed>> Lines with the amount in cents.
	 *
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-002
	 */
	private function costLines(array $allocations, array $cost): array {
		$groups = $this->costGroups(allocations: $allocations, cost: $cost);
		$uncoded = ($cost['totalCents'] - array_sum(array_column($groups, 'cents')));
		$lines = [];
		foreach ($groups as $group) {
			$line = ['side' => 'debit', 'accountNumber' => $cost['account'], 'amount' => $group['cents'], 'description' => $cost['description']];
			if ($group['costCenterCode'] === '') {
				$uncoded += $group['cents'];
				continue;
			}

			$line['costCenterCode'] = $group['costCenterCode'];
			if ($group['projectCode'] !== '') {
				$line['projectCode'] = $group['projectCode'];
			}

			$lines[] = $line;
		}

		$lines[] = ['side' => 'debit', 'accountNumber' => $cost['account'], 'amount' => $uncoded, 'description' => $cost['description']];

		return $lines;
	}//end costLines()

	/**
	 * The run's allocated cents per cost centre and project, in the order
	 * they first appear; lines of another run or without a numeric amount
	 * are skipped.
	 *
	 * @param list<array<string, mixed>>                                                                $allocations The allocation lines.
	 * @param array{runId: string, field: string, totalCents: int, account: string, description: string} $cost        The cost total; its run and allocation field are read.
	 *
	 * @return array<string, array{costCenterCode: string, projectCode: string, cents: int}>
	 */
	private function costGroups(array $allocations, array $cost): array {
		$field = $cost['field'];
		$groups = [];
		foreach ($allocations as $row) {
			if ((string)($row['payrollRunId'] ?? '') !== $cost['runId'] || is_numeric($row[$field] ?? null) === false) {
				continue;
			}

			$costCenter = trim((string)($row['costCenter'] ?? ''));
			$project = trim((string)($row['projectId'] ?? ''));
			$key = $costCenter . '|' . $project;
			$groups[$key] = ($groups[$key] ?? ['costCenterCode' => $costCenter, 'projectCode' => $project, 'cents' => 0]);
			$groups[$key]['cents'] += (int)round(((float)$row[$field]) * 100);
		}

		return $groups;
	}//end costGroups()

	/**
	 * The WageCostAllocation lines of one run; none when they cannot be read
	 * (the journal then books one line per total, as before).
	 *
	 * @param string $runId The run.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-002
	 */
	private function allocationRowsForRun(string $runId): array {
		try {
			$rows = $this->objectService()->setRegister($this->register())->setSchema('WageCostAllocation')->findAll(['limit' => 100000, 'filters' => ['payrollRunId' => $runId]]);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollGLPostService: kon de kostenverdeling niet laden: ' . $e->getMessage());
			return [];
		}

		return array_values(array_filter($this->normaliseRows($rows), static fn (array $row): bool => (string)($row['payrollRunId'] ?? '') === $runId));
	}//end allocationRowsForRun()

	/**
	 * The VAT on the claims this run reimburses, in cents (REQ-RCPT-008). A
	 * failed read books no VAT apart: the whole reimbursement then stays on
	 * the reimbursements account, as before.
	 *
	 * @param string $runId The run.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/receipt-ocr/spec.md#requirement-a-claim-shall-record-its-vat-and-finance-shall-see-the-vat-to-reclaim-per-period-req-rcpt-008
	 */
	private function reclaimableVatCents(string $runId): int {
		try {
			$rows = $this->objectService()->setRegister($this->register())->setSchema('Expense')->findAll(['limit' => 100000, 'filters' => ['payrollRunId' => $runId]]);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollGLPostService: kon de btw van de declaraties niet laden: ' . $e->getMessage());
			return 0;
		}

		$cents = 0;
		foreach ($this->normaliseRows($rows) as $row) {
			$vat = ($row['vatAmount'] ?? null);
			if ((string)($row['payrollRunId'] ?? '') === $runId && is_numeric($vat) === true && (float)$vat > 0.0) {
				$cents += (int)round(((float)$vat) * 100);
			}
		}

		return $cents;
	}//end reclaimableVatCents()
}//end trait
