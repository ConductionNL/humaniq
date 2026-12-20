<?php

/**
 * IKB Spend Fold
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The individual choice budget's part of a payroll run
 * (payroll-reservation-payouts D8): the approved spend requests settling in
 * the period become payout lines, at the special rate or, for an exempt goal,
 * untaxed with a WKR row; the December remainder, when the administration
 * pays it, and a leaver's balance are paid out too. Extra leave moves no money
 * and is settled on approval of the run.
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
 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-individual-choice-budget-shall-accrue-and-be-spent-by-approved-request-req-rsp-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * IKB payout lines of one payslip.
 *
 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-individual-choice-budget-shall-accrue-and-be-spent-by-approved-request-req-rsp-004
 */
final class IkbSpendFold {
	/**
	 * Add the IKB: approved requests settling now, the December remainder
	 * when the administration pays it, and the balance of a leaver (D8).
	 *
	 * @param array<string, mixed> $fold   The fold so far.
	 * @param array<string, mixed> $inputs From inputs(), with the slip's `employeeId` and whether the employee is
	 *                                     `leaving` this period.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-individual-choice-budget-shall-accrue-and-be-spent-by-approved-request-req-rsp-004
	 */
	public function withIkb(array $fold, array $inputs): array {
		$period = (string)$inputs['period'];
		$year = (int)substr($period, 0, 4);
		$employeeId = (string)$inputs['employeeId'];
		$leaving = (bool)$inputs['leaving'];
		[$fold, $spentNow] = $this->requestLines(fold: $fold, inputs: $inputs);

		$remainderDue = self::remainderDue(inputs: $inputs, period: $period, leaving: $leaving);
		$budget = ($inputs['budgets'][$employeeId . '|' . $year] ?? null);
		$remainder = ((int)round(((float)($budget['balance'] ?? 0)) * 100) + $fold['ikbAccruedCents'] - $spentNow);
		if ($remainderDue === true && $remainder > 0) {
			$fold['lines'][] = ['kind' => ReservationPayoutRunService::KIND_IKB, 'reason' => ($leaving === true ? 'leaving' : 'ikb-remainder'), 'basisFrom' => sprintf('%04d-01', $year), 'basisTo' => $period, 'amount' => $remainder, 'specialRate' => true];
		}

		return $fold;
	}//end withIkb()

	/**
	 * Whether the unspent budget pays out this period: on leaving, or in
	 * December when the schedule pays the remainder out at year end.
	 *
	 * @param array<string, mixed> $inputs  The fold inputs.
	 * @param string               $period  The period (YYYY-MM).
	 * @param bool                 $leaving Whether the employee leaves this period.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-the-individual-choice-budget-shall-accrue-and-be-spent-by-approved-request-req-rsp-004
	 */
	private static function remainderDue(array $inputs, string $period, bool $leaving): bool {
		return $leaving === true || ($inputs['schedule']['ikbPayOutRemainder'] === true && substr($period, 5, 2) === '12');
	}//end remainderDue()

	/**
	 * The payout lines of the approved requests settling now; leave moves no money.
	 *
	 * @param array<string, mixed> $fold   The fold so far.
	 * @param array<string, mixed> $inputs The run's inputs, with the `employeeId` and the `period`.
	 *
	 * @return array{0: array<string, mixed>, 1: int} The fold and the cents spent.
	 */
	private function requestLines(array $fold, array $inputs): array {
		$spentNow = 0;
		foreach (($inputs['requests'][(string)$inputs['employeeId']] ?? []) as $request) {
			$cents = self::requestCents($request);
			if ($cents > 0) {
				$spentNow += $cents;
				$fold = self::foldRequest(fold: $fold, spend: ['request' => $request, 'cents' => $cents, 'inputs' => $inputs]);
			}
		}

		return [$fold, $spentNow];
	}//end requestLines()

	/**
	 * The amount of a spend request in cents; zero for a leave request or a
	 * non-positive amount, which the fold skips.
	 *
	 * @param array<string, mixed> $request The IkbSpendRequest.
	 *
	 * @return int
	 */
	private static function requestCents(array $request): int {
		$cents = (int)round(((float)($request['amount'] ?? 0)) * 100);
		if ($cents <= 0 || (string)($request['goal'] ?? '') === 'leave') {
			return 0;
		}

		return $cents;
	}//end requestCents()

	/**
	 * Add one spend request's payout line, and its WKR row when the goal is exempt.
	 *
	 * @param array<string, mixed> $fold  The fold so far.
	 * @param array<string, mixed> $spend {request, cents, inputs}.
	 *
	 * @return array<string, mixed> The fold.
	 */
	private static function foldRequest(array $fold, array $spend): array {
		['request' => $request, 'cents' => $cents] = $spend;
		$period = (string)$spend['inputs']['period'];
		$goal = self::goalOf(request: $request, inputs: $spend['inputs']);
		$exempt = ((string)($goal['taxTreatment'] ?? 'taxed') === 'exempt');
		$fold['lines'][] = ['kind' => ReservationPayoutRunService::KIND_IKB, 'reason' => 'ikb-request', 'basisFrom' => $period, 'basisTo' => $period, 'amount' => $cents, 'ikbSpendRequestId' => (string)($request['id'] ?? ($request['@self']['id'] ?? '')), 'specialRate' => ($exempt === false)];
		if ($exempt === true) {
			$fold['wkr'][] = self::wkrRow(request: $request, spend: ['goal' => $goal, 'cents' => $cents, 'period' => $period]);
		}

		return $fold;
	}//end foldRequest()

	/**
	 * The IKB goal a `goal` request spends on; null for any other request.
	 *
	 * @param array<string, mixed> $request The IkbSpendRequest.
	 * @param array<string, mixed> $inputs  The fold inputs, carrying `goals` by id.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function goalOf(array $request, array $inputs): ?array {
		if ((string)($request['goal'] ?? '') !== 'goal') {
			return null;
		}

		return ($inputs['goals'][(string)($request['ikbGoalId'] ?? '')] ?? []);
	}//end goalOf()

	/**
	 * The WKR row of an exempt goal spend.
	 *
	 * @param array<string, mixed>                                            $request The request.
	 * @param array{goal: array<string, mixed>, cents: int, period: string} $spend   Its goal, the amount and the period.
	 *
	 * @return array<string, mixed>
	 */
	private static function wkrRow(array $request, array $spend): array {
		['goal' => $goal, 'cents' => $cents, 'period' => $period] = $spend;
		return [
			'year' => (int)substr($period, 0, 4),
			'date' => $period . '-01',
			'description' => 'Keuzebudget: ' . (string)($goal['name'] ?? 'doel'),
			'amount' => round(($cents / 100), 2),
			'wkrCategory' => (string)($goal['wkrCategory'] ?? 'gericht-vrijgesteld'),
			'employeeId' => (string)($request['employeeId'] ?? ''),
			'sourceReference' => 'ikb:' . (string)($request['id'] ?? ($request['@self']['id'] ?? '')),
		];
	}//end wkrRow()
}//end class
