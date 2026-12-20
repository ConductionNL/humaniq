<?php

/**
 * Department Figures
 *
 * department-figures: the two figures the existing services do not compute
 * for a set of people. The absence frequency (meldingsfrequentie) is the
 * number of sick reports whose first sick day falls in the window, divided
 * by the average number of people in it, annualised (design.md D2). The
 * wage cost of a set sums its payslips' gross pay plus the run's employer
 * charge share, because employer charges are held per run and not per
 * payslip (design.md D1). Pure: the caller loads the records.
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
 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use DateTimeImmutable;

/**
 * Absence frequency and wage cost of a set of people.
 *
 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
 */
class DepartmentFigures {

	/**
	 * Payroll run statuses whose totals are final (the payroll-cost trend's
	 * own list).
	 *
	 * @var array<int, string>
	 */
	private const FINALISED_STATUSES = ['approved', 'posted', 'paid'];

	/**
	 * Sick reports per employee per year in the window, or null when nobody
	 * was in the set (null, never zero, like the absence rate).
	 *
	 * @param list<array<string, mixed>> $cases  SickLeaveCase records.
	 * @param array<string, float>       $shares Employee id to share of the window.
	 * @param DateTimeImmutable          $start  First day.
	 * @param DateTimeImmutable          $end    Last day.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
	 */
	public function frequency(array $cases, array $shares, DateTimeImmutable $start, DateTimeImmutable $end): ?float {
		$average = array_sum($shares);
		if ($average <= 0.0) {
			return null;
		}

		$reports = $this->reportsInWindow(cases: $cases, filter: ['shares' => $shares, 'from' => $start->format('Y-m-d'), 'until' => $end->format('Y-m-d')]);
		$days = ((int)$start->setTime(0, 0)->diff($end->setTime(0, 0))->days + 1);

		return round((($reports / $average) * (365 / $days)), 2);
	}//end frequency()

	/**
	 * The sick reports whose first day falls in the window and whose employee is in the set.
	 *
	 * @param list<array<string, mixed>> $cases  Sickness cases.
	 * @param array<string, mixed>       $filter `shares` (employee id to share in the set), `from` and `until` (first and last day, `Y-m-d`).
	 *
	 * @return int
	 */
	private function reportsInWindow(array $cases, array $filter): int {
		$reports = 0;
		foreach ($cases as $case) {
			if (self::isReportIn(case: $case, filter: $filter) === true) {
				$reports++;
			}
		}

		return $reports;
	}//end reportsInWindow()

	/**
	 * Whether a sickness case's first day falls in the window and its employee is in the set.
	 * An unknown first day ('') sorts before every `Y-m-d` and so never falls in it.
	 *
	 * @param array<string, mixed> $case   The sickness case.
	 * @param array<string, mixed> $filter `shares`, `from` and `until`.
	 *
	 * @return bool
	 */
	private static function isReportIn(array $case, array $filter): bool {
		$day = substr(trim((string)($case['firstSickDay'] ?? '')), 0, 10);
		$employeeId = trim((string)($case['employeeId'] ?? ''));
		return ($day >= $filter['from'] && $day <= $filter['until'] && isset($filter['shares'][$employeeId]) === true);
	}//end isReportIn()

	/**
	 * The wage cost of the people in the set for one month: each payslip of a
	 * finalised run of that month, gross pay times one plus the run's employer
	 * charge ratio, times the person's weight. A null weight map counts every
	 * payslip in full. Null when no payslip counted.
	 *
	 * @param list<array<string, mixed>> $runs     PayrollRun records.
	 * @param list<array<string, mixed>> $payslips Payslip records.
	 * @param array<string, float>|null  $weights  Employee id to weight, or null for everyone.
	 * @param string                     $month    `YYYY-MM`.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/department-figures/spec.md#REQ-DPF-001
	 */
	public function wageCost(array $runs, array $payslips, array|null $weights, string $month): float|null {
		$ratios = $this->chargeRatios($runs, $month);

		$sum = null;
		foreach ($payslips as $payslip) {
			$cost = self::payslipCost(payslip: $payslip, basis: ['ratios' => $ratios, 'weights' => $weights]);
			if ($cost !== null) {
				$sum = (($sum ?? 0.0) + $cost);
			}
		}

		return ($sum === null) ? null : round($sum, 2);
	}//end wageCost()

