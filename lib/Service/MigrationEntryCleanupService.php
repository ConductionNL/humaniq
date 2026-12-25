<?php

/**
 * Humaniq Migration Entry Cleanup Service
 *
 * Removes the surplus `origin: "migration"` time entries that the earlier,
 * non-idempotent MigrateHoursProcess repair step left behind: every run of
 * `occ maintenance:repair` created one aggregate entry per legacy timesheet
 * again, because the "zero existing entries" guard only read the first 2000
 * TimeEntry rows.
 *
 * Only the repair's own aggregate rows are ever candidates. `origin:
 * "migration"` alone does not identify them: the one-off Python load of the
 * per-worklog history and the integriq Tempo sync write that origin too, and
 * those are real, dated bookings. A migration row is an aggregate only when
 * it is undated (`date` empty) AND either
 *
 * - carries the deterministic uuid of its timesheet
 *   ({@see MigrationEntryIdentity}), which only the fixed repair step writes, or
 * - has the shape the pre-fix repair step wrote: no description, no break, and
 *   a start/end span of exactly its hours (the step anchored one block of the
 *   timesheet total at the period start).
 *
 * Of the aggregate rows (every other row, of any origin, is left alone):
 *
 * - **shadowed**: the timesheet carries a dated entry of any origin. Those
 *   per-day bookings already carry the hours, so every aggregate row of that
 *   timesheet is removed.
 * - **duplicate**: otherwise the timesheet keeps one aggregate row, the one
 *   under the deterministic uuid when it exists, else the oldest (by
 *   `@self.created`, then by uuid), and the rest are removed.
 *
 * A plan that would remove a dated row is refused before anything is
 * written. The report carries a few sample uuids per reason, so an operator
 * can check them before `--apply`.
 *
 * The aggregates of every touched timesheet are recomputed afterwards through
 * the same TimesheetAggregationService the runtime listener uses. A dry run
 * (the default of the occ command) reports the counts and writes nothing.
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
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Kernel\Contracts\TimesheetAggregationServiceInterface;
use OCA\Humaniq\Support\KeepsReadableRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Finds and removes surplus migration time entries.
 *
 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
 */
class MigrationEntryCleanupService {
	use KeepsReadableRows;

	/**
	 * Page size of the TimeEntry read.
	 *
	 * @var int
	 */
	private const PAGE_SIZE = 2000;

	/**
	 * Safety stop for the paged read (pages, not rows).
	 *
	 * @var int
	 */
	private const MAX_PAGES = 1000;

