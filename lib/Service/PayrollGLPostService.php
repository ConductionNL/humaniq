<?php

/**
 * Payroll GL Post Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Posts one balanced loonjournaalpost per approved PayrollRun into shillinq's
 * JournalEntry register (payroll-glpost-shillinq). humaniq holds no bookkeeping
 * machinery of its own (design.md D1): the only artefact this service writes
 * on the humaniq side is a `PayrollGLPost` record logging the handoff; the
 * journal itself is created as a shillinq `JournalEntry` through
 * OpenRegister's ObjectService, same instance, never HTTP.
 *
 * Availability is duck-typed (ADR-046 philosophy, mirroring
 * `OCA\Humaniq\Portal\PortalContributionProvider`): when shillinq is not
 * installed, or its register/schema cannot be resolved, the attempt is
 * recorded `skipped-no-shillinq` and the referenced PayrollRun stays
 * `approved` so a later `occ humaniq:glpost:run` retries (design.md D7). humaniq
 * carries zero composer/info.xml dependency on shillinq.
 *
 * Idempotency is enforced in two layers (design.md D6): at most one
 * PayrollGLPost in `{pending, posted}` per run (service pre-check), and the
 * deterministic `journalNumber` (`HRMQ-LOON-{period}-{administrationId}`) is
 * probed in shillinq before creating, so a crash between create and record
 * update adopts the existing entry instead of double-posting.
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
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use InvalidArgumentException;
use OCA\Humaniq\Kernel\Contracts\PayrollGLPostServiceInterface;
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
 * Builds and posts the balanced payroll-to-GL journal for approved runs.
 *
 * @spec openspec/specs/payroll-glpost-shillinq/spec.md
 */
class PayrollGLPostService implements PayrollGLPostServiceInterface {
	use PayrollGlLineBuilding;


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
	 * The shillinq register/schema the journal entry is written to.
	 *
	 * @var string
	 */
	private const SHILLINQ_REGISTER = 'shillinq';

	/**
	 * @var string
	 */
	private const SHILLINQ_SCHEMA = 'JournalEntry';

	/**
	 * PayrollGLPost statuses that count as "active" for the at-most-one-per-run
	 * invariant (design.md D6).
	 *
	 * @var string[]
	 */
	private const ACTIVE_STATUSES = ['pending', 'posted'];

	/**
	 * The PayrollGLPost records, built on first use.
	 *
	 * @var PayrollGLPostRecords|null
	 */
	private ?PayrollGLPostRecords $records = null;

	/**
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param IAppManager $appManager To duck-type-probe shillinq's presence.
	 * @param SettingsService $settingsService Register slug.
	 * @param PayrollBookkeepingSettings $bookkeeping The configurable RGS account numbers.
	 * @param LoggerInterface $logger Logger.
	 * @param ConnectionReporter|null $connections Reports whether shillinq answered to integriq; null reports nothing.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly SettingsService $settingsService,
		private readonly PayrollBookkeepingSettings $bookkeeping,
		private readonly LoggerInterface $logger,
		private readonly ?ConnectionReporter $connections = null,
	) {

	}//end __construct()

	/**
	 * Post every approved PayrollRun (optionally period-filtered) — the MVP
	 * trigger's entry point (design.md D5).
	 *
	 * @param string|null $period Only post runs for this wage period (YYYY-MM), or null for all.
	 *
	 * @return array<int, array<string, mixed>> One outcome array per selected run.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-006
	 */
	#[Override]
	public function postApprovedRuns(?string $period = null): array {
		$results = [];
		foreach ($this->records()->approvedRuns((string)$period) as $run) {
			$results[] = $this->postRun($run);
		}

		return $results;
	}//end postApprovedRuns()