	/**
	 * One payslip's weighted wage cost, null when its run did not count or its employee is outside the set.
	 *
	 * @param array<string, mixed> $payslip The Payslip.
	 * @param array<string, mixed> $basis   `ratios` (employer charge ratio per run id) and `weights` (employee id to weight, or null for everyone).
	 *
	 * @return float|null
	 */
	private static function payslipCost(array $payslip, array $basis): float|null {
		$runId = trim((string)($payslip['payrollRunId'] ?? ''));
		$weighted = self::weightedGross(payslip: $payslip, weights: $basis['weights']);
		if (isset($basis['ratios'][$runId]) === false || $weighted === null) {
			return null;
		}

		return ($weighted * (1.0 + $basis['ratios'][$runId]));
	}//end payslipCost()

	/**
	 * The payslip's gross pay times its employee's weight; the full gross pay
	 * without a weight map, null when the employee is outside the set.
	 *
	 * @param array<string, mixed>      $payslip The Payslip.
	 * @param array<string, float>|null $weights Employee id to weight, or null for everyone.
	 *
	 * @return float|null
	 */
	private static function weightedGross(array $payslip, array|null $weights): float|null {
		$gross = (float)($payslip['grossPay'] ?? 0);
		$employeeId = trim((string)($payslip['employeeId'] ?? ''));
		if ($weights === null) {
			return $gross;
		}

		if (isset($weights[$employeeId]) === false) {
			return null;
		}

		return ($gross * $weights[$employeeId]);
	}//end weightedGross()

	/**
	 * Employer charge ratio per finalised run of the month, keyed by run id.
	 *
	 * @param list<array<string, mixed>> $runs  PayrollRun records.
	 * @param string                     $month `YYYY-MM`.
	 *
	 * @return array<string, float>
	 */
	private function chargeRatios(array $runs, string $month): array {
		$ratios = [];
		foreach ($runs as $run) {
			if (self::isFinalisedIn(run: $run, month: $month) === true) {
				$ratios[self::runIdOf($run)] = self::chargeRatioOf($run);
			}
		}

		return $ratios;
	}//end chargeRatios()

	/**
	 * Whether the run is of the month and finalised.
	 *
	 * @param array<string, mixed> $run   The PayrollRun.
	 * @param string               $month The month, `YYYY-MM`.
	 *
	 * @return bool
	 */
	private static function isFinalisedIn(array $run, string $month): bool {
		return (string)($run['period'] ?? '') === $month
			&& in_array((string)($run['status'] ?? ''), self::FINALISED_STATUSES, true) === true;
	}//end isFinalisedIn()

	/**
	 * The run's id: `id`, `uuid` or `@self.id`.
	 *
	 * @param array<string, mixed> $run The PayrollRun.
	 *
	 * @return string
	 */
	private static function runIdOf(array $run): string {
		$self = (is_array($run['@self'] ?? null) === true) ? $run['@self'] : [];
		return trim((string)($run['id'] ?? ($run['uuid'] ?? ($self['id'] ?? ''))));
	}//end runIdOf()

	/**
	 * The run's employer charges as a share of its gross, 0 without gross.
	 *
	 * @param array<string, mixed> $run The PayrollRun.
	 *
	 * @return float
	 */
	private static function chargeRatioOf(array $run): float {
		$gross = (float)($run['totalGross'] ?? 0);
		return ($gross > 0.0) ? ((float)($run['totalEmployerCharges'] ?? 0) / $gross) : 0.0;
	}//end chargeRatioOf()

}//end class
