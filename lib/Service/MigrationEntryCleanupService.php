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
 * Which rows are surplus (only `origin === "migration"` rows are ever
 * touched; capture, Tempo sync and every other origin are left alone):
 *
 * - **duplicate**: a timesheet carries more than one migration entry. One is
 *   kept: the one under the deterministic uuid ({@see MigrationEntryIdentity})
 *   when it exists, else the oldest (by `@self.created`, then by uuid), and
 *   the rest are removed.
 * - **shadowed**: a timesheet carries a migration entry AND entries of any
 *   other origin. The migration entry stands in for hours that exist only as
 *   a timesheet total; next to per-worklog entries it counts the same hours
 *   twice, so every migration entry of that timesheet is removed.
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
	 * Find, and unless dry-run remove, the surplus migration entries.
	 *
	 * @param bool $dryRun True to count only, without writing.
	 *
	 * @return array{timesheets: int, migrationEntries: int, duplicates: int, shadowed: int, removed: int, failed: int} The counts.
	 *
	 * @throws RuntimeException When the TimeEntry rows cannot be read completely.
	 *
	 * @spec openspec/specs/time-entry-capture/spec.md#REQ-TEC-004
	 */
	public function run(bool $dryRun = true): array {
		$plan = $this->plan($this->loadEntries());

		$report = [
			'timesheets' => count($plan['byTimesheet']),
			'migrationEntries' => $plan['migrationEntries'],
			'duplicates' => count($plan['duplicates']),
			'shadowed' => count($plan['shadowed']),
			'removed' => 0,
			'failed' => 0,
		];

		if ($dryRun === true) {
			return $report;
		}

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
	}//end run()

	/**
	 * Decide which migration entries are surplus.
	 *
	 * @param array<int, array<string, mixed>> $entries All TimeEntry rows.
	 *
	 * @return array{byTimesheet: array<string, true>, migrationEntries: int, duplicates: array<string, string>, shadowed: array<string, string>} Surplus uuids mapped to their timesheet.
	 */
	private function plan(array $entries): array {
		$migration = [];
		$hasOther = [];
		$count = 0;
		foreach ($entries as $entry) {
			$timesheetId = trim((string)($entry['timesheetId'] ?? ''));
			$uuid = trim((string)($entry['id'] ?? $entry['@self']['id'] ?? ''));
			if ($timesheetId === '' || $uuid === '') {
				continue;
			}

			if ((string)($entry['origin'] ?? '') !== MigrationEntryIdentity::ORIGIN) {
				$hasOther[$timesheetId] = true;
				continue;
			}

			$count++;
			$migration[$timesheetId][] = $entry;
		}

		$duplicates = [];
		$shadowed = [];
		foreach ($migration as $timesheetId => $rows) {
			if (isset($hasOther[$timesheetId]) === true) {
				foreach ($rows as $row) {
					$shadowed[$this->uuidOf($row)] = (string)$timesheetId;
				}

				continue;
			}

			$keep = $this->keeper((string)$timesheetId, $rows);
			foreach ($rows as $row) {
				if ($this->uuidOf($row) !== $keep) {
					$duplicates[$this->uuidOf($row)] = (string)$timesheetId;
				}
			}
		}

		return [
			'byTimesheet' => array_fill_keys(array_map('strval', array_keys($migration)), true),
			'migrationEntries' => $count,
			'duplicates' => $duplicates,
			'shadowed' => $shadowed,
		];
	}//end plan()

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
	 */
	private function objects(): object {
		$service = $this->container->get('OCA\OpenRegister\Service\ObjectService');

		return clone $service;
	}//end objects()

}//end class
