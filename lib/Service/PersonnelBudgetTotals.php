<?php

/**
 * Humaniq PersonnelBudgetTotals
 *
 * The surcharges and roll-ups of the personnel budget
 * (reporting-personnel-budget-and-scenarios D2): holiday allowance at the
 * BW 7:634 minimum, employer charges at the ratio of the last twelve finalised
 * payroll runs (or the scenario's own percentage), and totals per unit,
 * reference job and cost centre.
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
 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Surcharges and roll-ups of the personnel budget.
 *
 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
 */
class PersonnelBudgetTotals {

	/**
	 * Runs whose totals count as finalised.
	 */
	private const FINAL_RUN_STATES = ['approved', 'posted', 'paid'];

	/**
	 * Constructor.
	 *
	 * @param float $holidayAllowancePercentage The holiday allowance (BW 7:634 minimum, 8%).
	 */
	public function __construct(
		private readonly float $holidayAllowancePercentage = 8.0,
	) {

	}//end __construct()

	/**
	 * The holiday allowance percentage.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	public function holidayAllowancePercentage(): float {
		return $this->holidayAllowancePercentage;
	}//end holidayAllowancePercentage()

	/**
	 * An amount in euros rounded to whole cents, the same on every PHP version.
	 *
	 * Sums of floats land a hair under a half cent (51048.07499999999 for
	 * 51048.075). PHP 8.3's round() pre-rounded that noise away and gave .08;
	 * PHP 8.4's round() no longer does and gives .07. Rounding to six decimals
	 * first removes the noise, so the half cent rounds up on both.
	 *
	 * @param float $amount The amount in euros.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	public function cents(float $amount): float {
		return round(round($amount, 6), 2);
	}//end cents()

	/**
	 * Add holiday allowance, employer charges and the total to a line.
	 *
	 * @param array<string, mixed> $line The line.
	 * @param float $chargesRatio Employer charges over gross.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	public function withSurcharges(array $line, float $chargesRatio): array {
		$base = ((float)$line['occupiedCost'] + (float)$line['vacantCost']);
		$holiday = ($base * $this->holidayAllowancePercentage / 100.0);
		$charges = (($base + $holiday) * $chargesRatio);
		$line['occupiedCost'] = $this->cents(amount: (float)$line['occupiedCost']);
		$line['vacantCost'] = $this->cents(amount: (float)$line['vacantCost']);
		$line['holidayAllowance'] = $this->cents(amount: $holiday);
		$line['employerCharges'] = $this->cents(amount: $charges);
		$line['total'] = $this->cents(amount: ($base + $holiday + $charges));

		return $line;
	}//end withSurcharges()

	/**
	 * Employer charges over gross from the last twelve finalised runs, else the scenario's percentage.
	 *
	 * @param array<string, mixed> $scenario The scenario.
	 * @param array<int, array<string, mixed>> $runs The payroll runs.
	 *
	 * @return array{ratio: float, basis: string}
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	public function chargesBasis(array $scenario, array $runs): array {
		$final = $this->lastFinalRuns(administrationId: (string)($scenario['administrationId'] ?? ''), runs: $runs);
		$gross = $this->sumOf(runs: $final, field: 'totalGross');
		if ($gross > 0.0) {
			return ['ratio' => ($this->sumOf(runs: $final, field: 'totalEmployerCharges') / $gross), 'basis' => 'payroll-history'];
		}

		if (is_numeric($scenario['employerChargesPercentage'] ?? null) === true) {
			return ['ratio' => ((float)$scenario['employerChargesPercentage'] / 100.0), 'basis' => 'scenario'];
		}

		return ['ratio' => 0.0, 'basis' => 'none'];
	}//end chargesBasis()

	/**
	 * The twelve most recent finalised runs of the administration, newest first.
	 *
	 * @param string $administrationId The administration, or '' for every administration.
	 * @param array<int, array<string, mixed>> $runs The payroll runs.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	private function lastFinalRuns(string $administrationId, array $runs): array {
		$final = array_values(
			array_filter(
				$runs,
				static fn (array $run): bool => self::isFinalRunOf(run: $run, administrationId: $administrationId)
			)
		);
		usort($final, static fn (array $left, array $right): int => strcmp((string)($right['period'] ?? ''), (string)($left['period'] ?? '')));

		return array_slice($final, 0, 12);
	}//end lastFinalRuns()

	/**
	 * Whether a run is finalised and belongs to the administration.
	 *
	 * @param array<string, mixed> $run The payroll run.
	 * @param string $administrationId The administration, or '' for every administration.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	private static function isFinalRunOf(array $run, string $administrationId): bool {
		if (in_array(($run['status'] ?? ''), self::FINAL_RUN_STATES, true) === false) {
			return false;
		}

		return $administrationId === '' || (string)($run['administrationId'] ?? $administrationId) === $administrationId;
	}//end isFinalRunOf()

	/**
	 * The sum of one numeric field over the runs.
	 *
	 * @param array<int, array<string, mixed>> $runs The payroll runs.
	 * @param string $field The field to sum.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	private function sumOf(array $runs, string $field): float {
		return (float)array_sum(array_map(static fn (array $run): float => (float)($run[$field] ?? 0), $runs));
	}//end sumOf()

	/**
	 * Sum lines per key, with the unit's budgeted FTE per month.
	 *
	 * @param array<int, array<string, mixed>> $lines The lines.
	 * @param string $key orgUnitId, normfunctieId or costCenter.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	public function rollUp(array $lines, string $key): array {
		$out = [];
		foreach ($lines as $line) {
			$group = ($line[$key] !== '') ? (string)$line[$key] : 'none';
			$out[$group] ??= ['name' => (($key === 'orgUnitId') ? $line['unitName'] : $group), 'occupiedCost' => 0.0, 'vacantCost' => 0.0, 'total' => 0.0, 'unpriced' => false, 'fteByMonth' => array_fill(0, 12, 0.0)];
			$out[$group] = $this->addLine(sum: $out[$group], line: $line);
		}

		return $out;
	}//end rollUp()

	/**
	 * A group's sums with one more line added: its costs, whether any line
	 * is unpriced, and its budgeted FTE per month.
	 *
	 * @param array<string, mixed> $sum  The group's sums so far.
	 * @param array<string, mixed> $line The line.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-001
	 */
	private function addLine(array $sum, array $line): array {
		$sum['occupiedCost'] = $this->cents(amount: ($sum['occupiedCost'] + $line['occupiedCost']));
		$sum['vacantCost'] = $this->cents(amount: ($sum['vacantCost'] + $line['vacantCost']));
		$sum['total'] = $this->cents(amount: ($sum['total'] + $line['total']));
		$sum['unpriced'] = ($sum['unpriced'] || $line['unpriced']);
		foreach ($line['fteByMonth'] as $index => $month) {
			$sum['fteByMonth'][$index] = round(($sum['fteByMonth'][$index] + $month['budgeted']), 4);
		}

		return $sum;
	}//end addLine()

