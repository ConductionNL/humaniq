<?php

/**
 * MigrationEntryCleanupService unit tests
 *
 * The surplus rows two non-idempotent MigrateHoursProcess runs left behind:
 * a duplicated migration entry is reduced to exactly one (the deterministic
 * one when present, else the oldest), a migration entry next to per-worklog
 * entries is removed so the hours count once, other origins are never
 * touched, a dry run writes nothing, and a second apply finds nothing.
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
		$this->store->seed('TimeEntry', 'worklog-1', ['timesheetId' => 'ts-tempo', 'hours' => 4.0, 'origin' => 'tempo']);
		$this->store->seed('TimeEntry', 'worklog-2', ['timesheetId' => 'ts-tempo', 'hours' => 8.0, 'origin' => 'tempo']);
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
		$this->assertSame(2, $report['duplicates']);
		$this->assertSame(1, $report['shadowed']);
		$this->assertSame(0, $report['removed']);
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
			$this->store->seed('TimeEntry', sprintf('bulk-%04d', $i), ['timesheetId' => 'ts-bulk', 'hours' => 1.0, 'origin' => 'tempo']);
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
	 * A migration-origin entry payload.
	 *
	 * @param string $timesheetId The parent timesheet.
	 * @param float $hours The aggregate hours.
	 * @param string $created The creation stamp.
	 *
	 * @return array<string, mixed> The payload.
	 */
	private function migrationEntry(string $timesheetId, float $hours, string $created): array {
		return [
			'timesheetId' => $timesheetId,
			'hours' => $hours,
			'origin' => MigrationEntryIdentity::ORIGIN,
			'@self' => ['created' => $created],
		];
	}//end migrationEntry()

}//end class
