<?php

/**
 * OpeningBalanceIndex.
 *
 * Opening balances by employee and year, and each employee's first humaniq period of a year.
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
 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The context NlOpeningBalanceChecks reads (payroll-period-edge-cases D6):
 * opening balances by employee and year, and each employee's first humaniq
 * period of a year.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) PayPeriod::parse is the pure value-object factory every period reader uses.
 *
 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
 */
final class OpeningBalanceIndex {

	/**
	 * Index the balances and payslips.
	 *
	 * @param iterable<array<string, mixed>> $balances Every PayrollOpeningBalance.
	 * @param iterable<array<string, mixed>> $payslips Every Payslip.
	 *
	 * @return array{byEmployeeYear: array<string, array<int, array<string, mixed>>>, firstPeriod: array<string, array<int, string>>}
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
	 */
	public function build(iterable $balances, iterable $payslips): array {
		$byEmployeeYear = [];
		foreach ($balances as $balance) {
			$employeeId = trim((string)($balance['employeeId'] ?? ''));
			$year = (int)($balance['year'] ?? 0);
			if ($employeeId !== '' && $year !== 0) {
				$byEmployeeYear[$employeeId][$year] = $balance;
			}
		}

		return ['byEmployeeYear' => $byEmployeeYear, 'firstPeriod' => $this->firstPeriods(payslips: $payslips)];
	}//end build()

	/**
	 * Each employee's earliest payslip period per year.
	 *
	 * @param iterable<array<string, mixed>> $payslips Every Payslip.
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
	 */
	private function firstPeriods(iterable $payslips): array {
		$firstPeriod = [];
		$firstDay = [];
		foreach ($payslips as $payslip) {
			$employeeId = trim((string)($payslip['employeeId'] ?? ''));
			$period = $this->periodOf(payslip: $payslip);
			if ($period === null) {
				continue;
			}

			$year = (int)substr($period->id, 0, 4);
			if ($employeeId === '' || self::seenEarlier(known: ($firstDay[$employeeId][$year] ?? null), period: $period) === true) {
				continue;
			}

			$firstDay[$employeeId][$year] = $period->firstDay;
			$firstPeriod[$employeeId][$year] = $period->id;
		}

		return $firstPeriod;
	}//end firstPeriods()

	/**
	 * The payslip's pay period, or null when it does not parse.
	 *
	 * @param array<string, mixed> $payslip The Payslip.
	 *
	 * @return PayPeriod|null
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
	 */
	private function periodOf(array $payslip): PayPeriod|null {
		try {
			return PayPeriod::parse((string)($payslip['period'] ?? ''));
		} catch (InvalidArgumentException) {
			return null;
		}
	}//end periodOf()

	/**
	 * Whether a first day is already known for the employee and year that is
	 * not later than this period's.
	 *
	 * @param DateTimeImmutable|null $known  The earliest first day seen so far, null when none.
	 * @param PayPeriod              $period The period.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-003
	 */
	private static function seenEarlier(DateTimeImmutable|null $known, PayPeriod $period): bool {
		return $known !== null && $known <= $period->firstDay;
	}//end seenEarlier()
}//end class
