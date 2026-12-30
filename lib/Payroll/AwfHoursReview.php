<?php

/**
 * Awf Hours Review
 *
 * The two calculations of the extra-hours review of the low Awf premium
 * (filings-premium-differentiation D3), as the Handboek Loonheffingen 2026
 * (maart 2026) paragraaf 7.2.3 prescribes them:
 * - berekening 1: the contracted hours of the periods charged the low rate,
 *   divided by the weeks the employee was employed in the year (calendar
 *   days / 7, two decimals), rounded UP to whole hours; more than 30 a week
 *   and there is no review;
 * - berekening 2: the paid hours of the year against the contracted hours of
 *   every contract, as a percentage rounded DOWN; above 30 the low rate is
 *   reviewed.
 * Contracted hours per period follow `self::contractHoursIn()`.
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
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll;

use DateTimeImmutable;

/**
 * Pure arithmetic of the extra-hours review.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) AwfTariffResolver is a pure static resolver, the TaxTables precedent.
 *
 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
 */
final class AwfHoursReview {

	/**
	 * Above this average of contracted hours a week there is no review
	 * (from 2025; up to 2024 it was 35 or more).
	 */
	public const AVERAGE_HOURS_CEILING = 30;

	/**
	 * Above this percentage of extra paid hours the low rate is reviewed.
	 */
	public const OVERRUN_PERCENT = 30;

	/**
	 * The review figures for one employee over the periods of a year up to
	 * and including the last period.
	 *
	 * @param array<int, array<string, mixed>> $contracts  Every contract of the employee.
	 * @param array<int, array<string, mixed>> $slips      The year's payslips as {period, hours, low}.
	 * @param string                           $lastPeriod The last period counted (`YYYY-MM`).
	 *
	 * @return array{paid: float, contract: float, averageHoursPerWeek: int, overrunPercent: int}
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public static function figures(array $contracts, array $slips, string $lastPeriod): array {
		$year = new AwfReviewYear();
		$year->contracts = $contracts;
		$year->lastPeriod = $lastPeriod;
		self::addSlips(year: $year, slips: $slips);
		self::addContracts(year: $year);

		return self::figuresOf(year: $year);

	}//end figures()

	/**
	 * Add up the paid hours of the year's payslips and note the periods
	 * charged the low rate.
	 *
	 * @param AwfReviewYear                    $year  The year so far.
	 * @param array<int, array<string, mixed>> $slips The year's payslips as {period, hours, low}.
	 *
	 * @return void
	 */
	private static function addSlips(AwfReviewYear $year, array $slips): void {
		foreach ($slips as $slip) {
			$year->paid += (float)($slip['hours'] ?? 0.0);
			if (($slip['low'] ?? false) === true) {
				$year->lowPeriods[(string)$slip['period']] = true;
			}
		}
	}//end addSlips()

	/**
	 * Add up the contracted hours of every period up to the last, and of the
	 * low periods.
	 *
	 * @param AwfReviewYear $year The year so far: its contracts, last period and low periods.
	 *
	 * @return void
	 */
	private static function addContracts(AwfReviewYear $year): void {
		foreach (self::periods($year->lastPeriod) as $period) {
			foreach ($year->contracts as $contract) {
				$hours = self::contractHoursIn($contract, $period);
				$year->contractAll += $hours;
				$year->contractLow += (isset($year->lowPeriods[$period]) === true ? $hours : 0.0);
			}
		}
	}//end addContracts()

	/**
	 * The review figures of the year so far: the average contracted week of
	 * the low periods over the weeks employed, and the overrun.
	 *
	 * @param AwfReviewYear $year The year, added up.
	 *
	 * @return array{paid: float, contract: float, averageHoursPerWeek: int, overrunPercent: int}
	 */
	private static function figuresOf(AwfReviewYear $year): array {
		[$first, $last] = self::yearRange(lastPeriod: $year->lastPeriod);
		$weeks = round(self::employedDays(contracts: $year->contracts, range: AwfDayRange::between(from: $first, until: $last)) / 7, 2);
		$paid  = round($year->paid, 2);
		$contractAll = round($year->contractAll, 2);

		return [
			'paid' => $paid,
			'contract' => $contractAll,
			'averageHoursPerWeek' => ($weeks > 0.0 ? (int)ceil(round($year->contractLow / $weeks, 6)) : 0),
			'overrunPercent' => ($contractAll > 0.0 ? (int)floor(round(($paid - $contractAll) / $contractAll * 100, 6)) : 0),
		];
	}//end figuresOf()