	/**
	 * Post a single PayrollRun: idempotency pre-check, duck-typed availability
	 * probe, balanced-journal construction, shillinq JournalEntry creation (or
	 * adoption via the journalNumber probe), and — on success — the run's GL
	 * fields + status advance.
	 *
	 * @param array<string, mixed> $run The PayrollRun object.
	 *
	 * @return array<string, mixed> Outcome: {runId, status, message, glPostId, journalEntryId}.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-004
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-005
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-007
	 */
	#[Override]
	public function postRun(array $run): array {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		if ($this->isPostable($run) === false) {
			return $this->outcome($runId, 'failed', 'PayrollRun is missing id/period/administrationId; cannot post.');
		}

		try {
			$settled = $this->settledByActiveGlPost($run);
		} catch (HandoffLookupFailed $e) {
			return $this->outcome($runId, 'pending', $e->getMessage());
		}

		return ($settled ?? $this->postFresh($run));
	}//end postRun()

	/**
	 * Whether the run names the id, period and administration a post needs.
	 *
	 * @param array<string, mixed> $run The PayrollRun.
	 *
	 * @return bool
	 */
	private function isPostable(array $run): bool {
		$fields = [(string)($run['id'] ?? $run['@self']['id'] ?? ''), trim((string)($run['period'] ?? '')), trim((string)($run['administrationId'] ?? ''))];
		return in_array('', $fields, true) === false;
	}//end isPostable()

	/**
	 * Post a run no active GL post settles: record a skip when shillinq is
	 * absent, a failure when the journal cannot be built, and otherwise
	 * claim and post it under the journal number's hand-off lock.
	 *
	 * @param array<string, mixed> $run The PayrollRun.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-004
	 */
	private function postFresh(array $run): array {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		if ($this->shillinqAvailable() === false) {
			return $this->skipWithoutShillinq($run);
		}

		$built = $this->buildLines($run, $this->allocationRowsForRun($runId), $this->reclaimableVatCents($runId));
		if ($built['error'] !== null) {
			return $this->failedBuild($run, (string)$built['error']);
		}

		return $this->postLocked($run, $built);
	}//end postFresh()

	/**
	 * Claim and post the run while holding its journal number's hand-off lock.
	 *
	 * @param array<string, mixed> $run   The PayrollRun.
	 * @param array<string, mixed> $built The buildLines() result.
	 *
	 * @return array<string, mixed> The outcome; pending when another process holds the lock.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-007
	 */
	private function postLocked(array $run, array $built): array {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		try {
			$locked = (new HandoffLock($this->container))->holding('glpost/' . $this->journalNumber($run), fn (): array => $this->postUnderClaim($run, $built));
		} catch (HandoffLookupFailed $e) {
			return $this->outcome($runId, 'pending', $e->getMessage());
		}

		return ($locked ?? $this->outcome($runId, 'pending', 'Another process holds the hand-off lock for this journal number.'));
	}//end postLocked()

	/**
	 * Record that shillinq is absent: the run stays approved for a later try.
	 *
	 * @param array<string, mixed> $run The PayrollRun.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-004
	 */
	private function skipWithoutShillinq(array $run): array {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		$glPost = $this->records()->create(
			[
				'payrollRunId' => $runId,
				'period' => trim((string)($run['period'] ?? '')),
				'status' => 'skipped-no-shillinq',
				'errorMessage' => 'Shillinq is niet geïnstalleerd of het JournalEntry-register is niet beschikbaar; de loonrun blijft goedgekeurd voor een latere poging.',
			]
		);

		$this->connections?->report(key: ConnectionReporter::LEDGER, status: 'unavailable', message: 'Shillinq is not installed, or its journal entries cannot be reached.');
		return $this->glPosted($this->outcome($runId, 'skipped-no-shillinq', (string)($glPost['errorMessage'] ?? '')), $glPost);
	}//end skipWithoutShillinq()

	/**
	 * Record that the run's journal cannot be built.
	 *
	 * @param array<string, mixed> $run   The PayrollRun.
	 * @param string               $error Why the journal cannot be built.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 */
	private function failedBuild(array $run, string $error): array {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		$glPost = $this->records()->create(['payrollRunId' => $runId, 'period' => trim((string)($run['period'] ?? '')), 'status' => 'failed', 'errorMessage' => $error]);
		return $this->glPosted($this->outcome($runId, 'failed', $error), $glPost);
	}//end failedBuild()

