<?php

/**
 * Which expense claims a payroll run pays: an approved payroll claim with an
 * untaxed amount, approved by the period's last day and held by no other run.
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Whether one expense claim is paid by a payroll run.
 *
 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
 */
class PayableClaims {

	/**
	 * Constructor.
	 *
	 * @param AllowanceSplitter $splitter Tells a positive amount.
	 */
	public function __construct(
		private readonly AllowanceSplitter $splitter = new AllowanceSplitter(),
	) {
	}//end __construct()

	/**
	 * Whether a claim is paid by this run: an approved payroll claim with an
	 * untaxed amount, approved by the period's last day and held by no other run.
	 *
	 * @param array<string, mixed> $claim The Expense.
	 * @param ExpenseFold          $fold  The fold: the period's last day and the run.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-001
	 */
	public function isPayable(array $claim, ExpenseFold $fold): bool {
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
}//end class
