<?php

/**
 * Humaniq Deployment Plan Service
 *
 * The arithmetic of a teacher's yearly deployment plan: the norm their
 * contracts give for a school year, and the plan's planned total against it.
 *
 * The norm is the CAO's annual norm (CaoRegistry::annualNormHours, which is
 * null for an unverified or placeholder figure) times each contract's share of
 * a full-time week (hours per week / 40) times the share of the school year the
 * contract covers, summed over the contracts active in the school year. When a
 * contract's CAO yields no usable norm the whole norm is null, and HR enters it
 * on the plan by hand (`normSource: handmatig`).
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-each-teacher-shall-have-a-yearly-deployment-plan-against-the-norm-for-their-contract-req-edu-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use Closure;
use DateTimeImmutable;
use OCA\Humaniq\Standards\CaoRegistry;

/**
 * Norm and totals of a deployment plan.
 *
 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-each-teacher-shall-have-a-yearly-deployment-plan-against-the-norm-for-their-contract-req-edu-001
 */
class DeploymentPlanService {

	/**
	 * A full-time week, the base of a contract's share (AbsenceRateService::DEFAULT_FULL_TIME_HOURS_PER_WEEK).
	 */
	public const FULL_TIME_HOURS_PER_WEEK = 40.0;

	/**
	 * The plan line categories.
	 */
	public const CATEGORIES = ['lesgevend', 'lesgebonden', 'schooltaak', 'professionalisering', 'duurzame-inzetbaarheid'];

	/**
	 * The school-view columns of a placed teacher without a plan.
	 */
	private const NO_PLAN = ['id' => null, 'hasPlan' => false, 'planId' => null, 'status' => null, 'plannedHours' => null, 'normHours' => null, 'normSource' => null, 'differenceHours' => null, 'overload' => false];

	/**
	 * Resolves a CAO id to its annual norm, or null.
	 *
	 * @var Closure(string): ?float
	 */
	private readonly Closure $annualNorm;

	/**
	 * Constructor.
	 *
	 * @param Closure|null $annualNorm Resolves a CAO id to its annual norm in hours, or null; CaoRegistry::annualNormHours by default.
	 */
	public function __construct(?Closure $annualNorm = null) {
		$this->annualNorm = ($annualNorm ?? Closure::fromCallable([CaoRegistry::class, 'annualNormHours']));
	}//end __construct()

	/**
	 * The norm a teacher's contracts give for a school year.
	 *
	 * @param array<int, array<string, mixed>> $contracts  The teacher's EmploymentContract rows (`startDate`, `endDate`, `hoursPerWeek`, `cao`).
	 * @param string                           $schoolYear The school year, `YYYY-YYYY` (1 August to 31 July).
	 *
	 * @return array{hours: float, source: string}|null The norm from the CAO, or null when it has to be entered by hand.
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#scenario-a-part-time-contract-halfway-through-the-year
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#scenario-an-unverified-cao-figure-is-not-used
	 */
	public function normFor(array $contracts, string $schoolYear): array|null {
		$year = self::schoolYearBounds(schoolYear: $schoolYear);
		if ($year === null) {
			return null;
		}

		$yearDays = self::days(from: $year[0], until: $year[1]);
		$total = 0.0;
		$counted = 0;
		foreach ($contracts as $contract) {
			$covered = self::coveredDays(contract: $contract, year: $year);
			if ($covered === 0) {
				continue;
			}

			$norm = $this->contractNorm(contract: $contract, share: ($covered / $yearDays));
			if ($norm === null) {
				// One contract the CAO cannot price makes the whole norm a hand-entered one.
				return null;
			}

			$total += $norm;
			$counted++;
		}

		if ($counted === 0) {
			return null;
		}

		return ['hours' => round($total, 2), 'source' => 'cao'];
	}//end normFor()

