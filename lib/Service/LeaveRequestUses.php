<?php

/**
 * Leave Request Uses
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The hours each approved leave request takes, per calendar year, split out
 * of `LeaveAllocationCalculator`, which allocates them to the balances.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Turns approved leave requests into dated hours per year.
 *
 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
 */
class LeaveRequestUses {

	/**
	 * The leave context of one employee and type.
	 *
	 * @param array<int, array<string, mixed>> $balances    The employee's balances of this type.
	 * @param array<string, mixed>|null        $workingTime patterns, nonWorkingTimes and nonWorkingDates, to cost each day from the person's working time; null for the contract average.
	 */
	public function __construct(
		private readonly array $balances=[],
		private readonly array|null $workingTime=null,
	) {
	}//end __construct()

	/**
	 * The hours each approved request of this employee and type takes, per
	 * calendar year it touches, dated on its first day in that year.
	 *
	 * @param array<int, array<string, mixed>> $requests Every LeaveRequest.
	 * @param LeaveBalanceScope                $scope    The employee and the leave type.
	 *
	 * @return array{uses: array<int, array{date: string, year: int, hours: float}>, underivable: array<int, string>}
	 *
	 * @spec openspec/specs/leave-expiry-and-carry-over/spec.md#Requirement:-Leave-taken-SHALL-draw-from-the-hours-that-lapse-first-(REQ-LEX-001)
	 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
	 */
	public function usesFrom(array $requests, LeaveBalanceScope $scope): array {
		$contractHours = $this->contractHoursByYear(balances: $this->balances);
		$balance = ['employeeId' => $scope->employeeId, 'leaveType' => $scope->leaveType];
		$uses = [];
		$underivable = [];
		foreach (array_filter($requests, fn (array $request): bool => $this->isApprovedRequestOf(request: $request, balance: $balance)) as $request) {
			$found = $this->requestUses(request: $request, contractHours: $contractHours, workingTime: $this->workingTime);
			if (in_array(null, $found, true) === true) {
				$underivable[] = (string)($request['id'] ?? ($request['@self']['id'] ?? 'unknown'));
			}

			$uses = array_merge($uses, array_filter($found, static fn (array|null $use): bool => $use !== null));
		}

		return ['uses' => $uses, 'underivable' => array_values(array_unique($underivable))];
	}//end usesFrom()

	/**
	 * The contract hours per week of each balance year that records them.
	 *
	 * @param array<int, array<string, mixed>> $balances The employee's balances of this type.
	 *
	 * @return array<int, float>
	 */
	private function contractHoursByYear(array $balances): array {
		$contractHours = [];
		foreach ($balances as $balance) {
			if (($balance['contractHoursPerWeek'] ?? null) !== null) {
				$contractHours[(int)($balance['year'] ?? 0)] = (float)$balance['contractHoursPerWeek'];
			}
		}

		return $contractHours;
	}//end contractHoursByYear()

	/**
	 * Whether a request is an approved one of the balance's employee and type.
	 *
	 * @param array<string, mixed>                          $request The LeaveRequest.
	 * @param array{employeeId: string, leaveType: string} $balance The employee and leave type.
	 *
	 * @return bool
	 */
	private function isApprovedRequestOf(array $request, array $balance): bool {
		return (string)($request['status'] ?? '') === 'approved'
			&& (string)($request['employeeId'] ?? '') === $balance['employeeId']
			&& (string)($request['leaveType'] ?? '') === $balance['leaveType'];
	}//end isApprovedRequestOf()

	/**
	 * The uses of one request, one per year it touches; null for a year whose hours cannot be derived.
	 *
	 * @param array<string, mixed> $request       The LeaveRequest.
	 * @param array<int, float>    $contractHours Contract hours per week by balance year.
	 * @param array<string, mixed>|null $workingTime The person's working time, or null.
	 *
	 * @return array<int, array{date: string, year: int, hours: float}|null>
	 */
	private function requestUses(array $request, array $contractHours, array|null $workingTime): array {
		$start = substr((string)($request['startDate'] ?? ''), 0, 10);
		$startYear = (int)substr($start, 0, 4);
		$endYear = max($startYear, (int)substr((string)($request['endDate'] ?? ''), 0, 4));
		$out = [];
		// The hours per year are LeaveHoursCalculator's, the rule the balance
		// projection has always used; referenced as a callable to keep this
		// class free of static access.
		$requestHours = [LeaveHoursCalculator::class, 'requestHours'];
		for ($year = $startYear; $startYear > 0 && $year <= $endYear; $year++) {
			$resolved = $requestHours($request, ($contractHours[$year] ?? null), $year, $workingTime);
			if ($resolved['derivable'] === false) {
				$out[] = null;
				continue;
			}

			if ($resolved['hours'] > 0) {
				$out[] = ['date' => max($start, $year . '-01-01'), 'year' => $year, 'hours' => (float)$resolved['hours']];
			}
		}

		return $out;
	}//end requestUses()

}//end class
