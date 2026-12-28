<?php

/**
 * Payroll Net Pay Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Turns one payable PayrollRun (status approved/posted, design.md D4) into a
 * draft shillinq `PaymentRun` -- one SEPA credit-transfer line per payslip,
 * netto-loon to each employee's IBAN -- via OpenRegister's ObjectService, same
 * instance, never HTTP. humaniq holds no SEPA/bank-file machinery of its own
 * (design.md D1): the only artefact this service writes on the humaniq side is a
 * `PayrollPaymentBatch` record logging the handoff; the payment batch itself
 * is created as a shillinq `PaymentRun`, and everything from approval onward
 * (RBAC `controller` approve gate, pain.001 generation, export, CAMT.053
 * reconciliation) stays behind shillinq's own lifecycle.
 *
 * Availability is duck-typed (ADR-046 philosophy, mirroring
 * `PayrollGLPostService`): when shillinq is not installed, or its register/
 * schema cannot be resolved, the attempt is recorded `skipped-no-shillinq` and
 * the referenced PayrollRun stays payable so a later `occ humaniq:netpay:run`
 * retries (design.md D7). humaniq carries zero composer/info.xml dependency on
 * shillinq.
 *
 * Line collection is fail-closed (design.md D2): any payslip whose employee
 * cannot be resolved, whose IBAN is missing, or whose nettoPay is missing/
 * non-numeric/negative fails the WHOLE batch -- no partial batch ships.
 *
 * Idempotency is enforced in two layers (design.md D6): at most one
 * PayrollPaymentBatch in `{pending, created}` per run (service pre-check), and
 * the deterministic `runNumber` (`HRMQ-NETPAY-{period}-{administrationId}`) is
 * probed in shillinq before creating, so a crash between create and record
 * update adopts the existing PaymentRun instead of double-creating.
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
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use InvalidArgumentException;
use OCA\Humaniq\Kernel\Contracts\PayrollNetPayServiceInterface;
use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\App\IAppManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\ResolvesObjectService;
use OCA\Humaniq\Support\NormalisesRows;
use OCA\Humaniq\Service\Connection\ConnectionReporter;
use OCA\Humaniq\Support\ChecksShillinqAvailability;
use RuntimeException;

/**
 * Collects payslip net-pay lines and hands them off to shillinq as a draft
 * SEPA PaymentRun, one per payable PayrollRun.
 *
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */
class PayrollNetPayService implements PayrollNetPayServiceInterface {
	use ResolvesPayrollPayees;


	use ConvertsRowsToArrays;
	use ResolvesObjectService;
	use NormalisesRows;
	use ChecksShillinqAvailability;

	/**
	 * The app id shillinq registers under (IAppManager::isInstalled probe).
	 *
	 * @var string
	 */
	private const SHILLINQ_APP_ID = 'shillinq';

	/**
	 * The shillinq register/schema the payment run is written to.
	 *
	 * @var string
	 */
	private const SHILLINQ_REGISTER = 'shillinq';

	/**
	 * @var string
	 */
	private const SHILLINQ_SCHEMA = 'PaymentRun';

	/**
	 * This app's own net-pay batch schema.
	 *
	 * @var string
	 */
	private const BATCH_SCHEMA = 'PayrollPaymentBatch';

	/**
	 * PayrollRun statuses that make a run payable (design.md D4): GL posting
	 * and net pay are order-independent leaves.
	 *
	 * @var string[]
	 */
	private const PAYABLE_STATUSES = ['approved', 'posted'];

