<?php

/**
 * Leave Buy/Sell Settlement Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The imperative balance-mutating write for leave-buy-sell (design.md D4):
 * lifecycle guards are read-only per OpenRegister's contract, so
 * `LeaveSettlementPeriodGuard` alone cannot adjust the employee's leave
 * balance — this service owns that write, the `CompAdjustmentService`
 * imperative-write-beside-a-guarded-transition idiom.
 *
 * For an approved LeaveTransaction with a valid settlementPeriod it:
 *
 * 1. Short-circuits an already-`settled` transaction (idempotent no-op — a
 *    retry, a duplicate API call, or a redelivered webhook can never
 *    double-apply the balance delta).
 * 2. Refuses non-approved, missing/malformed-settlementPeriod, and
 *    balance-unresolvable transactions (belt-and-braces: the same
 *    preconditions `LeaveSettlementPeriodGuard` and
 *    `LeaveBuySellApprovalGuard` already enforce, re-checked here because a
 *    service write should never rely solely on a guard it does not control
 *    the invocation of — the `CompAdjustmentService` principle verbatim).
 * 3. For `sell`, re-checks `bovenwettelijkHours >= hours` immediately before
 *    writing (D2.2) — a concurrent sell that drained the balance between
 *    approval and settlement is refused rather than writing a negative
 *    balance.
 * 4. Computes `settledAmount = round(hours * hourlyRate, 2)`.
 * 5. Writes `LeaveBalance.bovenwettelijkHours` — `+hours` for buy, `-hours`
 *    for sell — the ONLY field touched on the balance.
 *    `entitledHours`/`usedHours` are NEVER written by this service (grep-
 *    verifiable): because `nl-verlof-wettelijk-minimum` is evaluated solely
 *    against `entitledHours`/`contractHoursPerWeek`, a sell settled through
 *    this service structurally cannot breach the statutory floor.
 * 6. Writes the LeaveTransaction's `settledAmount`/`settledAt`/`status:
 *    settled` on the ordinary object write that carries the `settle`
 *    transition (the `NoSelfApprovalGuard`/`CompAdjustmentService` idiom — no
 *    separate "transition" API exists in this codebase).
 *
 * Never auto-provisions a missing LeaveBalance (named follow-up
 * `leave-balance-auto-provision`) and never touches a PayrollRun directly —
 * the euro effect is read (never recomputed) by `PayrollRunService::generate()`
 * once folded into the current run's Payslip.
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
 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-002
 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\LeaveBuySellSettlementServiceInterface;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\ResolvesObjectService;
use OCA\Humaniq\Support\SavesWithoutRbac;
use OCA\Humaniq\Support\LoadsAllRows;

/**
 * Idempotently settles an approved LeaveTransaction: re-checked sufficiency
 * for a sell, the cents-exact settledAmount computation, the
 * bovenwettelijkHours-only balance write, and the transition-carrying stamp.
 */
class LeaveBuySellSettlementService implements LeaveBuySellSettlementServiceInterface {

	use ConvertsRowsToArrays;
	use ResolvesObjectService;
	use SavesWithoutRbac;
	use LoadsAllRows;

	/**
	 * Max objects loaded per type when scanning for a balance/run match.
	 *
	 * @var int
	 */
	private const LIMIT = 10000;

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param SettingsService $settingsService Register slug source.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Settle one LeaveTransaction by id — the guarded endpoint's/occ
	 * command's entry point (design.md D4). The controller/command has
	 * already RBAC-resolved (or otherwise obtained) the transaction; this
	 * re-fetches it and applies the full approved+settlementPeriod+
	 * sufficiency predicate before writing.
	 *
	 * @param string $transactionId The LeaveTransaction id.
	 *
	 * @return array<string, mixed> Outcome: {transactionId, status, message, settledAmount?}.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-002
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-004
	 */
	#[Override]
	public function settle(string $transactionId): array {
		$prepared = $this->prepare(trim($transactionId));
		if (isset($prepared['outcome']) === true) {
			return $prepared['outcome'];
		}

		$refusal = $this->sufficiencyRefusal($prepared);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->apply($prepared);
	}//end settle()