	/**
	 * Sample uuids reported per reason.
	 *
	 * @var int
	 */
	private const SAMPLE_SIZE = 5;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container (lazy OpenRegister lookup).
	 * @param InternalWriteMarker $marker The request-scoped internal-writer marker.
	 * @param TimesheetAggregationServiceInterface $aggregationService The shared aggregate recompute.
	 * @param SettingsService $settingsService The humaniq settings (register slug).
	 * @param LoggerInterface $logger The logger.
	 * @param MigrationEntryIdentity $entryIdentity The deterministic migration-entry uuid.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly InternalWriteMarker $marker,
		private readonly TimesheetAggregationServiceInterface $aggregationService,
		private readonly SettingsService $settingsService,
		private readonly LoggerInterface $logger,
		private readonly MigrationEntryIdentity $entryIdentity = new MigrationEntryIdentity(),
	) {
	}//end __construct()

	/**
	 * Find, and unless dry-run remove, the surplus aggregate rows.
	 *
	 * @param bool $dryRun True to count only, without writing.
	 *
	 * @return array{timesheets: int, migrationEntries: int, aggregates: int, notAggregate: int, duplicates: int, shadowed: int, removed: int, failed: int, samples: array{duplicates: list<string>, shadowed: list<string>, notAggregate: list<string>}} The counts and sample uuids per reason.
	 *
	 * @throws RuntimeException When the TimeEntry rows cannot be read completely, or the plan would remove a dated entry.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
	 */
	public function run(bool $dryRun = true): array {
		$plan = $this->plan($this->loadEntries());

		$report = $this->dryRunReport($plan);

		$this->refuseDatedRemovals($plan['removals']);

		if ($dryRun === true) {
			return $report;
		}

		return $this->removeSurplus($plan, $report);
	}//end run()

	/**
	 * Build the report of what a run found, before anything is removed.
	 *
	 * @param array<string, mixed> $plan The plan from plan().
	 *
	 * @return array<string, mixed> The report with zero removed and failed.
	 */
	private function dryRunReport(array $plan): array {
		return [
			'timesheets' => count($plan['byTimesheet']),
			'migrationEntries' => $plan['migrationEntries'],
			'aggregates' => $plan['aggregates'],
			'notAggregate' => count($plan['notAggregate']),
			'duplicates' => count($plan['duplicates']),
			'shadowed' => count($plan['shadowed']),
			'removed' => 0,
			'failed' => 0,
			'samples' => [
				'duplicates' => array_slice(array_map('strval', array_keys($plan['duplicates'])), 0, self::SAMPLE_SIZE),
				'shadowed' => array_slice(array_map('strval', array_keys($plan['shadowed'])), 0, self::SAMPLE_SIZE),
				'notAggregate' => array_slice($plan['notAggregate'], 0, self::SAMPLE_SIZE),
			],
		];
	}//end dryRunReport()

	/**
	 * Delete the duplicate and shadowed rows and recompute the touched timesheets.
	 *
	 * @param array<string, mixed> $plan The plan from plan().
	 * @param array<string, mixed> $report The dry-run report to complete.
	 *
	 * @return array<string, mixed> The report with removed and failed counts.
	 */
	private function removeSurplus(array $plan, array $report): array {
		$touched = [];
		foreach (array_merge($plan['duplicates'], $plan['shadowed']) as $uuid => $timesheetId) {
			try {
				$this->delete((string)$uuid);
				$report['removed']++;
				$touched[$timesheetId] = true;
			} catch (\Throwable $e) {
				$report['failed']++;
				$this->logger->warning(
					'humaniq: could not remove surplus migration entry',
					['uuid' => $uuid, 'exception' => $e->getMessage()]
				);
			}
		}

		foreach (array_keys($touched) as $timesheetId) {
			$this->aggregationService->recomputeForTimesheet((string)$timesheetId);
		}

		return $report;
	}//end removeSurplus()

	/**
	 * Whether a migration row is one of the repair step's aggregate rows.
	 * Undated, and either under the deterministic uuid of its timesheet or in
	 * the shape the pre-fix repair step wrote (no description, no break, a
	 * start/end span of exactly its hours).
	 *
	 * @param string $timesheetId The row's timesheet uuid.
	 * @param array<string, mixed> $row The migration row.
	 *
	 * @return bool True for an aggregate row.
	 */
	protected function isAggregate(string $timesheetId, array $row): bool {
		if ($this->isDated($row) === true) {
			return false;
		}

		if ($this->uuidOf($row) === $this->entryIdentity->uuidFor($timesheetId)) {
			return true;
		}

		if (trim((string)($row['description'] ?? '')) !== '' || (int)($row['breakMinutes'] ?? 0) !== 0) {
			return false;
		}

		return $this->spanMatchesHours($row);
	}//end isAggregate()

	/**
	 * Whether a row's start-to-end span equals its hours, within rounding.
	 *
	 * @param array<string, mixed> $row The migration row.
	 *
	 * @return bool True when the span is the stored hours.
	 */
	private function spanMatchesHours(array $row): bool {
		$startedAt = strtotime((string)($row['startedAt'] ?? ''));
		$endedAt = strtotime((string)($row['endedAt'] ?? ''));
		if ($startedAt === false || $endedAt === false) {
			return false;
		}

		// The repair step wrote endedAt = startedAt + round(hours * 3600); the
		// stored hours are rounded to two decimals, so allow that rounding.
		return abs(($endedAt - $startedAt) - ((float)($row['hours'] ?? 0) * 3600)) <= 18;
	}//end spanMatchesHours()

	/**
	 * Whether a row is booked to a day.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return bool True when it carries a date.
	 */
	private function isDated(array $row): bool {
		return trim((string)($row['date'] ?? '')) !== '';
	}//end isDated()

	/**
	 * Refuse a plan that would remove a dated entry: those are real bookings,
	 * never the repair's aggregate rows.
	 *
	 * @param array<int, array<string, mixed>> $removals The rows the plan removes.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When a removal is dated.
	 */
	private function refuseDatedRemovals(array $removals): void {
		$dated = [];
		foreach ($removals as $row) {
			if ($this->isDated($row) === true) {
				$dated[] = $this->uuidOf($row);
			}
		}

		if ($dated !== []) {
			throw new RuntimeException(sprintf(
				'Refusing: the plan would remove %d dated entries (for example %s); only undated aggregate rows may be removed.',
				count($dated),
				implode(', ', array_slice($dated, 0, self::SAMPLE_SIZE))
			));
		}
	}//end refuseDatedRemovals()

	/**
	 * Decide which aggregate rows are surplus.
	 *
	 * @param array<int, array<string, mixed>> $entries All TimeEntry rows.
	 *
	 * @return array{byTimesheet: array<string, true>, migrationEntries: int, aggregates: int, notAggregate: list<string>, duplicates: array<string, string>, shadowed: array<string, string>, removals: list<array<string, mixed>>} Surplus uuids mapped to their timesheet, and the rows to remove.
	 */
	private function plan(array $entries): array {
		$found = $this->classify($entries);

		$plan = [
			'byTimesheet' => array_fill_keys(array_map('strval', array_keys($found['aggregates'])), true),
			'migrationEntries' => $found['migrationEntries'],
			'aggregates' => array_sum(array_map('count', $found['aggregates'])),
			'notAggregate' => $found['notAggregate'],
			'duplicates' => [],
			'shadowed' => [],
			'removals' => [],
		];

		foreach ($found['aggregates'] as $timesheetId => $rows) {
			$shadowed = isset($found['hasDated'][$timesheetId]);
			$reason = ($shadowed === true) ? 'shadowed' : 'duplicates';
			$keep = ($shadowed === true) ? null : $this->keeper((string)$timesheetId, $rows);
			foreach ($rows as $row) {
				if ($this->uuidOf($row) !== $keep) {
					$plan[$reason][$this->uuidOf($row)] = (string)$timesheetId;
					$plan['removals'][] = $row;
				}
			}
		}

		return $plan;
	}//end plan()

	/**
	 * Sort the rows: the aggregate rows per timesheet, the timesheets that
	 * carry a dated entry, and the migration rows outside the aggregate shape.
	 *
	 * @param array<int, array<string, mixed>> $entries All TimeEntry rows.
	 *
	 * @return array{aggregates: array<string, list<array<string, mixed>>>, hasDated: array<string, true>, notAggregate: list<string>, migrationEntries: int} The sorted rows.
	 */
	private function classify(array $entries): array {
		$found = ['aggregates' => [], 'hasDated' => [], 'notAggregate' => [], 'migrationEntries' => 0];
		foreach ($entries as $entry) {
			$timesheetId = trim((string)($entry['timesheetId'] ?? ''));
			if ($timesheetId === '' || $this->uuidOf($entry) === '') {
				continue;
			}

			if ($this->isDated($entry) === true) {
				$found['hasDated'][$timesheetId] = true;
			}

			if ((string)($entry['origin'] ?? '') === MigrationEntryIdentity::ORIGIN) {
				$this->tallyMigrationEntry(found: $found, timesheetId: $timesheetId, entry: $entry);
			}
		}

		return $found;
	}//end classify()

	/**
	 * Count a migration entry and file it as an aggregate or as not one.
	 *
	 * @param array<string, mixed> $found       The sorted rows so far.
	 * @param string               $timesheetId The parent timesheet.
	 * @param array<string, mixed> $entry       The migration entry.
	 *
	 * @return void
	 */
	private function tallyMigrationEntry(array &$found, string $timesheetId, array $entry): void {
		$found['migrationEntries']++;
		if ($this->isAggregate($timesheetId, $entry) === true) {
			$found['aggregates'][$timesheetId][] = $entry;
			return;
		}

		$found['notAggregate'][] = $this->uuidOf($entry);
	}//end tallyMigrationEntry()

	/**
	 * The uuid of the one migration entry a timesheet keeps: the
	 * deterministic one when present, else the oldest.
	 *
	 * @param string $timesheetId The timesheet uuid.
	 * @param array<int, array<string, mixed>> $rows Its migration entries.
	 *
	 * @return string The uuid to keep.
	 */
	private function keeper(string $timesheetId, array $rows): string {
		$deterministic = $this->entryIdentity->uuidFor($timesheetId);
		foreach ($rows as $row) {
			if ($this->uuidOf($row) === $deterministic) {
				return $deterministic;
			}
		}

		usort(
			$rows,
			fn (array $left, array $right): int => [(string)($left['@self']['created'] ?? ''), $this->uuidOf($left)]
				<=> [(string)($right['@self']['created'] ?? ''), $this->uuidOf($right)]
		);

		return $this->uuidOf($rows[0]);
	}//end keeper()

	/**
	 * A row's uuid.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The uuid.
	 */
	private function uuidOf(array $row): string {
		return trim((string)($row['id'] ?? $row['@self']['id'] ?? ''));
	}//end uuidOf()

	/**
	 * Every TimeEntry row, page by page. Fails rather than plan on a partial
	 * read: a missing worklog entry would make a shadowed row look like the
	 * only one, and a missing migration row would pick the wrong keeper.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @throws RuntimeException When a page cannot be read.
	 */
	private function loadEntries(): array {
		$all = [];
		for ($page = 0; $page < self::MAX_PAGES; $page++) {
			try {
				$rows = $this->objects()
					->setRegister($this->settingsService->getRegisterSlug())
					->setSchema('TimeEntry')
					->findAll(['limit' => self::PAGE_SIZE, 'offset' => ($page * self::PAGE_SIZE)], false, false);
			} catch (\Throwable $e) {
				throw new RuntimeException('Could not read the time entries: ' . $e->getMessage(), 0, $e);
			}

			$batch = (is_array($rows) === true) ? $rows : [];
			array_push($all, ...$this->normaliseRows($batch));
			if (count($batch) < self::PAGE_SIZE) {
				break;
			}
		}

		return $all;
	}//end loadEntries()

	/**
	 * Delete one migration entry under the internal-writer marker, so the
	 * mutability guard admits entries of approved timesheets.
	 *
	 * @param string $uuid The entry uuid.
	 *
	 * @return void
	 */
	private function delete(string $uuid): void {
		$this->marker->runInternal(function () use ($uuid): void {
			$this->objects()->deleteObject(
				new ObjectDeletion(
					uuid: $uuid,
					target: new ObjectFindTarget(register: $this->settingsService->getRegisterSlug(), schema: 'TimeEntry')
				),
				_rbac: false,
				_multitenancy: false
			);
		});
	}//end delete()

	/**
	 * A CLONED OpenRegister ObjectService — never the shared instance.
	 *
	 * @return object The cloned ObjectService.
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 */
	private function objects(): object {
		if (class_exists('OCA\OpenRegister\Service\ObjectService') === false) {
			throw new RuntimeException('OpenRegister is not installed; the time entries cannot be read.');
		}

		$service = $this->container->get('OCA\OpenRegister\Service\ObjectService');

		return clone $service;
	}//end objects()

}//end class
