<?php

/**
 * MigrationEntryCleanupService unit tests
 *
 * The surplus aggregate rows two non-idempotent MigrateHoursProcess runs
 * left behind: a duplicated aggregate is reduced to exactly one (the
 * deterministic one when present, else the oldest), an aggregate next to
 * dated entries is removed so the hours count once, dated migration entries
 * (the Python load, the Tempo sync) are never touched, a plan that would
 * remove a dated row is refused, a dry run writes nothing and reports sample
 * uuids, and a second apply finds nothing.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\MigrationEntryCleanupService;
use OCA\Humaniq\Service\MigrationEntryIdentity;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Service\TimesheetAggregationService;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\Humaniq\Tests\Unit\Support\FakeObjectStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Duplicate and shadowed migration entries, dry run and idempotency.
 */
class MigrationEntryCleanupServiceTest extends TestCase {

	/**
	 * The in-memory register.
	 *
	 * @var FakeObjectStore
	 */
	private FakeObjectStore $store;

	/**
	 * The subject.
	 *
	 * @var MigrationEntryCleanupService
	 */
	private MigrationEntryCleanupService $cleanup;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new FakeObjectStore();
		$marker = new InternalWriteMarker();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$container = new FakeContainer(['OCA\OpenRegister\Service\ObjectService' => $this->store]);

		$this->cleanup = new MigrationEntryCleanupService(
			container: $container,
			marker: $marker,
			aggregationService: new TimesheetAggregationService(
				container: $container,
				marker: $marker,
				settingsService: $settings
			),
			settingsService: $settings,
			logger: new NullLogger()
		);

		$identity = new MigrationEntryIdentity();

		// A legacy timesheet the old step migrated twice: two aggregate rows.
		$this->store->seed('Timesheet', 'ts-legacy', ['period' => '2026-05', 'hours' => 2100.0]);
		$this->store->seed('TimeEntry', 'old-run-2', $this->migrationEntry('ts-legacy', 1050.0, '2026-12-21T10:00:00+00:00'));
		$this->store->seed('TimeEntry', 'old-run-1', $this->migrationEntry('ts-legacy', 1050.0, '2026-12-20T10:00:00+00:00'));

		// A timesheet whose first migrated row already has the deterministic uuid.
		$this->store->seed('Timesheet', 'ts-new', ['period' => '2026-06', 'hours' => 80.0]);
		$this->store->seed('TimeEntry', 'aaa-legacy-dup', $this->migrationEntry('ts-new', 40.0, '2026-12-01T10:00:00+00:00'));
		$this->store->seed('TimeEntry', $identity->uuidFor('ts-new'), $this->migrationEntry('ts-new', 40.0, '2026-12-22T10:00:00+00:00'));

		// A timesheet with Tempo worklogs AND a migration aggregate: counted twice.
		$this->store->seed('Timesheet', 'ts-tempo', ['period' => '2026-05', 'hours' => 24.0]);
		$this->store->seed('TimeEntry', 'worklog-1', ['timesheetId' => 'ts-tempo', 'date' => '2026-05-04', 'hours' => 4.0, 'origin' => 'tempo']);
		$this->store->seed('TimeEntry', 'worklog-2', ['timesheetId' => 'ts-tempo', 'date' => '2026-05-05', 'hours' => 8.0, 'origin' => 'tempo']);
		$this->store->seed('TimeEntry', 'tempo-migrated', $this->migrationEntry('ts-tempo', 12.0, '2026-12-20T10:00:00+00:00'));