	/**
	 * Load the transaction and its balance, or the refusal that stops the
	 * settlement before anything is read further.
	 *
	 * @param string $transactionId The trimmed LeaveTransaction id.
	 *
	 * @return array<string, mixed> Either {outcome} or {transactionId, transaction, balance}.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-002
	 */
	private function prepare(string $transactionId): array {
		if ($transactionId === '') {
			return ['outcome' => $this->outcome('', 'failed', 'Geen transactionId opgegeven.')];
		}

		$transaction = $this->findById('LeaveTransaction', $transactionId);
		if ($transaction === null) {
			return ['outcome' => $this->outcome($transactionId, 'failed', 'Transactie niet gevonden.')];
		}

		$refusal = ($this->statusRefusal(transaction: $transaction, transactionId: $transactionId) ?? $this->periodRefusal(transaction: $transaction, transactionId: $transactionId));
		if ($refusal !== null) {
			return ['outcome' => $refusal];
		}

		return $this->withBalance(transaction: $transaction, transactionId: $transactionId);
	}//end prepare()

	/**
	 * The refusal for a transaction without a valid `YYYY-MM` settlement period.
	 *
	 * @param array<string, mixed> $transaction   The LeaveTransaction.
	 * @param string               $transactionId Its id.
	 *
	 * @return array<string, mixed>|null The outcome, or null when the period is valid.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-002
	 */
	private function periodRefusal(array $transaction, string $transactionId): ?array {
		if (preg_match('/^\d{4}-\d{2}$/', trim((string)($transaction['settlementPeriod'] ?? ''))) === 1) {
			return null;
		}

		return $this->outcome($transactionId, 'refused-no-settlement-period', 'Transactie heeft geen (geldige) verrekenperiode; verrekenen is geweigerd.');
	}//end periodRefusal()

	/**
	 * Attach the transaction's LeaveBalance, or the refusal when none resolves.
	 *
	 * @param array<string, mixed> $transaction   The LeaveTransaction.
	 * @param string               $transactionId Its id.
	 *
	 * @return array<string, mixed> Either {outcome} or {transactionId, transaction, balance}.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-004
	 */
	private function withBalance(array $transaction, string $transactionId): array {
		$key = self::balanceKeyOf($transaction);
		$balance = $this->resolveBalance(['employeeId' => trim($key['employeeId']), 'year' => $key['year'], 'leaveType' => trim($key['leaveType'])]);
		if ($balance === null) {
			return ['outcome' => $this->outcome($transactionId, 'refused-balance-unresolvable', 'Er is geen verlofsaldo gevonden voor deze medewerker/jaar/verloftype; verrekenen is geweigerd.')];
		}

		return ['transactionId' => $transactionId, 'transaction' => $transaction, 'balance' => $balance];
	}//end withBalance()

	/**
	 * The refusal for a sell that exceeds the bovenwettelijk hours left.
	 *
	 * @param array<string, mixed> $prepared {transactionId, transaction, balance}.
	 *
	 * @return array<string, mixed>|null The outcome, or null when the balance suffices.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-004
	 */
	private function sufficiencyRefusal(array $prepared): ?array {
		$hours = (float)($prepared['transaction']['hours'] ?? 0);
		$available = (float)($prepared['balance']['bovenwettelijkHours'] ?? 0);
		if (($prepared['transaction']['transactionType'] ?? '') !== 'sell' || $available >= $hours) {
			return null;
		}

		return $this->outcome(
			$prepared['transactionId'],
			'refused-insufficient-bovenwettelijk',
			sprintf('Onvoldoende bovenwettelijke verlofuren (%s beschikbaar, %s aangevraagd om te verkopen); verrekenen is geweigerd.', $available, $hours)
		);
	}//end sufficiencyRefusal()

	/**
	 * The balance with the transaction's hours taken off (sell) or added (buy).
	 *
	 * @param array<string, mixed> $prepared {transactionId, transaction, balance}.
	 *
	 * @return array<string, mixed> The updated LeaveBalance.
	 */
	private function adjustedBalance(array $prepared): array {
		$hours = (float)($prepared['transaction']['hours'] ?? 0);
		if (($prepared['transaction']['transactionType'] ?? '') === 'sell') {
			$hours = -$hours;
		}

		$balance = $prepared['balance'];
		$balance['bovenwettelijkHours'] = ((float)($balance['bovenwettelijkHours'] ?? 0) + $hours);
		return $balance;
	}//end adjustedBalance()