	/**
	 * PayrollPaymentBatch statuses that count as "active" for the
	 * at-most-one-per-run invariant (design.md D6).
	 *
	 * @var string[]
	 */
	private const ACTIVE_STATUSES = ['pending', 'created'];

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param IAppManager $appManager To duck-type-probe shillinq's presence.
	 * @param SettingsService $settingsService Register slug + net-pay config.
	 * @param LoggerInterface $logger Logger.
	 * @param ConnectionReporter|null $connections Reports whether shillinq answered to integriq; null reports nothing.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly ?ConnectionReporter $connections = null,
	) {

	}//end __construct()

	/**
	 * Process every payable PayrollRun (optionally period-filtered) -- the
	 * MVP trigger's entry point.
	 *
	 * @param string|null $period Only process runs for this wage period (YYYY-MM), or null for all.
	 *
	 * @return array<int, array<string, mixed>> One outcome array per selected run.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-007
	 */
	#[Override]
	public function processPayableRuns(?string $period = null): array {
		$results = [];
		foreach ($this->payableRuns($period) as $run) {
			$results[] = $this->processRun($run);
		}

		return $results;
	}//end processPayableRuns()

	/**
	 * Process a single PayrollRun: idempotency pre-check, duck-typed
	 * availability probe, fail-closed line collection, shillinq PaymentRun
	 * creation (or adoption via the runNumber probe). humaniq writes NOTHING
	 * back to the PayrollRun (design.md D4).
	 *
	 * @param array<string, mixed> $run The PayrollRun object.
	 *
	 * @return array<string, mixed> Outcome: {runId, status, message, batchId, paymentRunId}.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-003
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-004
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-005
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-006
	 */
	#[Override]
	public function processRun(array $run): array {
		$runId = $this->idOf($run);
		$period = trim((string)($run['period'] ?? ''));

		$early = $this->earlyOutcome(run: $run, runId: $runId, period: $period);
		if ($early !== null) {
			return $early;
		}

		$collected = $this->collectFor(run: $run, period: $period);
		if ($collected['error'] !== null) {
			return $this->collectionFailed(runId: $runId, period: $period, error: (string)$collected['error']);
		}

		return $this->createLocked(run: $run, collected: $collected + ['runId' => $runId]);
	}//end processRun()

	/**
	 * The outcome of a run that needs no collecting: unidentified, already settled or pending, or no shillinq.
	 *
	 * @param array<string, mixed> $run    The PayrollRun object.
	 * @param string               $runId  Its id, as read.
	 * @param string               $period Its trimmed period.
	 *
	 * @return array<string, mixed>|null The outcome, or null when the run goes on to collection.
	 */
	private function earlyOutcome(array $run, string $runId, string $period): ?array {
		if ($this->isIdentified(run: $run, runId: $runId) === false) {
			return $this->outcome($runId, 'failed', 'PayrollRun mist id/period/administrationId; kan niet worden verwerkt.');
		}

		$settled = $this->settledOrPending(run: $run, runId: $runId);
		if ($settled === null && $this->shillinqAvailable() === false) {
			return $this->skipWithoutShillinq(runId: $runId, period: $period);
		}

		return $settled;
	}//end earlyOutcome()

	/**
	 * Whether a run carries the id, period and administration a batch needs.
	 *
	 * @param array<string, mixed> $run   The PayrollRun object.
	 * @param string               $runId Its id, as read.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-003
	 */
	private function isIdentified(array $run, string $runId): bool {
		return $runId !== ''
			&& trim((string)($run['period'] ?? '')) !== ''
			&& trim((string)($run['administrationId'] ?? '')) !== '';
	}//end isIdentified()

	/**
	 * Record a failed batch for a run whose payment lines could not be collected.
	 *
	 * @param string $runId  The PayrollRun id.
	 * @param string $period The run period.
	 * @param string $error  Why collection failed.
	 *
	 * @return array<string, mixed> The failed outcome.
	 */
	private function collectionFailed(string $runId, string $period, string $error): array {
		$batch = $this->createBatch(
			[
				'payrollRunId' => $runId,
				'period' => $period,
				'status' => 'failed',
				'errorMessage' => $error,
			]
		);

		return $this->batched($this->outcome($runId, 'failed', $error), $batch);
	}//end collectionFailed()

	/**
	 * Collect the payment lines, or fail when the period is not a month.
	 *
	 * @param array<string, mixed> $run    The PayrollRun.
	 * @param string               $period Wage period.
	 *
	 * @return array<string, mixed> {lines, error, totalAmount, lineCount}.
	 */
	private function collectFor(array $run, string $period): array {
		if ((new WagePeriod($period))->month() === null) {
			return $this->collectFailure('PayrollRun-periode "' . $period . '" is geen maand in de vorm JJJJ-MM; de betaalopdracht heeft een uitvoerdatum nodig. Corrigeer de periode van de loonrun.');
		}

		return $this->collectLines($run);
	}//end collectFor()

	/**
	 * The outcome an active batch settles, a pending outcome when the lookup
	 * failed, or null to go on.
	 *
	 * @param array<string, mixed> $run   The PayrollRun.
	 * @param string               $runId The run id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function settledOrPending(array $run, string $runId): ?array {
		try {
			return $this->settledByActiveBatch($run);
		} catch (HandoffLookupFailed $e) {
			return $this->outcome($runId, 'pending', $e->getMessage());
		}
	}//end settledOrPending()

	/**
	 * Record a skipped batch for an instance without shillinq.
	 *
	 * @param string $runId  The run id.
	 * @param string $period Wage period.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function skipWithoutShillinq(string $runId, string $period): array {
		$batch = $this->createBatch(
			[
				'payrollRunId' => $runId,
				'period' => $period,
				'status' => 'skipped-no-shillinq',
				'errorMessage' => 'Shillinq is niet geïnstalleerd of het PaymentRun-register is niet beschikbaar; de loonrun blijft betaalbaar voor een latere poging.',
			]
		);

		$this->connections?->report(key: ConnectionReporter::LEDGER, status: 'unavailable', message: 'Shillinq is not installed, or its payment runs cannot be reached.');
		return $this->batched($this->outcome($runId, 'skipped-no-shillinq', (string)($batch['errorMessage'] ?? '')), $batch);
	}//end skipWithoutShillinq()

	/**
	 * Create the batch while holding the handoff lock of the run number.
	 *
	 * @param array<string, mixed> $run       The PayrollRun.
	 * @param array<string, mixed> $collected The collected lines, with the run id as `runId`.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function createLocked(array $run, array $collected): array {
		$runId = $collected['runId'];
		try {
			$locked = (new HandoffLock($this->container))->holding('netpay/' . $this->runNumber($run), fn (): array => $this->createUnderClaim($run, $collected));
		} catch (HandoffLookupFailed $e) {
			return $this->outcome($runId, 'pending', $e->getMessage());
		}

		return ($locked ?? $this->outcome($runId, 'pending', 'Een andere verwerking houdt de overdrachtsvergrendeling voor dit runnummer vast.'));
	}//end createLocked()

	/**
	 * The outcome an active batch of the run already settles, or null to go
	 * on: a created batch is an idempotent no-op, a fresh pending batch is
	 * another process still at work (nothing is written), and a stale one is
	 * recovered or superseded.
	 *
	 * @param array<string, mixed> $run The PayrollRun.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-006
	 */
	private function settledByActiveBatch(array $run): ?array {
		$runId = $this->idOf($run);
		$active = $this->activeBatchForRun($runId);
		$status = (string)($active['status'] ?? '');
		if ($status === 'created') {
			return $this->paidOut($this->batched($this->outcome($runId, 'created', 'Al klaargezet in shillinq (idempotent no-op).'), $active), (string)($active['shillinqPaymentRunRef'] ?? null));
		}

		if ($status !== 'pending') {
			return null;
		}

		if ((new PendingClaims(self::ACTIVE_STATUSES))->isFresh($active) === true) {
			return $this->batched($this->outcome($runId, 'pending', 'Deze loonrun wordt al door een andere verwerking klaargezet.'), $active);
		}

		return $this->recoverStalePending($active, $run);
	}//end settledByActiveBatch()

	/**
	 * Claim the run with a `pending` batch, then create or adopt the shillinq
	 * PaymentRun and settle the claim. A claim that finds another active
	 * batch of the run next to it withdraws, so two processes never both
	 * create a PaymentRun for one run.
	 *
	 * @param array<string, mixed> $run       The PayrollRun.
	 * @param array<string, mixed> $collected The collectLines() result.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-006
	 */
	private function createUnderClaim(array $run, array $collected): array {
		$runId = $this->idOf($run);
		$runNumber = $this->runNumber($run);
		$claim = $this->createBatch(['payrollRunId' => $runId, 'period' => trim((string)($run['period'] ?? '')), 'status' => 'pending', 'runNumber' => $runNumber]);
		$withdrawn = $this->contestClaim(claim: $claim, runId: $runId, runNumber: $runNumber);
		if ($withdrawn !== null) {
			return $withdrawn;
		}

		return $this->settleClaim(claim: $claim, run: $run, collected: $collected);
	}//end createUnderClaim()

	/**
	 * Create or adopt the shillinq PaymentRun for a standing claim and record the result on its batch.
	 *
	 * @param array<string, mixed> $claim     The pending batch this process holds.
	 * @param array<string, mixed> $run       The PayrollRun.
	 * @param array<string, mixed> $collected The collectLines() result.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function settleClaim(array $claim, array $run, array $collected): array {
		$runId = $this->idOf($run);
		$runNumber = $this->runNumber($run);
		try {
			$paymentRunId = $this->createOrAdoptPaymentRun($run, $collected);
		} catch (\Throwable $e) {
			return $this->claimFailed(claim: $claim, runId: $runId, error: $e);
		}

		$batch = $this->saveBatch($claim, ['status' => 'created', 'shillinqPaymentRunRef' => $paymentRunId, 'totalAmount' => $collected['totalAmount'], 'lineCount' => $collected['lineCount'], 'createdAt' => gmdate('Y-m-d\TH:i:s\Z')]);

		$this->connections?->report(key: ConnectionReporter::LEDGER, status: 'configured', message: 'Shillinq took payment run ' . $runNumber . '.');
		return $this->paidOut($this->batched($this->outcome($runId, 'created', 'Klaargezet in shillinq als PaymentRun ' . $runNumber . '.'), $batch), $paymentRunId);
	}//end settleClaim()

	/**
	 * Record that shillinq refused the payment run: the batch fails and the ledger connection reports an error.
	 *
	 * @param array<string, mixed> $claim The pending batch this process holds.
	 * @param string               $runId The PayrollRun id.
	 * @param \Throwable           $error The refusal.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function claimFailed(array $claim, string $runId, \Throwable $error): array {
		$batch = $this->saveBatch($claim, ['status' => 'failed', 'errorMessage' => 'Aanmaken van de shillinq PaymentRun is mislukt: ' . $error->getMessage()]);
		$this->connections?->report(key: ConnectionReporter::LEDGER, status: 'error', message: 'Shillinq refused the payment run: ' . $error->getMessage());

		return $this->batched($this->outcome($runId, 'failed', (string)$batch['errorMessage']), $batch);
	}//end claimFailed()

	/**
	 * Replace stale same-number claims and withdraw this claim when it finds
	 * a rival, or when the batches cannot be read.
	 *
	 * @param array<string, mixed> $claim     The pending batch this process created.
	 * @param string               $runId     The PayrollRun id.
	 * @param string               $runNumber The shillinq run number.
	 *
	 * @return array<string, mixed>|null The withdrawn outcome, null when the claim stands.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-006
	 */
	private function contestClaim(array $claim, string $runId, string $runNumber): array|null {
		$claims = new PendingClaims(self::ACTIVE_STATUSES);
		try {
			$batches = $this->batchesWhere('runNumber', $runNumber);
		} catch (HandoffLookupFailed $e) {
			return $this->withdraw(claim: $claim, runId: $runId, message: $e->getMessage());
		}

		foreach ($claims->staleOthers($batches, $claim) as $stale) {
			$this->saveBatch($stale, ['status' => 'failed', 'errorMessage' => 'Verlopen pending-poging met hetzelfde runnummer vervangen.']);
		}

		$rival = $claims->rival($batches, $claim);
		if ($rival !== null) {
			$message = ($claims->isAnotherRun($rival, $claim) === true ? 'Dubbele loonrun: een andere loonrun van deze periode en administratie heeft runnummer ' . $runNumber . ' al.' : 'Deze loonrun wordt al door een andere verwerking klaargezet.');
			return $this->withdraw(claim: $claim, runId: $runId, message: $message);
		}

		return null;
	}//end contestClaim()

	/**
	 * Withdraw the claim (mark its batch failed) and answer that the run stays pending.
	 *
	 * @param array<string, mixed> $claim   The pending batch this process created.
	 * @param string               $runId   The PayrollRun id.
	 * @param string               $message Why the claim is withdrawn.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private function withdraw(array $claim, string $runId, string $message): array {
		$withdrawn = $this->saveBatch($claim, ['status' => 'failed', 'errorMessage' => 'Ingetrokken: ' . $message]);

		return $this->batched($this->outcome($runId, 'pending', $message), $withdrawn);
	}//end withdraw()

	/**
	 * Collect one payment line per payable payslip in the run's period,
	 * fail-closed on any line error (design.md D2). Pure/side-effect-free
	 * (reads only), directly unit-testable with a mocked ObjectService.
	 *
	 * @param array<string, mixed> $run The PayrollRun object.
	 *
	 * @return array<string, mixed> {lines, error, totalAmount, lineCount}.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-003
	 */
	public function collectLines(array $run): array {
		$period = trim((string)($run['period'] ?? ''));

		$collected = $this->payslipLines(period: $period);
		$lines = $collected['lines'];
		if ($collected['errors'] !== []) {
			return $this->collectFailure(implode(' ', $collected['errors']));
		}

		if ($lines === []) {
			$none = ($collected['anyPayslips'] === true ? 'Geen te betalen loonstroken voor periode %s (alle bedragen zijn nul).' : 'Geen loonstroken gevonden voor periode %s.');

			return $this->collectFailure(sprintf($none, $period));
		}

		return ['lines' => $lines, 'error' => null, 'totalAmount' => round(($collected['totalCents'] / 100), 2), 'lineCount' => count($lines)];

	}//end collectLines()

	/**
	 * Walk the period's payslips and gather their payment lines and errors.
	 *
	 * @param string $period The run period (YYYY-MM).
	 *
	 * @return array{lines: list<array<string, mixed>>, errors: list<string>, totalCents: int, anyPayslips: bool}
	 */
	private function payslipLines(string $period): array {
		$context = ['period' => $period, 'index' => $this->employeeIndex()];
		$lines = [];
		$errors = [];
		$totalCents = 0;
		$anyPayslips = false;

		foreach ($this->payslipsForPeriod($period) as $payslip) {
			$anyPayslips = true;
			[$line, $error] = $this->lineForPayslip(payslip: $payslip, context: $context);
			$errors = array_merge($errors, ($error === null ? [] : [$error]));
			if ($error === null && $line !== null) {
				$totalCents += (int)round($line['amount'] * 100);
				$lines[] = $line;
			}
		}//end foreach

		return ['lines' => $lines, 'errors' => $errors, 'totalCents' => $totalCents, 'anyPayslips' => $anyPayslips];
	}//end payslipLines()

	/**
	 * The payment line of one payslip, an error message, or neither when the
	 * payslip has nothing to pay.
	 *
	 * @param array<string, mixed> $payslip The Payslip.
	 * @param array<string, mixed> $context The wage `period` and the employee lookup `index`: by id, by slug, by number.
	 *
	 * @return array{0: array<string, mixed>|null, 1: string|null} The line and the error.
	 */
	private function lineForPayslip(array $payslip, array $context): array {
		$payslipId = $this->idOf($payslip);
		[$amount, $error] = $this->netAmount(payslip: $payslip, payslipId: $payslipId);
		if ($amount === null) {
			// A zero nettoPay is excluded without an error (design.md D2).
			return [null, $error];
		}

		[$employee, $error] = $this->payee(payslip: $payslip, context: $context + ['payslipId' => $payslipId]);
		if ($employee === null) {
			return [null, $error];
		}

		return [$this->sepaLine(employee: $employee, payment: ['amount' => $amount, 'period' => $context['period'], 'payslipId' => $payslipId]), null];
	}//end lineForPayslip()

	/**
	 * The SEPA line paying the employee.
	 *
	 * @param array<string, mixed> $employee The Employee, with an IBAN.
	 * @param array<string, mixed> $payment  The net `amount` in euros, the wage `period` and the `payslipId`.
	 *
	 * @return array<string, mixed>
	 */
	private function sepaLine(array $employee, array $payment): array {
		return [
			'payeeId' => $this->idOf($employee),
			'payeeName' => (new PayeeNames())->payeeName($employee),
			'creditorIban' => trim((string)$employee['iban']),
			'amount' => round(((int)round($payment['amount'] * 100) / 100), 2),
			'remittanceInfo' => 'Salaris ' . $payment['period'],
			'apTransactionRef' => $payment['payslipId'],
		];
	}//end sepaLine()

	/**
	 * The payslip's positive net pay; null with the error when it is missing,
	 * not numeric or negative, null without an error when it is zero.
	 *
	 * @param array<string, mixed> $payslip   The Payslip.
	 * @param string               $payslipId The payslip id.
	 *
	 * @return array{0: float|null, 1: string|null}
	 */
	private function netAmount(array $payslip, string $payslipId): array {
		$nettoPay = ($payslip['nettoPay'] ?? null);
		if (is_numeric($nettoPay) === false) {
			return [null, sprintf('Loonstrook %s: nettoPay ontbreekt of is niet numeriek.', (new PayeeNames())->label($payslipId))];
		}

		if ((float)$nettoPay < 0.0) {
			return [null, sprintf('Loonstrook %s: nettoPay is negatief.', (new PayeeNames())->label($payslipId))];
		}

		return [((float)$nettoPay === 0.0 ? null : (float)$nettoPay), null];
	}//end netAmount()

	/**
	 * The payslip's employee with an IBAN; null with the error when the
	 * employee is not found or has no IBAN.
	 *
	 * @param array<string, mixed> $payslip The Payslip.
	 * @param array<string, mixed> $context The employee `index` (by id, slug and number) and the `payslipId`.
	 *
	 * @return array{0: array<string, mixed>|null, 1: string|null}
	 */
	private function payee(array $payslip, array $context): array {
		$employeeKey = trim((string)($payslip['employeeId'] ?? ''));
		$employee = (new PayeeNames())->resolveEmployee($employeeKey, ...$context['index']);
		if ($employee === null) {
			return [null, sprintf('Loonstrook %s: werknemer "%s" niet gevonden.', (new PayeeNames())->label($context['payslipId']), $employeeKey)];
		}

		if (trim((string)($employee['iban'] ?? '')) === '') {
			return [null, sprintf('Loonstrook %s: werknemer %s heeft geen IBAN.', (new PayeeNames())->label($context['payslipId']), (new PayeeNames())->employeeLabel($employee))];
		}

		return [$employee, null];
	}//end payee()

	/**
	 * Build a `failed` collectLines() result shape.
	 *
	 * @param string $message The diagnostic error message.
	 *
	 * @return array<string, mixed>
	 */
	private function collectFailure(string $message): array {
		return [
			'lines' => [],
			'error' => $message,
			'totalAmount' => null,
			'lineCount' => null,
		];

	}//end collectFailure()

	/**
	 * Resolve a stale `pending` PayrollPaymentBatch via the deterministic
	 * runNumber probe (design.md D6, crash-recovery): a prior invocation
	 * crashed after marking `pending` but before recording the outcome. If
	 * shillinq already carries a PaymentRun for this runNumber, adopt it as
	 * `created`; otherwise mark the stale record `failed` (superseded) and
	 * return null so the caller starts a fresh attempt.
	 *
	 * @param array<string, mixed> $stalePending The stale `pending` PayrollPaymentBatch.
	 * @param array<string, mixed> $run The PayrollRun being processed.
	 *
	 * @return array<string, mixed>|null The outcome when adopted, or null to retry fresh.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-006
	 */
	private function recoverStalePending(array $stalePending, array $run): ?array {
		$runId = $this->idOf($run);
		$runNumber = $this->runNumber($run);
		if ($this->shillinqAvailable() === false) {
			return null;
		}

		$adopted = $this->findPaymentRunByNumber($runNumber);
		if ($adopted === null) {
			$this->saveBatch($stalePending, ['status' => 'failed', 'errorMessage' => 'Verlopen pending-poging vervangen; geen bijbehorende shillinq PaymentRun gevonden.']);
			return null;
		}

		$refusal = $this->staleAdoptionRefusal(adopted: $adopted, run: $run, runNumber: $runNumber);
		if ($refusal !== null) {
			$batch = $this->saveBatch($stalePending, ['status' => 'failed', 'errorMessage' => $refusal]);
			return $this->batched($this->outcome($runId, 'failed', $refusal), $batch);
		}

		return $this->adoptStalePaymentRun(stalePending: $stalePending, adoption: ['paymentRun' => $adopted, 'runId' => $runId, 'runNumber' => $runNumber]);
	}//end recoverStalePending()

	/**
	 * Mark a stale pending batch as created against the shillinq PaymentRun already holding its run number.
	 *
	 * @param array<string, mixed> $stalePending The stale pending batch.
	 * @param array{paymentRun: array<string, mixed>, runId: string, runNumber: string} $adoption The existing shillinq PaymentRun, the PayrollRun id and the run number shared with shillinq.
	 *
	 * @return array<string, mixed> The paid-out outcome.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-004
	 */
	private function adoptStalePaymentRun(array $stalePending, array $adoption): array {
		['paymentRun' => $adopted, 'runId' => $runId, 'runNumber' => $runNumber] = $adoption;
		$paymentRunId = $this->idOf($adopted);
		$batch = $this->saveBatch($stalePending, ['status' => 'created', 'shillinqPaymentRunRef' => $paymentRunId, 'runNumber' => $runNumber, 'createdAt' => gmdate('Y-m-d\TH:i:s\Z'), 'errorMessage' => null]);
		$this->connections?->report(key: ConnectionReporter::LEDGER, status: 'configured', message: 'Shillinq holds payment run ' . $runNumber . '.');
		return $this->paidOut($this->batched($this->outcome($runId, 'created', 'Bestaande shillinq PaymentRun overgenomen (crash-recovery).'), $batch), $paymentRunId);
	}//end adoptStalePaymentRun()

	/**
	 * Find an existing shillinq PaymentRun by runNumber (idempotency probe,
	 * design.md D6), or create it when none exists yet.
	 *
	 * @param array<string, mixed> $run The PayrollRun object (period and administration).
	 * @param array<string, mixed> $collected The collectLines() result (lines and totalAmount).
	 *
	 * @return string The shillinq PaymentRun id (adopted or newly created).
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-004
	 */
	private function createOrAdoptPaymentRun(array $run, array $collected): string {
		$runNumber = $this->runNumber($run);
		$adopted = $this->findPaymentRunByNumber($runNumber);
		if ($adopted !== null) {
			$mismatch = self::adoptionMismatch(adopted: $adopted, totalAmount: (float)$collected['totalAmount'], runNumber: $runNumber);
			if ($mismatch !== null) {
				throw new RuntimeException($mismatch);
			}

			return $this->idOf($adopted);
		}

		$created = $this->objectService()->saveObject(
			object: $this->paymentRunPayload(run: $run, collected: $collected, runNumber: $runNumber),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::SHILLINQ_REGISTER, schema: self::SHILLINQ_SCHEMA)),
			_rbac: false,
			_multitenancy: false
		);

		return $this->idOf($this->toArray($created));
	}//end createOrAdoptPaymentRun()

	/**
	 * The draft PaymentRun payload shillinq receives for a PayrollRun.
	 *
	 * @param array<string, mixed> $run       The PayrollRun.
	 * @param array<string, mixed> $collected The collectLines() result (lines and totalAmount).
	 * @param string               $runNumber The run number.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function paymentRunPayload(array $run, array $collected, string $runNumber): array {
		$payload = [
			'runNumber' => $runNumber,
			'administrationId' => trim((string)($run['administrationId'] ?? '')),
			'executionDate' => $this->executionDate(trim((string)($run['period'] ?? ''))),
			'status' => 'draft',
			'lifecycleState' => 'draft',
			'currency' => 'EUR',
			'totalAmount' => (float)$collected['totalAmount'],
			'paymentLines' => $collected['lines'],
		];

		$debtorIban = trim($this->settingsService->getNetPayDebtorIban());
		if ($debtorIban !== '') {
			$payload['debtorAccountIban'] = $debtorIban;
		}

		return $payload;
	}//end paymentRunPayload()

	/**
	 * Why a stale claim may not adopt the PaymentRun shillinq carries: the
	 * run's period is not a month, its lines cannot be collected, or the
	 * totals differ. Null to adopt.
	 *
	 * @param array<string, mixed> $adopted   The PaymentRun found by run number.
	 * @param array<string, mixed> $run       The PayrollRun.
	 * @param string               $runNumber The run number.
	 *
	 * @return string|null The refusal, or null to adopt.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-006
	 */
	private function staleAdoptionRefusal(array $adopted, array $run, string $runNumber): ?string {
		if ((new WagePeriod(trim((string)($run['period'] ?? ''))))->month() === null) {
			return 'PayrollRun-periode is geen maand in de vorm JJJJ-MM; shillinq PaymentRun ' . $runNumber . ' is niet overgenomen, controleer die met de hand.';
		}

		$collected = $this->collectLines($run);
		if ($collected['error'] !== null) {
			return $collected['error'] . ' Shillinq heeft al PaymentRun ' . $runNumber . ' van een eerdere poging; controleer die met de hand.';
		}

		return self::adoptionMismatch(adopted: $adopted, totalAmount: (float)$collected['totalAmount'], runNumber: $runNumber);
	}//end staleAdoptionRefusal()

	/**
	 * Why an existing PaymentRun may not be adopted: its total differs from
	 * this run's. Null when they match.
	 *
	 * @param array<string, mixed> $adopted     The PaymentRun found by run number.
	 * @param float                $totalAmount This run's total in euros.
	 * @param string               $runNumber   The run number.
	 *
	 * @return string|null The refusal, or null to adopt.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-006
	 */
	private static function adoptionMismatch(array $adopted, float $totalAmount, string $runNumber): ?string {
		$found = (int)round(((float)($adopted['totalAmount'] ?? 0)) * 100);
		$expected = (int)round($totalAmount * 100);
		if ($found === $expected) {
			return null;
		}

		return sprintf(
			'Shillinq PaymentRun %s heeft totaal %.2f, deze loonrun %.2f; niet overgenomen, controleer die met de hand.',
			$runNumber,
			($found / 100),
			($expected / 100)
		);
	}//end adoptionMismatch()

	/**
	 * The deterministic idempotency key of a run's PaymentRun: its trimmed
	 * period and administration.
	 *
	 * @param array<string, mixed> $run The PayrollRun object.
	 *
	 * @return string The run number.
	 *
	 * @spec openspec/changes/payroll-sepa-netpay-shillinq/specs/payroll-sepa-netpay-shillinq/spec.md#REQ-PNP-006
	 */
	private function runNumber(array $run): string {
		$period = trim((string)($run['period'] ?? ''));
		return sprintf('HRMQ-NETPAY-%s-%s', ((new WagePeriod($period))->month() ?? $period), trim((string)($run['administrationId'] ?? '')));
	}//end runNumber()

	/**
	 * The shillinq PaymentRun `executionDate`: the configured
	 * `netpay_execution_day` of the wage-period month, clamped to the
	 * period's last day (design.md D5, the customary Dutch salary date).
	 *
	 * @param string $period Wage period in YYYY-MM.
	 *
	 * @return string The execution date (Y-m-d).
	 *
	 * @throws InvalidArgumentException When the period is not a month.
	 */
	private function executionDate(string $period): string {
		$date = (new WagePeriod($period))->firstDay();
		if ($date === null) {
			throw new InvalidArgumentException('PayrollRun-periode is geen maand in de vorm JJJJ-MM.');
		}

		$lastDay = (int)$date->format('t');
		$day = min($this->settingsService->getNetPayExecutionDay(), $lastDay);

		$execution = $date->setDate((int)$date->format('Y'), (int)$date->format('m'), $day);
		return $execution->format('Y-m-d');
	}//end executionDate()

	/**
	 * Search shillinq for an existing PaymentRun with the given runNumber
	 * (the idempotency probe, design.md D6).
	 *
	 * @param string $runNumber The deterministic idempotency key.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws HandoffLookupFailed When the lookup fails, so it is never read as "not found".
	 */
	private function findPaymentRunByNumber(string $runNumber): ?array {
		try {
			$rows = $this->objectService()->setRegister(self::SHILLINQ_REGISTER)->setSchema(self::SHILLINQ_SCHEMA)->findAll(['limit' => 10000, 'filters' => ['runNumber' => $runNumber]], false, false);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollNetPayService: the shillinq PaymentRun lookup failed.', ['exceptionClass' => $e::class]);
			throw new HandoffLookupFailed('Een opzoeking is mislukt; de loonrun wordt later opnieuw geprobeerd.');
		}

		foreach ($this->normaliseRows($rows) as $row) {
			if ((string)($row['runNumber'] ?? '') === $runNumber) {
				return $row;
			}
		}

		return null;
	}//end findPaymentRunByNumber()

	/**
	 * The PayrollPaymentBatch rows whose field holds the value: those of one
	 * run (`payrollRunId`), or every claim on one run number (`runNumber`).
	 * Read outside the caller's RBAC and organisation, as they are written,
	 * so a cron run and a user run see each other.
	 *
	 * @param string $field The field, `payrollRunId` or `runNumber`.
	 * @param string $value Its value.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws HandoffLookupFailed When the lookup fails, so it is never read as "none".
	 */
	private function batchesWhere(string $field, string $value): array {
		try {
			$rows = $this->objectService()->setRegister($this->register())->setSchema(self::BATCH_SCHEMA)->findAll(['limit' => 10000, 'filters' => [$field => $value]], false, false);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollNetPayService: the PayrollPaymentBatch lookup failed.', ['exceptionClass' => $e::class]);
			throw new HandoffLookupFailed('Een opzoeking is mislukt; de loonrun wordt later opnieuw geprobeerd.');
		}

		$out = [];
		foreach ($this->normaliseRows($rows) as $row) {
			if ((string)($row[$field] ?? '') === $value) {
				$out[] = $row;
			}
		}

		return $out;
	}//end batchesWhere()

	/**
	 * The active (pending/created) PayrollPaymentBatch for a run, if any --
	 * the at-most-one-per-run invariant (design.md D6).
	 *
	 * @param string $runId The PayrollRun id.
	 *
	 * @return array<string, mixed>|null
	 */
	private function activeBatchForRun(string $runId): ?array {
		foreach ($this->batchesWhere('payrollRunId', $runId) as $row) {
			if (in_array((string)($row['status'] ?? ''), self::ACTIVE_STATUSES, true) === true) {
				return $row;
			}
		}

		return null;
	}//end activeBatchForRun()

	/**
	 * Create a new PayrollPaymentBatch.
	 *
	 * @param array<string, mixed> $fields The object fields.
	 *
	 * @return array<string, mixed> The created object, normalised to an array.
	 */
	private function createBatch(array $fields): array {
		$created = $this->objectService()->saveObject(
			object: $fields,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $this->register(), schema: self::BATCH_SCHEMA)),
			_rbac: false,
			_multitenancy: false
		);

		return $this->toArray($created);
	}//end createBatch()

	/**
	 * Update an existing PayrollPaymentBatch by merging $fields onto it.
	 *
	 * @param array<string, mixed> $existing The current PayrollPaymentBatch.
	 * @param array<string, mixed> $fields The fields to overwrite.
	 *
	 * @return array<string, mixed> The saved object, normalised to an array.
	 */
	private function saveBatch(array $existing, array $fields): array {
		$id = $this->idOf($existing);

		$payload = array_merge($existing, $fields);
		unset($payload['@self']);

		$saved = $this->objectService()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $this->register(), schema: self::BATCH_SCHEMA),
				uuid: $id === '' ? null : $id
			),
			_rbac: false,
			_multitenancy: false
		);

		return $this->toArray($saved);
	}//end saveBatch()

	/**
	 * The payable PayrollRun objects (design.md D4: status approved/posted,
	 * optionally period-filtered).
	 *
	 * @param string|null $period Only runs for this wage period (YYYY-MM), or null.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function payableRuns(?string $period): array {
		try {
			$rows = $this->objectService()->setRegister($this->register())->setSchema('PayrollRun')->findAll(['limit' => 10000]);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollNetPayService: kon PayrollRun niet laden: ' . $e->getMessage());
			return [];
		}

		$out = [];
		foreach ($this->normaliseRows($rows) as $run) {
			if ($this->isPayableIn($run, $period) === true) {
				$out[] = $run;
			}
		}

		return $out;
	}//end payableRuns()

	/**
	 * Whether a run has a payable status and, when a period is asked, is for it.
	 *
	 * @param array<string, mixed> $run    The PayrollRun.
	 * @param string|null          $period Wage period (YYYY-MM), null or empty for any.
	 *
	 * @return bool
	 */
	private function isPayableIn(array $run, ?string $period): bool {
		if (in_array((string)($run['status'] ?? ''), self::PAYABLE_STATUSES, true) === false) {
			return false;
		}

		return ($period === null || $period === '' || (string)($run['period'] ?? '') === $period);
	}//end isPayableIn()

	/**
	 * The Payslip objects for a given wage period.
	 *
	 * @param string $period Wage period (YYYY-MM).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function payslipsForPeriod(string $period): array {
		try {
			$rows = $this->objectService()->setRegister($this->register())->setSchema('Payslip')->findAll(['limit' => 10000]);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollNetPayService: kon Payslip niet laden: ' . $e->getMessage());
			return [];
		}

		$out = [];
		foreach ($this->normaliseRows($rows) as $payslip) {
			if ((string)($payslip['period'] ?? '') === $period) {
				$out[] = $payslip;
			}
		}

		return $out;
	}//end payslipsForPeriod()

	/**
	 * Build the outcome array returned by processRun()/processPayableRuns().
	 *
	 * @param string $runId   The PayrollRun id.
	 * @param string $status  The outcome status.
	 * @param string $message A human-readable outcome message.
	 *
	 * @return array<string, mixed>
	 */
	private function outcome(string $runId, string $status, string $message): array {
		return [
			'runId' => $runId,
			'status' => $status,
			'message' => $message,
			'batchId' => null,
			'paymentRunId' => null,
		];

	}//end outcome()

	/**
	 * The outcome with the id of the record it wrote or found.
	 *
	 * @param array<string, mixed>      $outcome The outcome.
	 * @param array<string, mixed>|null $record  The record, if any.
	 *
	 * @return array<string, mixed>
	 */
	private function batched(array $outcome, array|null $record): array {
		if ($record !== null) {
			$recordId = $this->idOf($record);
			$outcome['batchId'] = ($recordId === '' ? null : $recordId);
		}

		return $outcome;

	}//end batched()

	/**
	 * The outcome with the shillinq id it points at.
	 *
	 * @param array<string, mixed> $outcome The outcome.
	 * @param string|null          $ref     The shillinq id, if any.
	 *
	 * @return array<string, mixed>
	 */
	private function paidOut(array $outcome, string|null $ref): array {
		$outcome['paymentRunId'] = ($ref === '' ? null : $ref);
		return $outcome;

	}//end paidOut()

	/**
	 * The object id of a row (entity or array), falling back to `@self.id`.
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
