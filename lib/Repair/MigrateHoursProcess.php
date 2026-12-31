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
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\MigrationEntryIdentity;
use OCA\Humaniq\Service\OrgResolutionService;
use OCA\Humaniq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Humaniq\Support\KeepsReadableRows;

/**
 * Backfills identity caches, synthesizes migration entries, recomputes
 * aggregates — idempotently, with one summary line per run.
 *
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/mijn-hr-self-service/spec.md#REQ-MHS-002:-Timesheet,-Expense,-LeaveRequest-and-Payslip-SHALL-carry-an-optional-denormalized-userId
 */
class MigrateHoursProcess implements IRepairStep {

	use KeepsReadableRows;

	/**
	 * Upper bound for lookup queries (dev-stage volumes).
	 *
	 * @var int
	 */
	private const LOOKUP_LIMIT = 2000;

	/**
	 * Safety stop for the paged loads (pages, not rows).
	 *
	 * @var int
	 */
	private const MAX_PAGES = 1000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy OpenRegister lookup).
	 * @param InternalWriteMarker $marker The request-scoped internal-writer marker.
	 * @param OrgResolutionService $orgResolution The shared org-chain resolver.
	 * @param TimesheetAggregationServiceInterface $aggregationService The shared aggregate recompute.
	 * @param SettingsService $settingsService The humaniq settings (register slug).
	 * @param LoggerInterface $logger The logger.
	 * @param MigrationEntryIdentity $entryIdentity The deterministic migration-entry uuid.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly InternalWriteMarker $marker,
		private readonly OrgResolutionService $orgResolution,
		private readonly TimesheetAggregationServiceInterface $aggregationService,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly MigrationEntryIdentity $entryIdentity = new MigrationEntryIdentity(),
	) {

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
			employeesById: $this->indexById($this->loadAll('Employee')),
			unitsById: $this->indexById($this->loadAll('OrgUnit')),
			assignmentsByEmployeeId: $this->assignmentsByEmployeeId($this->loadAll('OrgAssignment'))
		);
		$entriesComplete = true;
		$entryCountByTimesheetId = $this->entryCountsByTimesheetId($this->loadAll('TimeEntry', $entriesComplete));

		$tally = ['processed' => 0, 'entriesCreated' => 0, 'unresolvableUserLinks' => 0];
		foreach ($this->loadAll('Timesheet') as $timesheet) {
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
		$timesheetId = $this->rowId($timesheet);
		$caches = $identity->resolve($timesheet);

		if ($this->cachesDiffer(timesheet: $timesheet, caches: $caches) === true) {
			$payload = array_merge($this->stripSelf($timesheet), $caches);
			$this->marker->runInternal(function () use ($payload, $timesheetId): void {
				$this->objects()->saveObject(
					object: $payload,
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(
								register: $this->settingsService->getRegisterSlug(),
								schema: 'Timesheet'
							),
						uuid: $timesheetId
					),
					_rbac: false,
					_multitenancy: false
				);
			});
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

		$entry = $this->entryOf(timesheetId: $timesheetId, timesheet: $timesheet, startedAt: $startedAt);

		// A deterministic uuid makes the save an upsert: a re-run overwrites the
		// entry it created before instead of adding another one.
		$uuid = $this->entryIdentity->uuidFor($timesheetId);

		$this->marker->runInternal(function () use ($entry, $uuid): void {
			$this->objects()->saveObject(
				object: $entry,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(
						register: $this->settingsService->getRegisterSlug(),
						schema: 'TimeEntry'
					),
					uuid: $uuid
				),
				_rbac: false,
				_multitenancy: false
			);
		});

		return true;
	}//end synthesizeEntry()

	/**
	 * The `origin: "migration"` entry payload for a legacy timesheet.
	 *
	 * @param string $timesheetId The timesheet uuid.
	 * @param array<string, mixed> $timesheet The timesheet payload.
	 * @param int $startedAt The period's UTC start timestamp.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
	 */
	private function entryOf(string $timesheetId, array $timesheet, int $startedAt): array {
		$hours = (float)($timesheet['hours'] ?? 0);
		$endedAt = ($startedAt + (int)round($hours * 3600));

		$entry = [
			'timesheetId' => $timesheetId,
			'startedAt' => gmdate('Y-m-d\TH:i:s\Z', $startedAt),
			'endedAt' => gmdate('Y-m-d\TH:i:s\Z', $endedAt),
			'breakMinutes' => 0,
			'hours' => round($hours, 2),
			'description' => (string)($timesheet['description'] ?? ''),
			'projectId' => $this->nullableTrim($timesheet['projectId'] ?? null),
			'costCenter' => $this->nullableTrim($timesheet['costCenter'] ?? null),
			'billable' => (bool)($timesheet['billable'] ?? false),
			'userId' => $this->nullableTrim($timesheet['userId'] ?? null),
			'administrationId' => $this->nullableTrim($timesheet['administrationId'] ?? null),
			'origin' => MigrationEntryIdentity::ORIGIN,
		];

		// The synthetic entry inherits the timesheet's employee link verbatim —
		// it is the SAME person's hours, and `TimeEntry.employeeId` is
		// `$ref: Employee` + `format: uuid`, so the value carried over is the
		// target's uuid. A legacy timesheet with no employee link contributes no
		// key at all rather than an empty string: `employeeId` is deliberately
		// absent from TimeEntry's `required` list (the stamp listener resolves it
		// after validation), so omitting it is legal, whereas writing "" would be
		// a uuid-format violation that fails the whole migration write.
		$employeeId = trim((string)($timesheet['employeeId'] ?? ''));
		if ($employeeId !== '') {
			$entry['employeeId'] = $employeeId;
		}

		return $entry;
	}//end entryOf()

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
	 * Load EVERY row of a schema as arrays, page by page. One capped page is
	 * not enough: the entry-count guard must see every TimeEntry, or it
	 * re-creates entries for timesheets whose entries fell outside the page.
	 *
	 * @param string $schema The schema slug.
	 * @param bool $complete Set to false when a page could not be read.
	 *
	 * @param-out bool $complete
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function loadAll(string $schema, bool &$complete = true): array {
		$complete = true;
		$all = [];
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			try {
				$rows = $this->objects()
					->setRegister($this->settingsService->getRegisterSlug())
					->setSchema($schema)
					->findAll(['limit' => self::LOOKUP_LIMIT, 'offset' => ($page * self::LOOKUP_LIMIT)], false, false);
			} catch (\Throwable $e) {
				$this->logger->warning('humaniq: MigrateHoursProcess could not load ' . $schema . ': ' . $e->getMessage());
				$complete = false;
				return $all;
			}

			$batch = (array)$rows;
			array_push($all, ...$this->normaliseRows($batch));
			if (count($batch) < self::LOOKUP_LIMIT) {
				break;
			}
		}

		return $all;
	}//end loadAll()

	/**
	 * Drop the read-model `@self` envelope before writing back.
	 *
	 * @param array<string, mixed> $row The row as read.
	 *
	 * @return array<string, mixed> The writable payload.
	 */
	private function stripSelf(array $row): array {
		unset($row['@self']);

		return $row;
	}//end stripSelf()

	/**
	 * A CLONED OpenRegister ObjectService — never the shared instance, whose
	 * register/schema context may be someone else's live state.
	 *
	 * @return object The cloned ObjectService.
	 */
	private function objects(): object {
		$service = $this->container->get('OCA\OpenRegister\Service\ObjectService');

		return clone $service;
	}//end objects()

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