	/**
	 * Merge the per-unit roll-ups of the baseline and two scenarios, with the differences.
	 *
	 * @param array<string, array<string, array<string, mixed>>> $byUnit baseline, a and b, each keyed by unit id.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-002
	 */
	public function compareUnits(array $byUnit): array {
		$units = [];
		foreach (self::unitIdsOf(byUnit: $byUnit) as $unitId) {
			$unitId = strval($unitId);
			$unit = ['orgUnitId' => $unitId, 'name' => ''];
			foreach ($byUnit as $which => $rows) {
				$row = ($rows[$unitId] ?? ['name' => '', 'total' => 0.0, 'fteByMonth' => array_fill(0, 12, 0.0)]);
				$unit['name'] = ($unit['name'] !== '' ? $unit['name'] : strval($row['name'] ?? ''));
				$unit[$which] = ['cost' => floatval($row['total'] ?? 0), 'fteByMonth' => ($row['fteByMonth'] ?? [])];
			}

			$unit['diffA'] = ['cost' => $this->cents(amount: ($unit['a']['cost'] - $unit['baseline']['cost']))];
			$unit['diffB'] = ['cost' => $this->cents(amount: ($unit['b']['cost'] - $unit['baseline']['cost']))];
			$units[$unitId] = $unit;
		}

		return $units;
	}//end compareUnits()

	/**
	 * Every unit id that occurs in one of the scenarios, once, in order of
	 * first appearance.
	 *
	 * @param array<string, array<int|string, mixed>> $byUnit The rows per unit of each scenario.
	 *
	 * @return list<int|string>
	 *
	 * @spec openspec/specs/personnel-budget/spec.md#REQ-PBS-002
	 */
	private static function unitIdsOf(array $byUnit): array {
		$ids = [];
		foreach ($byUnit as $rows) {
			foreach (array_keys($rows) as $unitId) {
				$ids[strval($unitId)] = true;
			}
		}

		return array_keys($ids);
	}//end unitIdsOf()

}//end class