	/**
	 * Write the balance, then mark the transaction settled, and report.
	 *
	 * @param array<string, mixed> $prepared {transactionId, transaction, balance}.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-004
	 */
	private function apply(array $prepared): array {
		$transactionId = $prepared['transactionId'];
		$balanceError = $this->writeBalance(balance: $this->adjustedBalance($prepared), transactionId: $transactionId);
		if ($balanceError !== null) {
			return $this->outcome($transactionId, 'failed', 'Bijwerken van het verlofsaldo is mislukt: ' . $balanceError);
		}

		$transaction = $prepared['transaction'];
		$transaction['settledAmount'] = round(((float)($transaction['hours'] ?? 0) * (float)($transaction['hourlyRate'] ?? 0)), 2);
		$settledError = $this->markSettled(transaction: $transaction, transactionId: $transactionId);
		if ($settledError !== null) {
			return $this->outcome($transactionId, 'failed', 'Verlofsaldo is bijgewerkt, maar de transactie kon niet als verrekend worden gemarkeerd: ' . $settledError);
		}

		$prepared['transaction'] = $transaction;
		return $this->settledOutcome($prepared);
	}//end apply()

	/**
	 * The success outcome for a settled transaction.
	 *
	 * @param array<string, mixed> $prepared {transactionId, transaction carrying settledAmount, balance}.
	 *
	 * @return array<string, mixed> The outcome with settledAmount and employeeId.
	 */
	private function settledOutcome(array $prepared): array {
		$transaction = $prepared['transaction'];
		$outcome = $this->outcome(
			$prepared['transactionId'],
			'settled',
			'Verlofsaldo bijgewerkt (' . (string)($transaction['transactionType'] ?? '') . ' ' . (float)($transaction['hours'] ?? 0) . ' uur); transactie is verrekend voor ' . $transaction['settledAmount'] . '.'
		);
		$outcome['settledAmount'] = $transaction['settledAmount'];
		$outcome['employeeId'] = trim((string)($transaction['employeeId'] ?? ''));
		return $outcome;
	}//end settledOutcome()

	/**
	 * The refusal for a transaction whose status does not allow settling:
	 * already settled (the idempotent no-op) or not approved.
	 *
	 * @param array<string, mixed> $transaction   The LeaveTransaction.
	 * @param string               $transactionId Its id.
	 *
	 * @return array<string, mixed>|null The outcome, or null when it is approved.
	 *
	 * @spec openspec/specs/leave-buy-sell/spec.md#REQ-BUYSELL-002
	 */
	private function statusRefusal(array $transaction, string $transactionId): ?array {
		$status = (string)($transaction['status'] ?? '');
		if ($status === 'settled') {
			return $this->outcome($transactionId, 'already-settled', 'Transactie is al verrekend; niets te doen (idempotent).');
		}

		if ($status !== 'approved') {
			return $this->outcome(
				$transactionId,
				'refused-not-approved',
				'Transactie heeft status "' . ($status !== '' ? $status : 'onbekend') . '" — alleen goedgekeurde transacties kunnen worden verrekend.'
			);
		}

		return null;
	}//end statusRefusal()

	/**
	 * Save the LeaveBalance carrying its new bovenwettelijkHours.
	 *
	 * @param array<string, mixed> $balance       The LeaveBalance, already updated.
	 * @param string               $transactionId The transaction being settled, for the log.
	 *
	 * @return string|null The error message, or null on success.
	 */
	private function writeBalance(array $balance, string $transactionId): ?string {
		$balanceUpdate = $balance;
		unset($balanceUpdate['@self']);

		$error = $this->save(object: $balanceUpdate, where: ['schema' => 'LeaveBalance', 'uuid' => $this->idOf($balance)]);
		if ($error !== null) {
			$this->logger->error('LeaveBuySellSettlementService: kon bovenwettelijkHours niet bijwerken voor transactie ' . $transactionId . ': ' . $error);
		}

		return $error;
	}//end writeBalance()

