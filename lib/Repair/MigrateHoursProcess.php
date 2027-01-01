<?php

/**
 * Humaniq Migrate Hours Process Repair Step
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * hours-process-redesign Decision 9: idempotent one-pass migration of
 * pre-existing Timesheet rows onto the entry/aggregate split. Per row:
 *
 * 1. **Backfill the identity caches** — `userId` from the linked Employee's
 *    `nextcloudUserId`, `managerUserId` via the shared OrgResolutionService
 *    chain, `administrationId` from the Employee. Rows whose chain does not
 *    resolve keep null (fail-closed for the `@me` filters, REQ-MHS-002) and
 *    are COUNTED, never per-row-logged.
 * 2. **Synthesize one entry** for a Timesheet with `hours > 0` and ZERO
 *    existing TimeEntry rows: `origin: "migration"`, `startedAt` = the first
 *    day of the period at 00:00 UTC (month grain; week grains via the same
 *    ISO-week parsing family as the typed event's grain classifier),
 *    `endedAt = startedAt + hours`, description/projectId/costCenter/
 *    billable copied down from the legacy timesheet fields. The synthetic
 *    entry is a bookkeeping artifact, not a claim about when work happened —
 *    its `origin` marker says so.
 * 3. **Recompute the aggregates** through the SAME
 *    TimesheetAggregationService the runtime listener uses, so migration and
 *    runtime can never produce different totals.
 *
 * Idempotency: step 2's guard is "zero existing entries", checked against
 * EVERY TimeEntry row (the loads page through the whole schema; a single
 * capped page of 2000 rows once missed most of 41k entries, so every run
 * re-created ~720 entries), and the entry is saved under a deterministic
 * uuid ({@see MigrationEntryIdentity}) so even a run that misses an entry
 * overwrites it instead of adding a second one. Steps 1 and 3 are pure
 * recomputes. Surplus rows left by the earlier non-idempotent runs are
 * removed by `occ humaniq:hours:dedupe-migration-entries`
 * ({@see \OCA\Humaniq\Service\MigrationEntryCleanupService}).
 *
 * What the step creates, and why it never double-counts: ONE aggregate
 * `origin: "migration"` entry per legacy timesheet that has hours and NO
 * entry at all. It stands in for hours that were only ever recorded as a
 * timesheet total. A timesheet that has per-worklog entries (from the Tempo
 * sync or from capture) gets no migration entry, because its aggregate is
 * already the sum of those entries. Warn-once semantics: exactly
 * ONE summary line per run — `humaniq: hours-process migration: N timesheets
 * processed, M entries created, K rows with unresolvable user link` — never
 * one warning per row.
 *
 * Every write runs under the request-scoped {@see InternalWriteMarker}, so
 * the mutability guard admits entries for approved historical rows (which
 * become immutable to everyone else immediately) and the stamping listener
 * lets the backfilled caches through.
 *
 * Registered under BOTH `<post-migration>` and `<install>` in
 * appinfo/info.xml — `<install>` is the only hook that runs unconditionally
 * on a fresh install (the InitializeRegister precedent documents the fleet
 * lesson); on fresh installs this step finds the seed rows and behaves
 * identically. Fails soft when OpenRegister is not (yet) enabled.
 *
 * @category Repair
 * @package  OCA\Humaniq\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Repair;

use OCA\Humaniq\Kernel\Contracts\TimesheetAggregationServiceInterface;
use OCA\Humaniq\Service\HoursMigrationStore;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\SettingsService;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Backfills identity caches, synthesizes migration entries, recomputes
 * aggregates — idempotently, with one summary line per run.
 *
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
 */
class MigrateHoursProcess implements IRepairStep {