	/**
	 * The norm hours one contract adds for the share of the school year it covers.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract row (`hoursPerWeek`, `cao`).
	 * @param float                $share    The covered days over the days of the school year.
	 *
	 * @return float|null The hours, or null when the CAO cannot price the contract.
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#scenario-a-part-time-contract-halfway-through-the-year
	 */
	private function contractNorm(array $contract, float $share): ?float {
		$annual = ($this->annualNorm)((string)($contract['cao'] ?? ''));
		$hoursPerWeek = ($contract['hoursPerWeek'] ?? null);
		if ($annual === null || is_numeric($hoursPerWeek) === false || (float)$hoursPerWeek <= 0.0) {
			return null;
		}

		return ($annual * ((float)$hoursPerWeek / self::FULL_TIME_HOURS_PER_WEEK) * $share);
	}//end contractNorm()

	/**
	 * A plan's lines with their hours, its planned total, the difference with its norm and whether it is an overload.
	 *
	 * A line with `hoursPerWeek` and `weeks` (a teaching line) counts their
	 * product; any other line counts its own `hours`.
	 *
	 * @param array<string, mixed> $plan The plan (`lines`, `normHours`).
	 *
	 * @return array{lines: array<int, array<string, mixed>>, plannedHours: float, differenceHours: float|null, overload: bool}
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#scenario-a-school-leader-sees-an-overload
	 */
	public function totals(array $plan): array {
		$lines = [];
		$planned = 0.0;
		foreach ((is_array($plan['lines'] ?? null) === true ? $plan['lines'] : []) as $line) {
			if (is_array($line) === false) {
				continue;
			}

			$line['hours'] = self::lineHours(line: $line);
			$planned += $line['hours'];
			$lines[] = $line;
		}

		$planned = round($planned, 2);
		$difference = self::differenceFromNorm(planned: $planned, normHours: ($plan['normHours'] ?? null));

		return [
			'lines'           => $lines,
			'plannedHours'    => $planned,
			'differenceHours' => $difference,
			'overload'        => ($difference !== null && $difference > 0.0),
		];
	}//end totals()

	/**
	 * The planned hours minus the norm, to two decimals; null when the plan
	 * has no numeric norm.
	 *
	 * @param float $planned   The planned hours.
	 * @param mixed $normHours The plan's norm hours.
	 *
	 * @return float|null
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#scenario-a-school-leader-sees-an-overload
	 */
	private static function differenceFromNorm(float $planned, mixed $normHours): float|null {
		if (is_numeric($normHours) === false) {
			return null;
		}

		return round($planned - (float)$normHours, 2);
	}//end differenceFromNorm()

	/**
	 * The school view: every teacher placed in a unit during a school year, with their plan's planned, norm and difference.
	 *
	 * A teacher with a plan is listed with its totals; a placed teacher without
	 * one is listed with `hasPlan` false. Rows with a plan come first, the
	 * largest difference (the worst overload) first; teachers without a plan
	 * follow by name. Only the teachers in `$unit['readable']` are listed, so the
	 * caller's read access decides who appears. A row's `id` is its plan's id
	 * (null without a plan), so a table row opens the plan.
	 *
	 * @param array<string, array<mixed>> $unit       assignments (the unit's OrgAssignment rows: `employeeId`, `startDate`, `endDate`), plans (its DeploymentPlan rows for the school year) and readable (the teachers the caller may read, by employee id).
	 * @param string                      $schoolYear The school year, `YYYY-YYYY`.
	 *
	 * @return array<int, array<string, mixed>>|null The rows, or null for a malformed school year.
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-a-school-leader-shall-see-every-teacher-s-plan-for-their-school-req-edu-002
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#scenario-room-in-the-team
	 */
	public function schoolView(array $unit, string $schoolYear): array|null {
		$year = self::schoolYearBounds(schoolYear: $schoolYear);
		if ($year === null) {
			return null;
		}

		$readableAssignments = array_filter(
			$unit['assignments'],
			static fn (array $assignment): bool => isset($unit['readable'][(string)($assignment['employeeId'] ?? '')]) === true && (string)($assignment['employeeId'] ?? '') !== ''
		);
		$placed = self::placedIn(assignments: $readableAssignments, year: $year);
		$plansOfYear = array_filter($unit['plans'], static fn (array $plan): bool => (string)($plan['schoolYear'] ?? '') === $schoolYear);
		$plansByEmployee = self::plansByEmployee(plans: $plansOfYear, placed: $placed);

		// The placed teachers, in placement order, each with its readable employee row.
		$teachers = array_replace($placed, array_intersect_key($unit['readable'], $placed));
		[$withPlan, $withoutPlan] = $this->schoolRows(teachers: $teachers, plansByEmployee: $plansByEmployee);

		usort($withPlan, self::byDifferenceThenName(...));
		usort($withoutPlan, static fn (array $left, array $right): int => strcmp((string)$left['name'], (string)$right['name']));

		return array_merge($withPlan, $withoutPlan);
	}//end schoolView()