	/**
	 * Whether the figures call for a review (or, during the year, a
	 * signal): 30 contracted hours a week or less on average, and more than
	 * 30 percent paid above the contract.
	 *
	 * @param array<string, mixed> $figures The figures.
	 *
	 * @return bool
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public static function exceeds(array $figures): bool {
		return (float)($figures['contract'] ?? 0.0) > 0.0
			&& (int)($figures['averageHoursPerWeek'] ?? 0) <= self::AVERAGE_HOURS_CEILING
			&& (int)($figures['overrunPercent'] ?? 0) > self::OVERRUN_PERCENT;

	}//end exceeds()

	/**
	 * The contracted hours of a contract in one period (Handboek 2026, 7.2.3
	 * stap 2): hours a week x 13/3 for a month and x 4 for a four-week
	 * period; for a month the contract covers in part, hours a week x the
	 * calendar days it ran / 7. Rounded to two decimals.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract.
	 * @param string               $period   The period, `YYYY-MM` or `YYYY-P##`.
	 *
	 * @return float
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public static function contractHoursIn(array $contract, string $period): float {
		$perWeek = self::hoursPerWeek(contract: $contract);
		if ($perWeek <= 0.0) {
			return 0.0;
		}

		if (preg_match('/^\d{4}-P\d{2}$/', $period) === 1) {
			return round($perWeek * 4, 2);
		}

		return self::monthHours(contract: $contract, period: $period);

	}//end contractHoursIn()

	/**
	 * A contract's hours a week; 0 when it states none.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract.
	 *
	 * @return float
	 */
	private static function hoursPerWeek(array $contract): float {
		return (is_numeric($contract['hoursPerWeek'] ?? null) === true ? (float)$contract['hoursPerWeek'] : 0.0);
	}//end hoursPerWeek()

	/**
	 * The contracted hours of a contract in a month: hours a week x 13/3 for
	 * a whole month, x the calendar days it ran / 7 for part of one.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract, with hours a week.
	 * @param string               $period   The month, `YYYY-MM`.
	 *
	 * @return float
	 */
	private static function monthHours(array $contract, string $period): float {
		$first = (new PayrollDate())->fromYmd($period . '-01');
		if ($first === null) {
			return 0.0;
		}

		$last = $first->modify('last day of this month');
		$days = self::overlapDays(contract: $contract, range: AwfDayRange::between(from: $first, until: $last));
		$perWeek = self::hoursPerWeek(contract: $contract);

		return ($days === (int)$last->format('j')) ? round($perWeek * 13 / 3, 2) : round($perWeek * $days / 7, 2);
	}//end monthHours()