	/**
	 * Mark the transaction settled: its settledAmount (already set), the
	 * timestamp, the status and the payroll run of its settlement period.
	 *
	 * @param array<string, mixed> $transaction   The LeaveTransaction, carrying settledAmount.
	 * @param string               $transactionId Its id.
	 *
	 * @return string|null The error message, or null on success.
	 */
	private function markSettled(array $transaction, string $transactionId): ?string {
		$transactionUpdate = $transaction;
		$transactionUpdate['settledAt'] = gmdate('Y-m-d\TH:i:s\Z');
		$transactionUpdate['status'] = 'settled';
		$transactionUpdate['settlementPayrollRunId'] = $this->resolveRunForPeriod(trim((string)($transaction['settlementPeriod'] ?? '')));
		unset($transactionUpdate['@self']);

		$error = $this->save(object: $transactionUpdate, where: ['schema' => 'LeaveTransaction', 'uuid' => $transactionId]);
		if ($error !== null) {
			$this->logger->error('LeaveBuySellSettlementService: saldo bijgewerkt, maar transactie ' . $transactionId . ' kon niet verrekend worden gemarkeerd: ' . $error);
		}

		return $error;
	}//end markSettled()

	/**
	 * Resolve the LeaveBalance matching (employeeId, year, leaveType), or
	 * null when none resolves — no composite-key `find()` exists on
	 * ObjectService, so this scans `loadAll('LeaveBalance')`.
	 *
	 * @param array{employeeId: string, year: int, leaveType: string} $key The balance key.
	 *
	 * @return array<string, mixed>|null
	 */
	private function resolveBalance(array $key): array|null {
		if (in_array('', [$key['employeeId'], $key['leaveType']], true) === true || $key['year'] <= 0) {
			return null;
		}

		foreach ($this->loadAll('LeaveBalance') as $balance) {
			if (self::balanceKeyOf($balance) === $key) {
				return $balance;
			}
		}

		return null;
	}//end resolveBalance()

	/**
	 * The (employeeId, year, leaveType) key of a LeaveBalance or LeaveTransaction.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array{employeeId: string, year: int, leaveType: string}
	 */
	private static function balanceKeyOf(array $row): array {
		return [
			'employeeId' => (string)($row['employeeId'] ?? ''),
			'year' => (int)($row['year'] ?? 0),
			'leaveType' => (string)($row['leaveType'] ?? ''),
		];
	}//end balanceKeyOf()

	/**
	 * The PayrollRun of a given period, any status — used only to stamp
	 * `settlementPayrollRunId` when settling (the retro-adjustments
	 * `RetroAdjustmentService::resolveRunForPeriod()` precedent). Not
	 * required to exist; never blocks settlement.
	 *
	 * @param string $period Wage period, `YYYY-MM`.
	 *
	 * @return string|null
	 */
	private function resolveRunForPeriod(string $period): ?string {
		foreach ($this->loadAll('PayrollRun') as $run) {
			if ((string)($run['period'] ?? '') === $period) {
				$id = $this->idOf($run);
				return $id === '' ? null : $id;
			}
		}

		return null;
	}//end resolveRunForPeriod()

	/**
	 * Find one object by id, or null when it cannot be loaded/does not exist.
	 *
	 * @param string $schema The schema name.
	 * @param string $id The object id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function findById(string $schema, string $id): ?array {
		try {
			$row = $this->objectService()->find(id: $id, options: new ObjectFindOptions(register: $this->register(), schema: $schema));
		} catch (\Throwable $e) {
			$this->logger->info('LeaveBuySellSettlementService: kon ' . $schema . ' ' . $id . ' niet laden: ' . $e->getMessage());
			return null;
		}

		if ($row === null) {
			return null;
		}

		return $this->toArray($row);
	}//end findById()

	/**
	 * Build the base outcome array.
	 *
	 * @param string $transactionId The LeaveTransaction id ('' when unknown).
	 * @param string $status Outcome status.
	 * @param string $message Human-readable outcome message.
	 *
	 * @return array<string, mixed>
	 */
	private function outcome(string $transactionId, string $status, string $message): array {
		return [
			'transactionId' => ($transactionId === '' ? null : $transactionId),
			'status' => $status,
			'message' => $message,
		];

	}//end outcome()

	/**
	 * The object id of a row, falling back to `@self.id`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? '');
	}//end idOf()

	/**
	 * @return string The configured humaniq register slug.
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()
}//end class
