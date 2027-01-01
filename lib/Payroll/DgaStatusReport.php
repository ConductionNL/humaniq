<?php

/**
 * DGA status report
 *
 * The figures the self-service DGA status shows for a director-major
 * shareholder: the gebruikelijkloon verdict, the annualised gross salary and
 * the year norm of the newest loaded tax tables. Pure: no register read or
 * write, no caching.
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll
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
 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll;

use OCA\Humaniq\Standards\Checks\NlDgaChecks;

/**
 * The DGA status figures of one Employee.
 *
 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-006
 */
final class DgaStatusReport {

	/**
	 * The status body of a DGA Employee.
	 *
	 * The verdict is the shipped `nl-gebruikelijkloon-norm` predicate, never a
	 * second norm comparison; the figures shown next to it use the same
	 * annualisation and the same tables.
	 *
	 * @param array<string, mixed> $employee The DGA Employee.
	 *
	 * @return array{isDga: true, grossAnnualSalaryCents: int, jaarnormCents: int, met: bool, justification: string|null}
	 *
	 * @spec openspec/specs/single-person-modes/spec.md#REQ-SPM-006
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) NlDgaChecks' predicate is a pure static check over the Employee array, reused here by design (REQ-SPM-006).
	 */
	public function forEmployee(array $employee): array {
		$justification = trim((string)($employee['gebruikelijkloonJustification'] ?? ''));

		return [
			'isDga' => true,
			'grossAnnualSalaryCents' => self::grossAnnualCents(employee: $employee),
			'jaarnormCents' => self::jaarnormCents(),
			'met' => NlDgaChecks::meetsGebruikelijkloonNorm($employee),
			'justification' => ($justification === '' ? null : $justification),
		];
	}//end forEmployee()

	/**
	 * The employee's gross annual salary in cents, 0 when no monthly salary is on record.
	 *
	 * @param array<string, mixed> $employee The Employee.
	 *
	 * @return int
	 */
	private static function grossAnnualCents(array $employee): int {
		$grossMonthly = ($employee['grossMonthlySalary'] ?? null);
		return (is_numeric($grossMonthly) === true ? (int)round(((float)$grossMonthly) * 12 * 100) : 0);
	}//end grossAnnualCents()

	/**
	 * The gebruikelijkloon year norm of the newest loaded tax tables, 0 when none are loaded.
	 *
	 * @return int Cents.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TaxTables is a pure value-object factory with static load/fromDocument/isBundled, the precedent PayrollRunService and NlPayrollChecks already use.
	 */
	private static function jaarnormCents(): int {
		$ids = TaxTables::availableIds();
		return ($ids === []) ? 0 : TaxTables::load(max($ids))->gebruikelijkloon()['jaarnormCents'];
	}//end jaarnormCents()
}//end class