	/**
	 * Whether a contract runs on at least one day of a month period.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract.
	 * @param string               $period   The period (`YYYY-MM`).
	 *
	 * @return bool
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public static function coversPeriod(array $contract, string $period): bool {
		$first = (new PayrollDate())->fromYmd($period . '-01');
		if ($first === null) {
			return false;
		}

		return self::overlapDays(contract: $contract, range: AwfDayRange::between(from: $first, until: $first->modify('last day of this month'))) > 0;

	}//end coversPeriod()

	/**
	 * The number of calendar days a contract runs in a range, inclusive.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract.
	 * @param AwfDayRange          $range    The first and the last day.
	 *
	 * @return int
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public static function overlapDays(array $contract, AwfDayRange $range): int {
		$start = ((new PayrollDate())->fromYmd((string)($contract['startDate'] ?? '')) ?? $range->from);
		$end   = ((new PayrollDate())->fromYmd((string)($contract['endDate'] ?? '')) ?? $range->until);
		$start = max($start, $range->from);
		$end   = min($end, $range->until);
		if ($end < $start) {
			return 0;
		}

		return ((int)$start->diff($end)->days + 1);

	}//end overlapDays()

	/**
	 * Whether a payslip was charged the low rate on a basis that may be
	 * reviewed (not the BBL or young part-timer exception). A payslip from
	 * before the basis was stamped counts when its input was low.
	 *
	 * @param array<string, mixed> $slip The payslip.
	 *
	 * @return bool
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public static function reviewable(array $slip): bool {
		$basis = trim((string)($slip['awfTariffBasis'] ?? ''));
		if ($basis !== '') {
			return ((string)($slip['awfTariff'] ?? '') === 'low') && in_array($basis, AwfTariffResolver::REVIEWABLE_BASES, true) === true;
		}

		$snapshot = ($slip['engineInputSnapshot'] ?? null);
		return (is_array($snapshot) === true && (string)($snapshot['awfTariff'] ?? '') === 'low');

	}//end reviewable()

	/**
	 * A payslip as an hours row for the year figures: the paid hours
	 * (worked plus overtime) and whether the period was charged low.
	 *
	 * @param array<string, mixed> $slip The payslip.
	 *
	 * @return array{period: string, hours: float, low: bool}
	 * @spec openspec/specs/awf-premium-review/spec.md#REQ-AWF-102
	 */
	public static function hoursRow(array $slip): array {
		$snapshot = ($slip['engineInputSnapshot'] ?? null);
		$low = ((string)($slip['awfTariff'] ?? (is_array($snapshot) === true ? ($snapshot['awfTariff'] ?? '') : '')) === 'low');
		return [
			'period' => (string)($slip['period'] ?? ''),
			'hours' => ((float)($slip['hoursWorked'] ?? 0.0) + (float)($slip['overtimeHours'] ?? 0.0)),
			'low' => $low,
		];

	}//end hoursRow()

	/**
	 * The first and the last day the year so far spans: 1 January to the end
	 * of the last month for a monthly administration; the Monday of ISO week 1
	 * to the end of the last period for a four-weekly one, a period 13 that
	 * takes in week 53 running to the Sunday of week 53.
	 *
	 * @param string $lastPeriod The last period (`YYYY-MM` or `YYYY-Pnn`).
	 *
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-002
	 */
	private static function yearRange(string $lastPeriod): array {
		$period = PayPeriod::parse(id: $lastPeriod);
		if ($period->tijdvak === PayPeriod::TIJDVAK_MAAND) {
			return [new DateTimeImmutable(substr($lastPeriod, 0, 4) . '-01-01'), $period->lastDay];
		}

		$first = PayPeriod::parse(id: substr($lastPeriod, 0, 4) . '-P01')->firstDay;
		$last  = ($period->week53 === true && $period->tijdvak === PayPeriod::TIJDVAK_VIERWEKEN) ? $period->lastDay->modify('+7 days') : $period->lastDay;

		return [$first, $last];

	}//end yearRange()

	/**
	 * The periods of the year up to and including the last one: the months
	 * of a monthly administration, the four-week periods of a four-weekly one.
	 *
	 * @param string $lastPeriod The last period (`YYYY-MM` or `YYYY-Pnn`).
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-002
	 */
	private static function periods(string $lastPeriod): array {
		if (preg_match('/^\d{4}-(\d{2}|P\d{2})$/', $lastPeriod) !== 1) {
			return [];
		}

		$year   = substr($lastPeriod, 0, 4);
		$format = (str_contains($lastPeriod, '-P') === true) ? '%s-P%02d' : '%s-%02d';
		$until  = (int)substr($lastPeriod, -2);
		$out    = [];
		for ($index = 1; $index <= $until; $index++) {
			$out[] = sprintf($format, $year, $index);
		}

		return $out;

	}//end periods()

	/**
	 * The calendar days of a range on which any contract ran.
	 *
	 * @param array<int, array<string, mixed>> $contracts The contracts.
	 * @param AwfDayRange                      $range     The first and the last day.
	 *
	 * @return int
	 */
	private static function employedDays(array $contracts, AwfDayRange $range): int {
		$covered = [];
		foreach ($contracts as $contract) {
			$days = self::overlapDays(contract: $contract, range: $range);
			if ($days === 0) {
				continue;
			}

			$raw   = substr(trim((string)($contract['startDate'] ?? '')), 0, 10);
			$start = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? max(new DateTimeImmutable($raw), $range->from) : $range->from);
			for ($i = 0; $i < $days; $i++) {
				$covered[$start->modify('+' . $i . ' days')->format('Y-m-d')] = true;
			}
		}

		return count($covered);

	}//end employedDays()
}//end class