	/**
	 * Split the placed teachers into rows with a plan and rows without one.
	 *
	 * @param array<mixed>                $teachers        The placed teachers the caller may read, by employee id.
	 * @param array<string, array<mixed>> $plansByEmployee The plan of each employee that has one.
	 *
	 * @return array{0: array<int, array<string, mixed>>, 1: array<int, array<string, mixed>>} The rows with a plan, then those without.
	 */
	private function schoolRows(array $teachers, array $plansByEmployee): array {
		$withPlan = [];
		$withoutPlan = [];
		foreach ($teachers as $employeeId => $teacher) {
			$employeeId = (string)$employeeId;
			$row = ['employeeId' => $employeeId, 'name' => self::employeeName(employee: $teacher)];
			if (isset($plansByEmployee[$employeeId]) === false) {
				$withoutPlan[] = array_merge($row, self::NO_PLAN);
				continue;
			}

			$withPlan[] = array_merge($row, $this->planColumns(plan: $plansByEmployee[$employeeId]));
		}

		return [$withPlan, $withoutPlan];
	}//end schoolRows()

	/**
	 * The employees with an assignment covering part of the school year.
	 *
	 * @param array<int, array<string, mixed>>                  $assignments The OrgAssignment rows.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $year        The first and last day of the school year.
	 *
	 * @return array<string, true> The placed employee ids.
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-a-school-leader-shall-see-every-teacher-s-plan-for-their-school-req-edu-002
	 */
	private static function placedIn(array $assignments, array $year): array {
		$placed = [];
		foreach ($assignments as $assignment) {
			if (self::coveredDays(contract: $assignment, year: $year) > 0) {
				$placed[(string)($assignment['employeeId'] ?? '')] = true;
			}
		}

		return $placed;
	}//end placedIn()

	/**
	 * The plan of each placed employee; a later plan of the same employee wins.
	 *
	 * @param array<int, array<string, mixed>> $plans  The DeploymentPlan rows of the school year.
	 * @param array<string, true>              $placed The placed employee ids.
	 *
	 * @return array<string, array<string, mixed>> The plans, by employee id.
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-a-school-leader-shall-see-every-teacher-s-plan-for-their-school-req-edu-002
	 */
	private static function plansByEmployee(array $plans, array $placed): array {
		$plansByEmployee = [];
		foreach ($plans as $plan) {
			$employeeId = (string)($plan['employeeId'] ?? '');
			if (isset($placed[$employeeId]) === true) {
				$plansByEmployee[$employeeId] = $plan;
			}
		}

		return $plansByEmployee;
	}//end plansByEmployee()

	/**
	 * The school-view columns of a teacher with a plan.
	 *
	 * @param array<string, mixed> $plan The DeploymentPlan row.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#scenario-room-in-the-team
	 */
	private function planColumns(array $plan): array {
		$totals = $this->totals(plan: $plan);
		$norm = null;
		if (is_numeric($plan['normHours'] ?? null) === true) {
			$norm = (float)$plan['normHours'];
		}

		return [
			'id'              => ($plan['id'] ?? null),
			'hasPlan'         => true,
			'planId'          => ($plan['id'] ?? null),
			'status'          => ($plan['status'] ?? null),
			'plannedHours'    => $totals['plannedHours'],
			'normHours'       => $norm,
			'normSource'      => ($plan['normSource'] ?? null),
			'differenceHours' => $totals['differenceHours'],
			'overload'        => $totals['overload'],
		];
	}//end planColumns()

