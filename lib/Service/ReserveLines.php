<?php

/**
 * Reserve Lines
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The payout line of one reserve (holiday allowance, end-of-year) due in a
 * period: per period, in the payout month, or early on leaving
 * (payroll-reservation-payouts D4, D5, D6). Split out of
 * ReservationPayoutRunService, which keeps the reads, the fold and the writes.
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
 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Builds the payout line of one reserve due this period.
 *
 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
 */
final class ReserveLines {

	/**
	 * The reserve period arithmetic.
	 *
	 * @var ReservationPeriods
	 */
	private readonly ReservationPeriods $periods;

	/**
	 * Constructor.
	 *
	 * @param ReservationPayoutService $math The reserve arithmetic (basis periods, open balances).
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
	 */
	public function __construct(
		private readonly ReservationPayoutService $math,
	) {
		$this->periods = new ReservationPeriods();
	}//end __construct()

	/**
	 * The payout of one reserve due this period, or null.
	 *
	 * Yearly: the basis ending in the payout month, or ending now for a
	 * leaver. Per period: this period's own reserve. Counted from the month
	 * after the last payout of the kind, so an early payout on leaving is not
	 * paid again in the payout month (D4, D5, D6).
	 *
	 * @param string               $kind The reserve kind.
	 * @param array<string, mixed> $due  The administration's `schedule`, the `period`, whether the employee is `leaving`
	 *                                   this period, the employee's earlier `payslips` and `payouts` as `history`, and
	 *                                   this period's own reserve as `currentCents`.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
	 */
	public function reserveLine(string $kind, array $due): array|null {
		['schedule' => $schedule, 'period' => $period, 'leaving' => $leaving, 'history' => $history, 'currentCents' => $currentCents] = $due;
		$payoutMonth = $this->periods->payoutMonth(kind: $kind, schedule: $schedule);
		$inMonth = ((int)substr($period, 5, 2) === $payoutMonth);
		if (self::paidPerPeriod(kind: $kind, schedule: $schedule) === true) {
			return ($currentCents > 0 ? self::line(kind: $kind, reason: 'per-period', basis: ['from' => $period, 'to' => $period], amount: $currentCents) : null);
		}

		if ($inMonth === false && $leaving === false) {
			return null;
		}

		return $this->scheduledLine(kind: $kind, due: $due + ['payoutMonth' => $payoutMonth, 'inMonth' => $inMonth]);
	}//end reserveLine()

	/**
	 * The scheduled or leaving payout line of a kind: the reserve of its basis period plus this period's own.
	 *
	 * @param string               $kind The reserve kind.
	 * @param array<string, mixed> $due  The due data, see reserveLine(), plus `payoutMonth` (the month the kind is paid out) and `inMonth` (whether the period is that month).
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
	 */
	private function scheduledLine(string $kind, array $due): ?array {
		['period' => $period, 'leaving' => $leaving, 'history' => $history, 'currentCents' => $currentCents, 'payoutMonth' => $payoutMonth, 'inMonth' => $inMonth] = $due;
		$scheduled = $this->math->basisPeriod(kind: $kind, period: ($kind === ReservationPayoutService::KIND_END_OF_YEAR ? $period : $this->periods->scheduledEnd(period: $period, month: $payoutMonth, leaving: $leaving)));
		$from = $this->periods->later(a: $scheduled['from'], b: $this->periods->afterLastPayout(kind: $kind, payouts: $history['payouts']));
		$open = $this->math->openBalance(kind: $kind, basis: ['from' => $from, 'to' => $this->periods->previous(period: $period), 'payslips' => $history['payslips'], 'payouts' => $history['payouts']]);
		$amount = ($currentCents + $open);

		return ($amount > 0 ? self::line(kind: $kind, reason: ($inMonth === true ? 'scheduled' : 'leaving'), basis: ['from' => $from, 'to' => $period], amount: $amount) : null);
	}//end scheduledLine()

	/**
	 * Whether the kind is the holiday allowance and the schedule pays it every period.
	 *
	 * @param string               $kind     The reserve kind.
	 * @param array<string, mixed> $schedule The administration's schedule.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
	 */
	private static function paidPerPeriod(string $kind, array $schedule): bool {
		return ($kind === ReservationPayoutService::KIND_HOLIDAY_ALLOWANCE && $schedule['holidayAllowancePayout'] === 'per-period');
	}//end paidPerPeriod()

	/**
	 * A payout line taxed at the special rate.
	 *
	 * @param string                          $kind   The reserve kind.
	 * @param string                          $reason Why it is paid now.
	 * @param array{from: string, to: string} $basis  The basis period.
	 * @param int                             $amount The amount in cents.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/payroll-reservation-payouts/spec.md#requirement-holiday-allowance-shall-be-paid-out-on-the-administrations-schedule-and-on-leaving-req-rsp-002
	 */
	private static function line(string $kind, string $reason, array $basis, int $amount): array {
		return ['kind' => $kind, 'reason' => $reason, 'basisFrom' => $basis['from'], 'basisTo' => $basis['to'], 'amount' => $amount, 'specialRate' => true];
	}//end line()
}//end class