	/**
	 * @var HoursMigrationStore
	 */
	private readonly HoursMigrationStore $store;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy OpenRegister lookup).
	 * @param InternalWriteMarker $marker The request-scoped internal-writer marker.
	 * @param OrgResolutionService $orgResolution The shared org-chain resolver.
	 * @param TimesheetAggregationServiceInterface $aggregationService The shared aggregate recompute.
	 * @param SettingsService $settingsService The humaniq settings (register slug).
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		InternalWriteMarker $marker,
		private readonly OrgResolutionService $orgResolution,
		private readonly TimesheetAggregationServiceInterface $aggregationService,
		SettingsService $settingsService,
		private readonly LoggerInterface $logger,
	) {
		$this->store = new HoursMigrationStore($container, $marker, $settingsService, $logger);

	}//end __construct()

	/**
	 * The repair step's display name.
	 *
	 * @return string The name.
	 *
	 * @spec exclude IRepairStep boilerplate — a display label with no behaviour
	 */
	#[Override]
	public function getName(): string {
		return 'Migrate humaniq timesheets onto the hours-process entry/aggregate split';
	}//end getName()

	/**
	 * Run the migration (safe to re-run; one summary line per run).
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	#[Override]
	public function run(IOutput $output): void {
		if (class_exists('OCA\OpenRegister\Service\ObjectService') === false) {
			// Fail soft: OpenRegister not (yet) enabled — the InitializeRegister precedent.
			$output->info('humaniq: hours-process migration skipped (OpenRegister is not available).');
			return;
		}

		try {
			$summary = $this->runner()->runAsActingUser(fn (): array => $this->migrate());
		} catch (\Throwable $e) {
			$this->reportFailure(error: $e, output: $output);
			return;
		}

		$line = sprintf(
			'humaniq: hours-process migration: %d timesheets processed, %d entries created, %d rows with unresolvable user link',
			$summary['processed'],
			$summary['entriesCreated'],
			$summary['unresolvableUserLinks']
		);
		$output->info($line);
		$this->logger->info($line);
	}//end run()

	/**
	 * Report a failed migration: deferred to a job in maintenance mode, else a warning.
	 *
	 * @param \Throwable $error  The failure.
	 * @param IOutput    $output The repair output.
	 *
	 * @return void
	 */
	private function reportFailure(\Throwable $error, IOutput $output): void {
		if ($this->runner()->deferIfMaintenanceDenied($error, 'OCA\Humaniq\BackgroundJob\CompleteHoursMigrationJob') === true) {
			$message = 'humaniq: hours-process migration deferred to a background job '
				. '(object folders are unreachable while maintenance mode is on).';
			$output->info($message);
			$this->logger->info($message);
			return;
		}

		$this->logger->warning(
			'humaniq: hours-process migration failed',
			['exception' => $error->getMessage()]
		);
		$output->warning('humaniq: hours-process migration failed: ' . $error->getMessage());
	}//end reportFailure()

	/**
	 * Run the full migration pass for the background-job completion vehicle.
	 *
	 * @return array{processed: int, entriesCreated: int, unresolvableUserLinks: int} The summary counters.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	public function runDeferred(): array {
		return $this->runner()->runAsActingUser(fn (): array => $this->migrate());
	}//end runDeferred()

	/**
	 * The lazily resolved execution-context runner (acting user + deferral).
	 *
	 * @return \OCA\Humaniq\Service\HoursMigrationRunner The runner.
	 *
	 * @spec exclude Trivial lazy container accessor; behaviour lives on HoursMigrationRunner.
	 */
	private function runner(): \OCA\Humaniq\Service\HoursMigrationRunner {
		return $this->container->get(\OCA\Humaniq\Service\HoursMigrationRunner::class);
	}//end runner()

	/**
	 * The migration pass. Public-facing summary counts; exactly one caller
	 * pass per run — the counters ARE the warn-once semantics.
	 *
	 * @return array{processed: int, entriesCreated: int, unresolvableUserLinks: int} The summary counters.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	public function migrate(): array {
		$identity = new TimesheetIdentityCaches(
			orgResolution: $this->orgResolution,
			employeesById: $this->indexById($this->store->loadAll('Employee')),
			unitsById: $this->indexById($this->store->loadAll('OrgUnit')),
			assignmentsByEmployeeId: $this->assignmentsByEmployeeId($this->store->loadAll('OrgAssignment'))
		);
		$entriesComplete = true;
		$entryCountByTimesheetId = $this->entryCountsByTimesheetId($this->store->loadAll('TimeEntry', $entriesComplete));

		$tally = ['processed' => 0, 'entriesCreated' => 0, 'unresolvableUserLinks' => 0];
		foreach ($this->store->loadAll('Timesheet') as $timesheet) {
			$tally = $this->migrateTimesheet($timesheet, ['identity' => $identity, 'entryCounts' => $entryCountByTimesheetId, 'entriesComplete' => $entriesComplete, 'tally' => $tally]);
		}

		return $tally;
	}//end migrate()

	/**
	 * Migrate one timesheet and count it: backfill its identity caches,
	 * synthesize one migration entry for legacy hours, and recompute its
	 * aggregates through the shared service.
	 *
	 * @param array<string, mixed>                                                                                     $timesheet The timesheet.
	 * @param array{identity: TimesheetIdentityCaches, entryCounts: array<string, int>, entriesComplete: bool, tally: array<string, int>} $run       The run's caches and tally so far.
	 *
	 * @return array<string, int> The tally after this timesheet.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	private function migrateTimesheet(array $timesheet, array $run): array {
		$id = $this->rowId($timesheet);
		if ($id === '') {
			return $run['tally'];
		}

		$run['tally']['processed']++;

		// 1. Backfill the identity caches.
		if ($this->backfillCaches(timesheet: $timesheet, identity: $run['identity']) === false) {
			$run['tally']['unresolvableUserLinks']++;
		}

		// 2. Synthesize one migration entry for legacy hours. An incomplete
		// entry read counts as one unseen entry: it cannot prove "zero entries".
		$seenEntries = (($run['entryCounts'][$id] ?? 0) + (int)($run['entriesComplete'] === false));
		if ($this->needsMigrationEntry($timesheet, $seenEntries) === true && $this->synthesizeEntry($id, $timesheet) === true) {
			$run['tally']['entriesCreated']++;
		}

		// 3. Recompute the aggregates through the shared service.
		$this->aggregationService->recomputeForTimesheet($id);
		return $run['tally'];
	}//end migrateTimesheet()

	/**
	 * Whether a timesheet carries legacy hours but no time entry yet.
	 *
	 * @param array<string, mixed> $timesheet  The timesheet.
	 * @param int                  $entryCount Its time entries.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	private function needsMigrationEntry(array $timesheet, int $entryCount): bool {
		return $entryCount <= 0 && (float)($timesheet['hours'] ?? 0) > 0;
	}//end needsMigrationEntry()

	/**
	 * Backfill `userId` / `managerUserId` / `administrationId` on one row.
	 * Writes only when a value changes (pure recompute — a re-run no-ops).
	 *
	 * @param array<string, mixed> $timesheet The timesheet payload.
	 * @param TimesheetIdentityCaches $identity The run's cache resolver.
	 *
	 * @return bool True when the user link resolved, false when it stays null.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
	 */
	private function backfillCaches(array $timesheet, TimesheetIdentityCaches $identity): bool {
		$caches = $identity->resolve($timesheet);

		if ($this->cachesDiffer(timesheet: $timesheet, caches: $caches) === true) {
			$this->store->saveTimesheet(timesheet: $timesheet, caches: $caches);
		}

		return $caches['userId'] !== null;
	}//end backfillCaches()

	/**
	 * Whether any resolved cache differs from what the timesheet already carries.
	 *
	 * @param array<string, mixed> $timesheet The timesheet row.
	 * @param array<string, mixed> $caches The resolved identity caches.
	 *
	 * @return bool True when at least one cache field differs.
	 */
	private function cachesDiffer(array $timesheet, array $caches): bool {
		foreach ($caches as $field => $value) {
			if ($this->nullableTrim($timesheet[$field] ?? null) !== $value) {
				return true;
			}
		}

		return false;

	}//end cachesDiffer()

	/**
	 * Create the one `origin: "migration"` entry for a legacy timesheet.
	 *
	 * @param string $timesheetId The timesheet uuid.
	 * @param array<string, mixed> $timesheet The timesheet payload.
	 *
	 * @return bool True when an entry was created.
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	private function synthesizeEntry(string $timesheetId, array $timesheet): bool {
		$startedAt = $this->periodStart(trim((string)($timesheet['period'] ?? '')));
		if ($startedAt === null) {
			// An unparseable period cannot anchor a synthetic booking; the
			// aggregates still recompute (to the truth: zero entries).
			return false;
		}

		$this->store->saveMigrationEntry(entry: $this->store->entryOf(timesheetId: $timesheetId, timesheet: $timesheet, startedAt: $startedAt));

		return true;
	}//end synthesizeEntry()

	/**
	 * The period's first moment at 00:00 UTC — month grain (`YYYY-MM`),
	 * week grain (`YYYY-Www`) and week-day grain (`YYYY-Www-D`), the same
	 * grain family the typed event's classifier recognises.
	 *
	 * @param string $period The period string.
	 *
	 * @return int|null The UTC start timestamp, or null when unparseable.
	 */
	private function periodStart(string $period): int|null {
		$start = false;
		if (preg_match('/^(\d{4})-(\d{2})$/', $period, $match) === 1) {
			$start = strtotime(sprintf('%s-%s-01T00:00:00Z', $match[1], $match[2]));
		}

		if (preg_match('/^(\d{4})-W(\d{2})(?:-(\d))?$/', $period, $match) === 1) {
			// strtotime understands ISO week dates; anchor to UTC midnight. No weekday means Monday.
			$start = strtotime(sprintf('%d-W%02d-%dT00:00:00Z', (int)$match[1], (int)$match[2], (int)($match[3] ?? 1)));
		}

		return ($start === false) ? null : $start;
	}//end periodStart()

	/**
	 * How many TimeEntry rows reference each timesheet.
	 *
	 * @param array<int, array<string, mixed>> $entries All TimeEntry rows.
	 *
	 * @return array<string, int> Counts keyed by timesheet uuid.
	 */
	private function entryCountsByTimesheetId(array $entries): array {
		$counts = [];
		foreach ($entries as $entry) {
			$timesheetId = trim((string)($entry['timesheetId'] ?? ''));
			if ($timesheetId !== '') {
				$counts[$timesheetId] = (($counts[$timesheetId] ?? 0) + 1);
			}
		}

		return $counts;
	}//end entryCountsByTimesheetId()

	/**
	 * The OrgAssignment index keyed by employeeId (shared chain shape).
	 *
	 * @param array<int, array<string, mixed>> $assignments All OrgAssignment rows.
	 *
	 * @return array<string, array<int, array<string, mixed>>> The index.
	 */
	private function assignmentsByEmployeeId(array $assignments): array {
		$index = [];
		foreach ($assignments as $assignment) {
			$employeeId = trim((string)($assignment['employeeId'] ?? ''));
			if ($employeeId !== '') {
				$index[$employeeId][] = $assignment;
			}
		}

		return $index;
	}//end assignmentsByEmployeeId()

	/**
	 * Key rows by their id.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, array<string, mixed>> The byId index.
	 */
	private function indexById(array $rows): array {
		$index = [];
		foreach ($rows as $row) {
			$id = $this->rowId($row);
			if ($id !== '') {
				$index[$id] = $row;
			}
		}

		return $index;
	}//end indexById()

	/**
	 * A row's id, falling back to `@self.id`, trimmed ('' when absent).
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The id.
	 */
	private function rowId(array $row): string {
		return trim((string)($row['id'] ?? $row['@self']['id'] ?? ''));
	}//end rowId()

	/**
	 * Trim to a non-empty string or null.
	 *
	 * @param mixed $value The raw value.
	 *
	 * @return string|null The trimmed value, or null.
	 */
	private function nullableTrim(mixed $value): ?string {
		$trimmed = trim((string)($value ?? ''));

		return $trimmed === '' ? null : $trimmed;
	}//end nullableTrim()

}//end class
