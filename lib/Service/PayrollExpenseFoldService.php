<?php

/**
 * Approved claims and recurring allowances in the payroll run.
 *
 * The run asks four things of this service. Which approved payroll-route
 * claims of an employee it pays: approved on or before the period's last day,
 * with no taxable part, and not held by another run (D1, D2). How every active
 * allowance covering the period splits into a taxed part for the gross and an
 * untaxed part for net (D4, through AllowanceSplitter). After the payslips are
 * saved, a stamp on each paid claim naming the run, and one WKR declaration
 * per untaxed allowance payment, upserted on its source reference (D5). And,
 * when the run is approved, the claims it paid are marked reimbursed (D2).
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
 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-002
 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\PayrollExpenseFoldServiceInterface;
use OCA\Humaniq\Payroll\TaxTables;
use Override;

/**
 * Selection, splitting and stamping of claims and allowances.
 *
 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
 */
class PayrollExpenseFoldService implements PayrollExpenseFoldServiceInterface {

	/**
	 * The WKR description per allowance kind.
	 *
	 * @var array<string, string>
	 */
	private const KIND_LABELS = [
		'thuiswerk' => 'Thuiswerkvergoeding',
		'reiskosten' => 'Reiskostenvergoeding',
		'telefoon' => 'Telefoonvergoeding',
	];

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $gateway  Reads the rows and writes the stamps.
	 * @param InternalWriteMarker  $marker   Marks the stamps as humaniq's own writes.
	 * @param AllowanceSplitter    $splitter The taxed and untaxed split.
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly InternalWriteMarker $marker,
		private readonly AllowanceSplitter $splitter = new AllowanceSplitter(),
	) {
	}//end __construct()

	/**
	 * The home-working day norm from the tables, or null when the tables do
	 * not carry it. A placeholder leaf counts as unverified.
	 *
	 * @param TaxTables $tables The run's tables.
	 *
	 * @return array{perDayCents: int, verified: bool}|null
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-002
	 */
	public function normFrom(TaxTables $tables): ?array {
		return $this->splitter->normFrom($tables);
	}//end normFrom()

	/**
	 * Everything the fold reads, once per run.
	 *
	 * @param array{perDayCents: int, verified: bool}|null $norm The home-working norm.
	 *
	 * @return array{norm: array{perDayCents: int, verified: bool}|null, expenses: list<array<string, mixed>>, allowances: list<array<string, mixed>>, arrangementsById: array<string, array<string, mixed>>, wkrByReference: array<string, string>}
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 */
	public function inputs(?array $norm): array {
		$arrangementsById = [];
		foreach ($this->rows('CommuteArrangement') as $arrangement) {
			$arrangementsById[self::idOf($arrangement)] = $arrangement;
		}

		$wkrByReference = [];
		foreach ($this->rows('WkrDeclaration') as $row) {
			$reference = (string)($row['sourceReference'] ?? '');
			if ($reference !== '') {
				$wkrByReference[$reference] = self::idOf($row);
			}
		}

		return [
			'norm' => $norm,
			'expenses' => $this->rows('Expense'),
			'allowances' => $this->rows('RecurringAllowance'),
			'arrangementsById' => $arrangementsById,
			'wkrByReference' => $wkrByReference,
		];
	}//end inputs()

	/**
	 * The claims and allowances one employee is paid in one run.
	 *
	 * @param array<string, mixed> $inputs     From inputs().
	 * @param string               $employeeId The employee.
	 * @param string               $period     The run's period, YYYY-MM.
	 * @param string               $runId      The run.
	 *
	 * @return array{claimCents: int, claimIds: list<string>, taxedCents: int, untaxedCents: int, lines: list<array<string, mixed>>, wkr: list<array<string, mixed>>}
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-002
	 */
	public function foldFor(array $inputs, string $employeeId, string $period, string $runId): array {
		$fold = new ExpenseFold();
		$lastDay = self::lastDay($period);
		if ($lastDay === null) {
			return $fold->totals;
		}

		$fold->inputs = $inputs;
		$fold->employeeId = $employeeId;
		$fold->period = $period;
		$fold->runId = $runId;
		$fold->lastDay = $lastDay;
		$this->foldClaims(fold: $fold);
		foreach ((array)$inputs['allowances'] as $allowance) {
			if ((string)($allowance['employeeId'] ?? '') === $employeeId && $this->splitter->covers(allowance: $allowance, period: $period) === true) {
				$this->foldAllowance(fold: $fold, allowance: $allowance);
			}
		}

		return $fold->totals;
	}//end foldFor()

	/**
	 * Add every payable claim of the employee.
	 *
	 * @param ExpenseFold $fold The fold.
	 *
	 * @return void
	 */
	private function foldClaims(ExpenseFold $fold): void {
		foreach ((array)$fold->inputs['expenses'] as $claim) {
			if ((string)($claim['employeeId'] ?? '') === $fold->employeeId && $this->isPayable(claim: $claim, fold: $fold) === true) {
				$fold->totals['claimCents'] += (int)round(((float)$claim['amount']) * 100);
				$fold->totals['claimIds'][] = self::idOf($claim);
			}
		}
	}//end foldClaims()

	/**
	 * Split one allowance that covers the period, list it, and declare its
	 * untaxed part under the WKR.
	 *
	 * @param ExpenseFold          $fold      The fold.
	 * @param array<string, mixed> $allowance The RecurringAllowance.
	 *
	 * @return void
	 */
	private function foldAllowance(ExpenseFold $fold, array $allowance): void {
		$arrangement = ($fold->inputs['arrangementsById'][(string)($allowance['commuteArrangementId'] ?? '')] ?? null);
		$split = $this->splitter->split(allowance: $allowance, arrangement: $arrangement, norm: $fold->inputs['norm']);
		$fold->totals['taxedCents'] += $split['taxedCents'];
		$fold->totals['untaxedCents'] += $split['untaxedCents'];
		$line = [
			'allowanceId' => self::idOf($allowance),
			'kind' => (string)($allowance['kind'] ?? ''),
			'status' => $split['status'],
			'taxed' => self::euros($split['taxedCents']),
			'untaxed' => self::euros($split['untaxedCents']),
			'wkrCategory' => $split['wkrCategory'],
		];
		$fold->totals['lines'][] = $line;
		if ($split['untaxedCents'] > 0) {
			$fold->totals['wkr'][] = self::wkrRow(fold: $fold, line: $line);
		}
	}//end foldAllowance()

	/**
	 * The WKR declaration of an allowance line's untaxed part, keyed on the
	 * allowance and the period.
	 *
	 * @param ExpenseFold          $fold The fold.
	 * @param array<string, mixed> $line The allowance line.
	 *
	 * @return array<string, mixed>
	 */
	private static function wkrRow(ExpenseFold $fold, array $line): array {
		return [
			'sourceReference' => 'allowance:' . $line['allowanceId'] . ':' . $fold->period,
			'amount' => $line['untaxed'],
			'wkrCategory' => $line['wkrCategory'],
			'employeeId' => $fold->employeeId,
			'date' => $fold->lastDay,
			'year' => (int)substr($fold->period, 0, 4),
			'description' => (self::KIND_LABELS[$line['kind']] ?? 'Vaste vergoeding') . ' ' . $fold->period,
		];
	}//end wkrRow()

	/**
	 * The payslip fields of a fold; none when nothing was folded, so a
	 * payslip without claims or allowances is unchanged.
	 *
	 * @param array<string, mixed> $fold From foldFor().
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 */
	public function payslipFields(array $fold): array {
		if ($fold['claimIds'] === [] && $fold['lines'] === []) {
			return [];
		}

		return [
			'reimbursements' => self::euros((int)$fold['claimCents']),
			'reimbursedExpenseIds' => $fold['claimIds'],
			'allowancesTaxed' => self::euros((int)$fold['taxedCents']),
			'allowancesUntaxed' => self::euros((int)$fold['untaxedCents']),
			'allowanceLines' => $fold['lines'],
		];
	}//end payslipFields()

	/**
	 * Stamp every paid claim with the run and period; unstamp a claim this
	 * run held before but no longer pays. An unchanged stamp is not written.
	 *
	 * @param list<array<string, mixed>> $expenses Every Expense.
	 * @param list<string>               $paidIds  The claims this run pays.
	 * @param string                     $runId    The run.
	 * @param string                     $period   The period.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 */
	public function stampClaims(array $expenses, array $paidIds, string $runId, string $period): void {
		foreach ($expenses as $claim) {
			$claimId = self::idOf($claim);
			$stamp = ['payrollRunId' => null, 'paidInPeriod' => null];
			if (in_array($claimId, $paidIds, true) === true) {
				$stamp = ['payrollRunId' => $runId, 'paidInPeriod' => $period];
			} else if ((string)($claim['payrollRunId'] ?? '') !== $runId) {
				continue;
			}

			if (self::carriesStamp(claim: $claim, stamp: $stamp) === false) {
				$this->write(payload: array_merge($claim, $stamp), schema: 'Expense', uuid: $claimId);
			}
		}
	}//end stampClaims()

	/**
	 * Whether the claim already carries the stamp's run and period.
	 *
	 * @param array<string, mixed>                                          $claim The Expense.
	 * @param array{payrollRunId: string|null, paidInPeriod: string|null} $stamp The stamp.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 */
	private static function carriesStamp(array $claim, array $stamp): bool {
		return ($claim['payrollRunId'] ?? null) === $stamp['payrollRunId'] && ($claim['paidInPeriod'] ?? null) === $stamp['paidInPeriod'];
	}//end carriesStamp()

	/**
	 * Upsert the WKR declarations of the run's allowance payments on their
	 * source reference, so a recalculation rewrites the same row.
	 *
	 * @param array<string, mixed>       $inputs           From inputs().
	 * @param list<array<string, mixed>> $rows             The rows of foldFor().
	 * @param string                     $administrationId The run's administration.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-003
	 */
	public function writeWkr(array $inputs, array $rows, string $administrationId): void {
		foreach ($rows as $row) {
			$uuid = ($inputs['wkrByReference'][(string)$row['sourceReference']] ?? null);
			$this->write(payload: array_merge($row, ['administrationId' => $administrationId]), schema: 'WkrDeclaration', uuid: $uuid);
		}
	}//end writeWkr()

	/**
	 * Mark every approved claim a run paid as reimbursed; returns the count.
	 *
	 * @param string $runId The approved run.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 */
	#[Override]
	public function markReimbursed(string $runId): int {
		if ($runId === '') {
			return 0;
		}

		$marked = 0;
		foreach ($this->rows('Expense') as $claim) {
			if ((string)($claim['payrollRunId'] ?? '') !== $runId || (string)($claim['status'] ?? '') !== 'approved') {
				continue;
			}

			$this->write(payload: array_merge($claim, ['status' => 'reimbursed', 'reimbursedAt' => gmdate('Y-m-d\TH:i:s\Z')]), schema: 'Expense', uuid: self::idOf($claim));
			++$marked;
		}

		return $marked;
	}//end markReimbursed()

	/**
	 * Whether a claim is paid by this run: an approved payroll claim with an
	 * untaxed amount, approved by the period's last day and held by no other run.
	 *
	 * @param array<string, mixed> $claim The Expense.
	 * @param ExpenseFold          $fold  The fold: the period's last day and the run.
	 *
	 * @return bool
	 */
	private function isPayable(array $claim, ExpenseFold $fold): bool {
		return $this->hasUntaxedAmount(claim: $claim) === true && self::isDueInRun(claim: $claim, fold: $fold) === true;
	}//end isPayable()

	/**
	 * Whether a claim is an approved payroll claim with an amount and no
	 * taxable part.
	 *
	 * @param array<string, mixed> $claim The Expense.
	 *
	 * @return bool
	 */
	private function hasUntaxedAmount(array $claim): bool {
		$isPayrollClaim = ((string)($claim['status'] ?? '') === 'approved' && (string)($claim['reimbursementRoute'] ?? '') === 'payroll');

		return $isPayrollClaim === true
			&& $this->splitter->positive($claim['amount'] ?? null) === true
			&& $this->splitter->positive($claim['taxableAmount'] ?? null) === false;
	}//end hasUntaxedAmount()

	/**
	 * Whether a claim was approved by the period's last day and no other run holds it.
	 *
	 * @param array<string, mixed> $claim The Expense.
	 * @param ExpenseFold          $fold  The fold: the period's last day and the run.
	 *
	 * @return bool
	 */
	private static function isDueInRun(array $claim, ExpenseFold $fold): bool {
		$heldBy = (string)($claim['payrollRunId'] ?? '');
		$approvedOn = substr((string)($claim['approvedAt'] ?? ''), 0, 10);

		return $approvedOn !== '' && $approvedOn <= $fold->lastDay && ($heldBy === '' || $heldBy === $fold->runId);
	}//end isDueInRun()

	/**
	 * One internal write, without the id fields.
	 *
	 * @param array<string, mixed> $payload The object.
	 * @param string               $schema  The schema.
	 * @param string|null          $uuid    The object, or null to create.
	 *
	 * @return void
	 */
	private function write(array $payload, string $schema, ?string $uuid): void {
		unset($payload['id'], $payload['@self']);
		$this->marker->runInternal(fn () => $this->gateway->save($payload, $schema, $uuid));
	}//end write()

	/**
	 * Every row of a schema; none when the register does not carry it yet.
	 *
	 * @param string $schema The schema.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function rows(string $schema): array {
		try {
			return array_values($this->gateway->loadAll($schema));
		} catch (\Throwable) {
			return [];
		}
	}//end rows()

	/**
	 * A period's last day, or null for a malformed period.
	 *
	 * @param string $period The period, YYYY-MM.
	 *
	 * @return string|null
	 */
	private static function lastDay(string $period): ?string {
		if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
			return null;
		}

		return date('Y-m-t', (int)strtotime($period . '-01'));
	}//end lastDay()

	/**
	 * A row's id.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private static function idOf(array $row): string {
		return (string)($row['id'] ?? ($row['@self']['id'] ?? ''));
	}//end idOf()

	/**
	 * Cents to euros.
	 *
	 * @param int $cents The amount in cents.
	 *
	 * @return float
	 */
	private static function euros(int $cents): float {
		return round($cents / 100, 2);
	}//end euros()

}//end class