	/**
	 * The outcome an active GL post of the run already settles, or null to
	 * go on: a posted one is an idempotent no-op, a fresh pending one is
	 * another process still at work (nothing is written), and a stale one is
	 * adopted when shillinq already carries its JournalEntry, or superseded.
	 *
	 * @param array<string, mixed> $run The PayrollRun.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-007
	 */
	private function settledByActiveGlPost(array $run): ?array {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		$active = $this->records()->activeForRun($runId);
		$status = (string)($active['status'] ?? '');
		if ($status === 'posted') {
			return $this->journalled($this->glPosted($this->outcome($runId, 'posted', 'Already posted (idempotent no-op).'), $active), (string)($active['journalEntryId'] ?? null));
		}

		if ($status !== 'pending') {
			return null;
		}

		if ((new PendingClaims(self::ACTIVE_STATUSES))->isFresh($active) === true) {
			return $this->glPosted($this->outcome($runId, 'pending', 'Another process is already posting this payroll run.'), $active);
		}

		return $this->recoverStale($run, $active);
	}//end settledByActiveGlPost()

	/**
	 * A stale pending GL post is a crash left behind (design.md D6): adopt
	 * the JournalEntry shillinq already carries for this journalNumber, or
	 * close the stale record and let the caller start a fresh attempt (null).
	 *
	 * @param array<string, mixed> $run    The PayrollRun.
	 * @param array<string, mixed> $active The stale pending GL post.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-007
	 */
	private function recoverStale(array $run, array $active): array|null {
		if ($this->shillinqAvailable() === false) {
			return null;
		}

		$adopted = $this->findJournalEntryByNumber($this->journalNumber($run));
		if ($adopted === null) {
			$this->records()->save($active, ['status' => 'failed', 'errorMessage' => 'Verlopen pending-poging vervangen; geen bijbehorende shillinq-journaalpost gevonden.']);
			return null;
		}

		return $this->adoptStale($run, ['active' => $active, 'adopted' => $adopted]);
	}//end recoverStale()

	/**
	 * Adopt the JournalEntry shillinq already carries for a stale GL post,
	 * unless this run's journal cannot be built or its totals differ.
	 *
	 * @param array<string, mixed>                                             $run   The PayrollRun.
	 * @param array{active: array<string, mixed>, adopted: array<string, mixed>} $found The stale GL post and the JournalEntry.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-007
	 */
	private function adoptStale(array $run, array $found): array {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		$journalNumber = $this->journalNumber($run);
		$built = $this->buildLines($run);
		$refusal = (new JournalAdoption())->refusal($built, ['adopted' => $found['adopted'], 'journalNumber' => $journalNumber]);
		if ($refusal !== null) {
			$glPost = $this->records()->save($found['active'], ['status' => 'failed', 'errorMessage' => $refusal]);
			return $this->glPosted($this->outcome($runId, 'failed', $refusal), $glPost);
		}

		$journalEntryId = (string)($found['adopted']['id'] ?? $found['adopted']['@self']['id'] ?? '');
		$glPost = $this->records()->save($found['active'], ['status' => 'posted', 'journalEntryId' => $journalEntryId, 'journalNumber' => $journalNumber, 'postedAt' => gmdate('Y-m-d\TH:i:s\Z'), 'errorMessage' => null]);
		$this->applySuccessToRun($run, (float)$built['glExpensePosted'], (float)$built['glLiabilityPosted']);

		$this->connections?->report(key: ConnectionReporter::LEDGER, status: 'configured', message: 'Shillinq holds journal entry ' . $journalNumber . '.');
		return $this->journalled($this->glPosted($this->outcome($runId, 'posted', 'Bestaande shillinq-journaalpost overgenomen (crash-recovery).'), $glPost), $journalEntryId);
	}//end adoptStale()