		// A healthy timesheet with exactly one migration entry.
		$this->store->seed('Timesheet', 'ts-single', ['period' => '2026-04', 'hours' => 10.0]);
		$this->store->seed('TimeEntry', 'single', $this->migrationEntry('ts-single', 10.0, '2026-12-20T10:00:00+00:00'));
	}//end setUp()

	/**
	 * A dry run counts and writes nothing.
	 *
	 * @return void
	 */
	public function testDryRunCountsAndWritesNothing(): void {
		$before = $this->store->state->objects;

		$report = $this->cleanup->run(dryRun: true);

		$this->assertSame(4, $report['timesheets']);
		$this->assertSame(6, $report['migrationEntries']);
		$this->assertSame(6, $report['aggregates']);
		$this->assertSame(2, $report['duplicates']);
		$this->assertSame(1, $report['shadowed']);
		$this->assertSame(0, $report['removed']);
		$this->assertSame(['old-run-2', 'aaa-legacy-dup'], $report['samples']['duplicates'], 'Sample uuids per reason, for the operator to check.');
		$this->assertSame(['tempo-migrated'], $report['samples']['shadowed']);
		$this->assertSame($before, $this->store->state->objects, 'Nothing is written on a dry run.');
	}//end testDryRunCountsAndWritesNothing()

	/**
	 * Apply keeps exactly one set: one migration entry per legacy timesheet
	 * (the deterministic one, else the oldest), none next to worklogs, and
	 * the worklogs untouched.
	 *
	 * @return void
	 */
	public function testApplyKeepsExactlyOneSet(): void {
		$report = $this->cleanup->run(dryRun: false);

		$this->assertSame(3, $report['removed']);
		$this->assertSame(0, $report['failed']);

		$ids = array_keys($this->store->state->objects['TimeEntry']);
		sort($ids);
		$expected = ['old-run-1', (new MigrationEntryIdentity())->uuidFor('ts-new'), 'single', 'worklog-1', 'worklog-2'];
		sort($expected);
		$this->assertSame($expected, $ids, 'The oldest / deterministic entry stays; worklogs are never touched.');
	}//end testApplyKeepsExactlyOneSet()

	/**
	 * After apply the recomputed aggregates count every hour once: the
	 * legacy timesheet carries one aggregate, the Tempo timesheet only its
	 * worklogs.
	 *
	 * @return void
	 */
	public function testReportsNoLongerDoubleCount(): void {
		$this->cleanup->run(dryRun: false);

		$timesheets = $this->store->state->objects['Timesheet'];
		$this->assertSame(1050.0, (float)$timesheets['ts-legacy']['hours']);
		$this->assertSame(40.0, (float)$timesheets['ts-new']['hours']);
		$this->assertSame(12.0, (float)$timesheets['ts-tempo']['hours'], 'Worklogs only, not worklogs plus the aggregate.');
		$this->assertSame(10.0, (float)$timesheets['ts-single']['hours'], 'An untouched timesheet is not rewritten.');
	}//end testReportsNoLongerDoubleCount()

	/**
	 * A second apply finds nothing to remove.
	 *
	 * @return void
	 */
	public function testSecondApplyRemovesNothing(): void {
		$this->cleanup->run(dryRun: false);

		$second = $this->cleanup->run(dryRun: false);

		$this->assertSame(0, $second['duplicates']);
		$this->assertSame(0, $second['shadowed']);
		$this->assertSame(0, $second['removed']);
	}//end testSecondApplyRemovesNothing()

	/**
	 * More entries than one page: the read pages through all of them.
	 *
	 * @return void
	 */
	public function testReadsEveryPage(): void {
		for ($i = 0; $i < 2100; $i++) {
			$this->store->seed('TimeEntry', sprintf('bulk-%04d', $i), ['timesheetId' => 'ts-bulk', 'date' => '2026-05-04', 'hours' => 1.0, 'origin' => 'tempo']);
		}

		$this->store->seed('TimeEntry', 'bulk-migrated', $this->migrationEntry('ts-bulk', 2100.0, '2026-12-20T10:00:00+00:00'));

		$report = $this->cleanup->run(dryRun: true);

		$this->assertSame(2, $report['shadowed'], 'The migration row past row 2000 is seen next to its worklogs.');
	}//end testReadsEveryPage()

	/**
	 * A read that fails refuses to plan rather than plan on part of the rows.
	 *
	 * @return void
	 */
	public function testFailedReadThrows(): void {
		$store = new class extends FakeObjectStore {

			/**
			 * {@inheritDoc}
			 *
			 * @return array<int, mixed>
			 */
			public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
				throw new \RuntimeException('down');
			}//end findAll()

		};
		$marker = new InternalWriteMarker();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$container = new FakeContainer(['OCA\OpenRegister\Service\ObjectService' => $store]);
		$cleanup = new MigrationEntryCleanupService(
			container: $container,
			marker: $marker,
			aggregationService: new TimesheetAggregationService(container: $container, marker: $marker, settingsService: $settings),
			settingsService: $settings,
			logger: new NullLogger()
		);

		$this->expectException(\RuntimeException::class);
		$cleanup->run(dryRun: true);
	}//end testFailedReadThrows()

	/**
	 * A row that cannot be deleted is counted as failed and logged, and the
	 * rest of the surplus is still removed.
	 *
	 * @return void
	 */
	public function testARowThatCannotBeDeletedIsCountedAndTheRestIsStillRemoved(): void {
		$store = new class extends FakeObjectStore {

			/**
			 * {@inheritDoc}
			 */
			public function deleteObject(
				\OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion $deletion,
				bool $_rbac = true,
				bool $_multitenancy = true,
				bool $_retentionSweep = false
			): bool {
				if ($deletion->uuid === 'old-run-2') {
					throw new \RuntimeException('locked');
				}

				return parent::deleteObject($deletion, $_rbac, $_multitenancy, $_retentionSweep);
			}//end deleteObject()

		};
		$marker = new InternalWriteMarker();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$container = new FakeContainer(['OCA\OpenRegister\Service\ObjectService' => $store]);
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with($this->stringContains('could not remove'), ['uuid' => 'old-run-2', 'exception' => 'locked']);
		$cleanup = new MigrationEntryCleanupService(
			container: $container,
			marker: $marker,
			aggregationService: new TimesheetAggregationService(container: $container, marker: $marker, settingsService: $settings),
			settingsService: $settings,
			logger: $logger
		);
		$store->seed('Timesheet', 'ts-legacy', ['period' => '2026-05', 'hours' => 2100.0]);
		$store->seed('TimeEntry', 'old-run-2', $this->migrationEntry('ts-legacy', 1050.0, '2026-12-21T10:00:00+00:00'));
		$store->seed('TimeEntry', 'old-run-1', $this->migrationEntry('ts-legacy', 1050.0, '2026-12-20T10:00:00+00:00'));
		$store->seed('Timesheet', 'ts-new', ['period' => '2026-06', 'hours' => 80.0]);
		$store->seed('TimeEntry', 'aaa-legacy-dup', $this->migrationEntry('ts-new', 40.0, '2026-12-01T10:00:00+00:00'));
		$store->seed('TimeEntry', (new MigrationEntryIdentity())->uuidFor('ts-new'), $this->migrationEntry('ts-new', 40.0, '2026-12-22T10:00:00+00:00'));

		$report = $cleanup->run(dryRun: false);

		$this->assertSame(1, $report['removed']);
		$this->assertSame(1, $report['failed']);
		$this->assertArrayHasKey('old-run-2', $store->state->objects['TimeEntry']);
		$this->assertArrayNotHasKey('aaa-legacy-dup', $store->state->objects['TimeEntry']);
	}//end testARowThatCannotBeDeletedIsCountedAndTheRestIsStillRemoved()

	/**
	 * A timesheet with 39 dated migration entries (the per-worklog load) and
	 * two aggregate rows loses only the two aggregates.
	 *
	 * @return void
	 */
	public function testDatedMigrationEntriesShadowOnlyTheAggregates(): void {
		$this->seedLoadedTimesheet('ts-loaded', 39);
		$this->store->seed('TimeEntry', 'agg-run-1', $this->migrationEntry('ts-loaded', 39.0, '2026-12-20T10:00:00+00:00'));
		$this->store->seed('TimeEntry', 'agg-run-2', $this->migrationEntry('ts-loaded', 39.0, '2026-12-21T10:00:00+00:00'));

		$report = $this->cleanup->run(dryRun: false);

		$this->assertSame(47, $report['migrationEntries']);
		$this->assertSame(39, $report['notAggregate'], 'The 39 dated load rows are not aggregates.');
		$this->assertSame(3, $report['shadowed'], 'tempo-migrated plus the two aggregates of ts-loaded.');
		$entries = $this->store->state->objects['TimeEntry'];
		$this->assertArrayNotHasKey('agg-run-1', $entries);
		$this->assertArrayNotHasKey('agg-run-2', $entries);
		for ($i = 0; $i < 39; $i++) {
			$this->assertArrayHasKey(sprintf('load-ts-loaded-%02d', $i), $entries, 'A dated entry is never removed.');
		}
	}//end testDatedMigrationEntriesShadowOnlyTheAggregates()

	/**
	 * Undated migration rows that do not have the repair's aggregate shape
	 * (a description, or a span that is not their hours) are left alone, even
	 * as the second migration row on a timesheet.
	 *
	 * @return void
	 */
	public function testRowsOutsideTheAggregateShapeAreLeftAlone(): void {
		$described = $this->migrationEntry('ts-single', 2.0, '2026-12-01T10:00:00+00:00');
		$described['description'] = 'Imported booking';
		$this->store->seed('TimeEntry', 'described', $described);
		$this->store->seed('TimeEntry', 'no-span', ['timesheetId' => 'ts-single', 'hours' => 3.0, 'origin' => MigrationEntryIdentity::ORIGIN]);

		$report = $this->cleanup->run(dryRun: false);

		$this->assertSame(2, $report['notAggregate']);
		$this->assertSame(['described', 'no-span'], $report['samples']['notAggregate']);
		$entries = $this->store->state->objects['TimeEntry'];
		$this->assertArrayHasKey('described', $entries);
		$this->assertArrayHasKey('no-span', $entries);
		$this->assertArrayHasKey('single', $entries);
	}//end testRowsOutsideTheAggregateShapeAreLeftAlone()

	/**
	 * A span within the 18 seconds of rounding is still an aggregate; one a minute off is not.
	 *
	 * @return void
	 */
	public function testSpanToleranceIsEighteenSeconds(): void {
		$near = $this->migrationEntry('ts-span', 1.0, '2026-12-01T10:00:00+00:00');
		$near['endedAt'] = gmdate('Y-m-d\TH:i:s\Z', (gmmktime(0, 0, 0, 5, 1, 2026) + 3610));
		$off = $this->migrationEntry('ts-span', 1.0, '2026-12-02T10:00:00+00:00');
		$off['endedAt'] = gmdate('Y-m-d\TH:i:s\Z', (gmmktime(0, 0, 0, 5, 1, 2026) + 3660));
		$this->store->seed('TimeEntry', 'near', $near);
		$this->store->seed('TimeEntry', 'off', $off);

		$report = $this->cleanup->run(dryRun: true);

		$this->assertSame(['off'], $report['samples']['notAggregate']);
	}//end testSpanToleranceIsEighteenSeconds()

	/**
	 * A timesheet with only aggregate rows keeps exactly one of them.
	 *
	 * @return void
	 */
	public function testAggregatesWithoutDatedEntriesKeepOne(): void {
		$this->store->seed('TimeEntry', 'agg-a', $this->migrationEntry('ts-only-agg', 8.0, '2026-12-20T10:00:00+00:00'));
		$this->store->seed('TimeEntry', 'agg-b', $this->migrationEntry('ts-only-agg', 8.0, '2026-12-21T10:00:00+00:00'));

		$this->cleanup->run(dryRun: false);

		$entries = $this->store->state->objects['TimeEntry'];
		$this->assertArrayHasKey('agg-a', $entries, 'The oldest aggregate stays.');
		$this->assertArrayNotHasKey('agg-b', $entries);
	}//end testAggregatesWithoutDatedEntriesKeepOne()

	/**
	 * Should the shape rule ever let a dated row through, the plan is refused
	 * before anything is written, on a dry run and on apply.
	 *
	 * @return void
	 */
	public function testPlanRemovingADatedEntryIsRefused(): void {
		$this->seedLoadedTimesheet('ts-loaded', 2);
		$marker = new InternalWriteMarker();
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$container = new FakeContainer(['OCA\OpenRegister\Service\ObjectService' => $this->store]);
		$careless = new class(container: $container, marker: $marker, aggregationService: new TimesheetAggregationService(container: $container, marker: $marker, settingsService: $settings), settingsService: $settings, logger: new NullLogger()) extends MigrationEntryCleanupService {

			/**
			 * A faulty shape rule that takes every migration row.
			 *
			 * @param string $timesheetId The timesheet uuid.
			 * @param array<string, mixed> $row The row.
			 *
			 * @return bool Always true.
			 */
			protected function isAggregate(string $timesheetId, array $row): bool {
				return true;
			}//end isAggregate()

		};
		$before = $this->store->state->objects;

		try {
			$careless->run(dryRun: false);
			$this->fail('A plan that removes a dated entry must be refused.');
		} catch (\RuntimeException $e) {
			$this->assertStringContainsString('dated', $e->getMessage());
		}

		$this->assertSame($before, $this->store->state->objects, 'Nothing is written when the plan is refused.');
	}//end testPlanRemovingADatedEntryIsRefused()

	/**
	 * Seed a timesheet with dated per-worklog migration entries, the shape of
	 * the one-off Python load.
	 *
	 * @param string $timesheetId The timesheet uuid.
	 * @param int $count The number of dated entries.
	 *
	 * @return void
	 */
	private function seedLoadedTimesheet(string $timesheetId, int $count): void {
		$this->store->seed('Timesheet', $timesheetId, ['period' => '2026-05', 'hours' => (float)$count]);
		for ($i = 0; $i < $count; $i++) {
			$this->store->seed(
				'TimeEntry',
				sprintf('load-%s-%02d', $timesheetId, $i),
				[
					'timesheetId' => $timesheetId,
					'date' => sprintf('2026-05-%02d', (($i % 28) + 1)),
					'hours' => 1.0,
					'description' => 'Worklog ' . $i,
					'origin' => MigrationEntryIdentity::ORIGIN,
				]
			);
		}
	}//end seedLoadedTimesheet()

	/**
	 * An aggregate row in the shape the repair step wrote: undated, no
	 * description, no break, one block of the hours from the period start.
	 *
	 * @param string $timesheetId The parent timesheet.
	 * @param float $hours The aggregate hours.
	 * @param string $created The creation stamp.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function migrationEntry(string $timesheetId, float $hours, string $created): array {
		$startedAt = gmmktime(0, 0, 0, 5, 1, 2026);

		return [
			'timesheetId' => $timesheetId,
			'startedAt' => gmdate('Y-m-d\TH:i:s\Z', $startedAt),
			'endedAt' => gmdate('Y-m-d\TH:i:s\Z', ($startedAt + (int)round($hours * 3600))),
			'breakMinutes' => 0,
			'hours' => $hours,
			'description' => '',
			'origin' => MigrationEntryIdentity::ORIGIN,
			'@self' => ['created' => $created],
		];
	}//end migrationEntry()

}//end class