	/**
	 * Orders rows with a plan: the largest difference first, then by name.
	 *
	 * @param array<string, mixed> $left  One row.
	 * @param array<string, mixed> $right The other row.
	 *
	 * @return int
	 */
	private static function byDifferenceThenName(array $left, array $right): int {
		$byDifference = (($right['differenceHours'] ?? -INF) <=> ($left['differenceHours'] ?? -INF));
		if ($byDifference !== 0) {
			return $byDifference;
		}

		return strcmp((string)$left['name'], (string)$right['name']);
	}//end byDifferenceThenName()

	/**
	 * The school year a day falls in (`YYYY-YYYY`, 1 August to 31 July).
	 *
	 * @param DateTimeImmutable $day The day.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-a-school-leader-shall-see-every-teacher-s-plan-for-their-school-req-edu-002
	 */
	public static function schoolYearOf(DateTimeImmutable $day): string {
		$year = (int)$day->format('Y');
		if ((int)$day->format('n') < 8) {
			$year--;
		}

		return $year.'-'.($year + 1);
	}//end schoolYearOf()

	/**
	 * A teacher's display name.
	 *
	 * @param array<string, mixed> $employee The Employee row.
	 *
	 * @return string
	 */
	private static function employeeName(array $employee): string {
		$name = trim((string)($employee['firstName'] ?? '').' '.(string)($employee['lastName'] ?? ''));
		if ($name === '') {
			$name = (string)($employee['name'] ?? ($employee['id'] ?? ''));
		}

		return $name;
	}//end employeeName()

	/**
	 * The hours of one line.
	 *
	 * @param array<string, mixed> $line The line.
	 *
	 * @return float
	 */
	private static function lineHours(array $line): float {
		$perWeek = ($line['hoursPerWeek'] ?? null);
		$weeks = ($line['weeks'] ?? null);
		if (is_numeric($perWeek) === true && is_numeric($weeks) === true) {
			return round((float)$perWeek * (float)$weeks, 2);
		}

		if (is_numeric($line['hours'] ?? null) === true) {
			return (float)$line['hours'];
		}

		return 0.0;
	}//end lineHours()

	/**
	 * The first and last day of a school year, or null for a malformed one.
	 *
	 * @param string $schoolYear `YYYY-YYYY`, the second year one after the first.
	 *
	 * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null
	 *
	 * @spec openspec/changes/education-staff-deployment-and-count/specs/education-staff-deployment/spec.md#requirement-each-teacher-shall-have-a-yearly-deployment-plan-against-the-norm-for-their-contract-req-edu-001
	 */
	public static function schoolYearBounds(string $schoolYear): ?array {
		if (preg_match('/^(\d{4})-(\d{4})$/', trim($schoolYear), $match) !== 1 || ((int)$match[2] - (int)$match[1]) !== 1) {
			return null;
		}

		return [new DateTimeImmutable($match[1].'-08-01'), new DateTimeImmutable($match[2].'-07-31')];
	}//end schoolYearBounds()

	/**
	 * How many days of the school year a contract covers; 0 when none or its dates do not parse.
	 *
	 * @param array<string, mixed>                              $contract The contract.
	 * @param array{0: DateTimeImmutable, 1: DateTimeImmutable} $year     The first and last day of the school year.
	 *
	 * @return int
	 */
	private static function coveredDays(array $contract, array $year): int {
		$start = self::date(value: $contract['startDate'] ?? null);
		if ($start === null) {
			return 0;
		}

		$end = self::date(value: $contract['endDate'] ?? null);
		$from = max($start, $year[0]);
		$until = $year[1];
		if ($end !== null) {
			$until = min($end, $year[1]);
		}

		if ($from > $until) {
			return 0;
		}

		return self::days(from: $from, until: $until);
	}//end coveredDays()

	/**
	 * The number of days from one date to another, both included.
	 *
	 * @param DateTimeImmutable $from  The first day.
	 * @param DateTimeImmutable $until The last day.
	 *
	 * @return int
	 */
	private static function days(DateTimeImmutable $from, DateTimeImmutable $until): int {
		return ((int)$from->diff($until)->days + 1);
	}//end days()

	/**
	 * A date (`YYYY-MM-DD`, or the date part of a timestamp), or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function date(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}/', $value) !== 1) {
			return null;
		}

		$date = DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));
		if ($date === false) {
			return null;
		}

		return $date;
	}//end date()
}//end class