	/**
	 * Claim the run with a `pending` GL post, then create or adopt the
	 * shillinq JournalEntry and settle the claim. A claim that finds another
	 * active GL post of the run next to it withdraws, so two processes never
	 * both create a JournalEntry for one run.
	 *
	 * @param array<string, mixed> $run   The PayrollRun.
	 * @param array<string, mixed> $built The buildLines() result.
	 *
	 * @return array<string, mixed> The outcome.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-007
	 */
	private function postUnderClaim(array $run, array $built): array {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		$journalNumber = $this->journalNumber($run);
		$claim = $this->records()->create(['payrollRunId' => $runId, 'period' => trim((string)($run['period'] ?? '')), 'status' => 'pending', 'journalNumber' => $journalNumber]);
		$withdrawn = $this->contestClaim(claim: $claim, runId: $runId, journalNumber: $journalNumber);
		if ($withdrawn !== null) {
			return $withdrawn;
		}

		try {
			$journalEntryId = $this->createOrAdoptJournalEntry($run, $built['lines']);
		} catch (\Throwable $e) {
			$glPost = $this->records()->save($claim, ['status' => 'failed', 'errorMessage' => 'Aanmaken van de shillinq JournalEntry is mislukt: ' . $e->getMessage()]);
			$this->connections?->report(key: ConnectionReporter::LEDGER, status: 'error', message: 'Shillinq refused the journal entry: ' . $e->getMessage());
			return $this->glPosted($this->outcome($runId, 'failed', (string)$glPost['errorMessage']), $glPost);
		}

		$glPost = $this->records()->save($claim, ['status' => 'posted', 'journalEntryId' => $journalEntryId, 'postedAt' => gmdate('Y-m-d\TH:i:s\Z'), 'lines' => $built['lines']]);
		$this->applySuccessToRun($run, (float)$built['glExpensePosted'], (float)$built['glLiabilityPosted']);

		$this->connections?->report(key: ConnectionReporter::LEDGER, status: 'configured', message: 'Shillinq took journal entry ' . $journalNumber . '.');
		return $this->journalled($this->glPosted($this->outcome($runId, 'posted', 'Geboekt als shillinq journaalpost ' . $journalNumber . '.'), $glPost), $journalEntryId);
	}//end postUnderClaim()

	/**
	 * Replace stale same-number claims and withdraw this claim when it finds
	 * a rival, or when the records cannot be read.
	 *
	 * @param array<string, mixed> $claim         The pending record this process created.
	 * @param string               $runId         The PayrollRun id.
	 * @param string               $journalNumber The journal number.
	 *
	 * @return array<string, mixed>|null The withdrawn outcome, null when the claim stands.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-007
	 */
	private function contestClaim(array $claim, string $runId, string $journalNumber): array|null {
		$claims = new PendingClaims(self::ACTIVE_STATUSES);
		try {
			$records = $this->records()->where('journalNumber', $journalNumber);
		} catch (HandoffLookupFailed $e) {
			$withdrawn = $this->records()->save($claim, ['status' => 'failed', 'errorMessage' => 'Withdrawn: ' . $e->getMessage()]);
			return $this->glPosted($this->outcome($runId, 'pending', $e->getMessage()), $withdrawn);
		}

		foreach ($claims->staleOthers($records, $claim) as $stale) {
			$this->records()->save($stale, ['status' => 'failed', 'errorMessage' => 'Verlopen pending-poging met hetzelfde journaalnummer vervangen.']);
		}

		$rival = $claims->rival($records, $claim);
		if ($rival !== null) {
			$message = ($claims->isAnotherRun($rival, $claim) === true ? 'Duplicate run: another payroll run of this period and administration already holds journal number ' . $journalNumber . '.' : 'Another process is already posting this payroll run.');
			$withdrawn = $this->records()->save($claim, ['status' => 'failed', 'errorMessage' => 'Withdrawn: ' . $message]);
			return $this->glPosted($this->outcome($runId, 'pending', $message), $withdrawn);
		}

		return null;
	}//end contestClaim()

	/**
	 * Build the balanced 4-line journal from a run's totals (design.md D2), pure
	 * and side-effect free so it is directly unit-testable. All arithmetic is
	 * done in integer cents to guarantee debits equal credits by construction
	 * regardless of float rounding.
	 *
	 * payroll-cost-allocation D4: with the run's WageCostAllocation rows the
	 * gross and employer-charge debits are written per cost centre and
	 * project, each with its codes; whatever the rows do not cover stays one
	 * line without codes, so the debits still equal the run totals.
	 *
	 * REQ-RCPT-008: the VAT on the claims the run reimburses is booked on the
	 * VAT account, and only the rest on the reimbursements account; the debit
	 * total does not change. The VAT never exceeds the reimbursements.
	 *
	 * @param array<string, mixed>       $run         The PayrollRun object.
	 * @param list<array<string, mixed>> $allocations The run's allocation lines (none: one line per total).
	 * @param int                        $vatCents    The VAT on the claims the run reimburses, in cents.
	 *
	 * @return array<string, mixed> {lines, error, glExpensePosted, glLiabilityPosted}.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 * @spec openspec/specs/payroll-expenses-and-allowances/spec.md#REQ-PEA-004
	 * @spec openspec/specs/payroll-cost-allocation/spec.md#REQ-PCA-002
	 * @spec openspec/specs/payroll-pension-premium/spec.md#REQ-PPP-003
	 */
	public function buildLines(array $run, array $allocations = [], int $vatCents = 0): array {
		$totals = new PayrollJournalTotals($run);
		$refusal = $totals->refusal();
		if ($refusal !== null) {
			return $this->buildFailure($refusal);
		}

		[$grossCents, $chargesCents, $loonheffingCents, $netCents, $reimbursementCents] = $totals->centsInOrder();

		// payroll-expenses-and-allowances D6: reimbursements raise net with no
		// wage cost behind them, so they carry their own debit line.
		$debitTotalCents = ($grossCents + $chargesCents + $reimbursementCents);
		$creditKnownCents = ($loonheffingCents + $netCents);
		$remainderCents = ($debitTotalCents - $creditKnownCents);

		if ($remainderCents < 0) {
			return $this->buildFailure($this->inconsistentTotals(creditKnownCents: $creditKnownCents, debitTotalCents: $debitTotalCents));
		}

		$pension = $this->pensionLiability(totals: $totals, remainderCents: $remainderCents);
		if ($pension['error'] !== null) {
			return $this->buildFailure($pension['error']);
		}

		$netLiabilityCents = ($netCents + $remainderCents - $pension['cents']);

		$candidates = array_merge(
			$this->costCandidates(allocations: $allocations, run: $run, totals: ['gross' => $grossCents, 'charges' => $chargesCents]),
			$this->reimbursementCandidates(reimbursementCents: $reimbursementCents, vatCents: $vatCents),
			$this->liabilityCandidates(loonheffingCents: $loonheffingCents, netLiabilityCents: $netLiabilityCents, pension: $pension)
		);

		return $this->builtLines(lines: $this->positiveLines(candidates: $candidates), debitTotalCents: $debitTotalCents, netCents: $netCents);
	}//end buildLines()

	/**
	 * The successful buildLines() result shape.
	 *
	 * @param list<array<string, mixed>> $lines           The journal lines.
	 * @param int                        $debitTotalCents The debit total in cents.
	 * @param int                        $netCents        The net pay in cents.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-002
	 */
	private function builtLines(array $lines, int $debitTotalCents, int $netCents): array {
		return [
			'lines' => $lines,
			'error' => null,
			'glExpensePosted' => round(($debitTotalCents / 100), 2),
			'glLiabilityPosted' => round((($debitTotalCents - $netCents) / 100), 2),
		];
	}//end builtLines()

	/**
	 * Build a `failed` buildLines() result shape.
	 *
	 * @param string $message The diagnostic error message.
	 *
	 * @return array<string, mixed>
	 */
	private function buildFailure(string $message): array {
		return [
			'lines' => [],
			'error' => $message,
			'glExpensePosted' => null,
			'glLiabilityPosted' => null,
		];

	}//end buildFailure()

	/**
	 * Find an existing shillinq JournalEntry by journalNumber (idempotency
	 * probe, design.md D6), or create it when none exists yet.
	 *
	 * @param array<string, mixed> $run The PayrollRun object (id, period and administration).
	 * @param array<int, mixed> $lines The balanced journal lines.
	 *
	 * @return string The shillinq JournalEntry id (adopted or newly created).
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
	 */
	private function createOrAdoptJournalEntry(array $run, array $lines): string {
		$journalNumber = $this->journalNumber($run);
		$adopted = $this->findJournalEntryByNumber($journalNumber);
		if ($adopted !== null) {
			$mismatch = (new JournalAdoption())->adoptionMismatch(adopted: $adopted, lines: $lines, journalNumber: $journalNumber);
			if ($mismatch !== null) {
				throw new RuntimeException($mismatch);
			}

			return (string)($adopted['id'] ?? $adopted['@self']['id'] ?? '');
		}

		$payload = $this->journalPayload(run: $run, entry: ['lines' => $lines, 'journalNumber' => $journalNumber]);

		$created = $this->objectService()->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::SHILLINQ_REGISTER, schema: self::SHILLINQ_SCHEMA)),
			_rbac: false,
			_multitenancy: false
		);

		return (string)($this->toArray($created)['id'] ?? $this->toArray($created)['@self']['id'] ?? '');
	}//end createOrAdoptJournalEntry()

	/**
	 * The draft JournalEntry payload of a run's GL posting.
	 *
	 * @param array<string, mixed>                                            $run   The PayrollRun object.
	 * @param array{lines: list<array<string, mixed>>, journalNumber: string} $entry The journal lines and the run's idempotency key.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
	 */
	private function journalPayload(array $run, array $entry): array {
		$period = trim((string)($run['period'] ?? ''));
		return [
			'journalNumber' => $entry['journalNumber'],
			'entryDate' => $this->periodEndDate($period),
			'description' => sprintf('Loonjournaalpost %s — humaniq loonrun %s', $period, (string)($run['id'] ?? $run['@self']['id'] ?? '')),
			'lines' => $entry['lines'],
			'journalType' => 'manual',
			// The sub-ledger this journal comes from: shillinq's payroll
			// control-account role admits only humaniq's postings (humaniq#549).
			'sourceApp' => 'humaniq',
			'approvalState' => 'not-required',
			'administrationId' => trim((string)($run['administrationId'] ?? '')),
			'state' => 'draft',
		];
	}//end journalPayload()


	/**
	 * The deterministic idempotency key of a run's JournalEntry: its trimmed
	 * period and administration.
	 *
	 * @param array<string, mixed> $run The PayrollRun object.
	 *
	 * @return string The journal number.
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-003
	 */
	private function journalNumber(array $run): string {
		$period = trim((string)($run['period'] ?? ''));
		return sprintf('HRMQ-LOON-%s-%s', ((new WagePeriod($period))->month() ?? $period), trim((string)($run['administrationId'] ?? '')));
	}//end journalNumber()

	/**
	 * The last day of a YYYY-MM wage period, per design.md D3 (`entryDate` =
	 * last day of the wage period).
	 *
	 * @param string $period Wage period in YYYY-MM.
	 *
	 * @return string The period-end date (Y-m-d).
	 *
	 * @throws InvalidArgumentException When the period is not a month.
	 */
	private function periodEndDate(string $period): string {
		$firstDay = (new WagePeriod($period))->firstDay();
		if ($firstDay === null) {
			throw new InvalidArgumentException('PayrollRun-periode is geen maand in de vorm JJJJ-MM.');
		}

		return $firstDay->format('Y-m-t');
	}//end periodEndDate()

	/**
	 * Apply the success effects to the PayrollRun (design.md D4): the numeric
	 * `glExpensePosted`/`glLiabilityPosted` amounts `xc-payroll-gl-reconciliation`
	 * compares cents-equal, and the `approved -> posted` status advance.
	 *
	 * @param array<string, mixed> $run The PayrollRun object.
	 * @param float $glExpensePosted Total gross + employer charges.
	 * @param float $glLiabilityPosted Total gross + employer charges − net.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/payroll-glpost-shillinq/specs/payroll-glpost-shillinq/spec.md#REQ-PGP-005
	 */
	private function applySuccessToRun(array $run, float $glExpensePosted, float $glLiabilityPosted): void {
		$runId = (string)($run['id'] ?? $run['@self']['id'] ?? '');
		if ($runId === '') {
			return;
		}

		$payload = $run;
		unset($payload['@self']);
		$payload['glExpensePosted'] = $glExpensePosted;
		$payload['glLiabilityPosted'] = $glLiabilityPosted;
		$payload['status'] = 'posted';

		try {
			$this->objectService()->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $this->register(), schema: 'PayrollRun'),
					uuid: $runId
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->error('PayrollGLPostService: kon PayrollRun ' . $runId . ' niet bijwerken na boeken: ' . $e->getMessage());
		}

	}//end applySuccessToRun()

	/**
	 * Search shillinq for an existing JournalEntry with the given journalNumber
	 * (the idempotency probe, design.md D6).
	 *
	 * @param string $journalNumber The deterministic idempotency key.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws HandoffLookupFailed When the lookup fails, so it is never read as "not found".
	 */
	private function findJournalEntryByNumber(string $journalNumber): ?array {
		try {
			$rows = $this->objectService()->setRegister(self::SHILLINQ_REGISTER)->setSchema(self::SHILLINQ_SCHEMA)->findAll(['limit' => 10000, 'filters' => ['journalNumber' => $journalNumber]], false, false);
		} catch (\Throwable $e) {
			$this->logger->warning('PayrollGLPostService: the shillinq JournalEntry lookup failed.', ['exceptionClass' => $e::class]);
			throw new HandoffLookupFailed('A lookup failed; the payroll run is tried again later.');
		}

		foreach ($this->normaliseRows($rows) as $row) {
			if ((string)($row['journalNumber'] ?? '') === $journalNumber) {
				return $row;
			}
		}

		return null;
	}//end findJournalEntryByNumber()

	/**
	 * Build the outcome array returned by postRun()/postApprovedRuns().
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
			'glPostId' => null,
			'journalEntryId' => null,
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
	private function glPosted(array $outcome, array|null $record): array {
		if ($record !== null) {
			$recordId = (string)($record['id'] ?? $record['@self']['id'] ?? '');
			$outcome['glPostId'] = ($recordId === '' ? null : $recordId);
		}

		return $outcome;

	}//end glPosted()

	/**
	 * The outcome with the shillinq id it points at.
	 *
	 * @param array<string, mixed> $outcome The outcome.
	 * @param string|null          $ref     The shillinq id, if any.
	 *
	 * @return array<string, mixed>
	 */
	private function journalled(array $outcome, string|null $ref): array {
		$outcome['journalEntryId'] = $ref;
		return $outcome;

	}//end journalled()

	/**
	 * The PayrollGLPost records and approved runs, built on first use.
	 *
	 * @return PayrollGLPostRecords
	 */
	private function records(): PayrollGLPostRecords {
		$this->records ??= new PayrollGLPostRecords($this->container, $this->settingsService, $this->logger, self::ACTIVE_STATUSES);
		return $this->records;
	}//end records()

	/**
	 * @return string The configured humaniq register slug.
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();
	}//end register()
}//end class
