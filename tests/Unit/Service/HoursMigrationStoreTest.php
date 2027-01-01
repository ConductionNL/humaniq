<?php

/**
 * Unit tests for HoursMigrationStore.
 *
 * Pins what the hours-process migration reads and writes through
 * OpenRegister: every row of a schema page by page (and where it stops when a
 * page cannot be read), the identity caches written onto a timesheet without
 * its read-model envelope, and the one deterministic `origin: "migration"`
 * time entry a legacy timesheet gets.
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
 * @spec openspec/changes/humaniq-hours-process-redesign/specs/time-entry-capture/spec.md#Requirement:-A-time-entry's-parent-timesheet-aggregates-its-entries-(REQ-TEC-004)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\HoursMigrationStore;
use OCA\Humaniq\Service\InternalWriteMarker;
use OCA\Humaniq\Service\MigrationEntryIdentity;
use OCA\Humaniq\Service\SettingsService;
use OCA\Humaniq\Tests\Unit\Support\FakeContainer;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for HoursMigrationStore.
 */
class HoursMigrationStoreTest extends TestCase {

	/**
	 * A fake ObjectService answering rows page by page and recording saves.
	 *
	 * @param array<int, array<string, mixed>> $rows        Every row of any schema asked for.
	 * @param int|null                         $failsAtPage The 0-based page whose read throws, or null.
	 *
	 * @return object
	 */
	private function fakeObjectService(array $rows = [], ?int $failsAtPage = null): object {
		return new class($rows, $failsAtPage) {
			/**
			 * @var string
			 */
			public string $schema = '';

			/**
			 * Every save, shared by reference so the clone the store works on records here too.
			 *
			 * @var \ArrayObject<int, array{uuid: string|null, schema: string, object: array<string, mixed>}>
			 */
			public \ArrayObject $saved;

			/**
			 * @param array<int, array<string, mixed>> $rows        Every row.
			 * @param int|null                         $failsAtPage The page that throws.
			 */
			public function __construct(private array $rows, private ?int $failsAtPage) {
				$this->saved = new \ArrayObject();
			}//end __construct()

			/**
			 * @param string $register The register slug.
			 *
			 * @return self
			 */
			public function setRegister(string $register): self {
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema The schema slug.
			 *
			 * @return self
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * @param array<string, mixed> $options Query options (limit, offset).
			 * @param bool                 $rbac    Unused.
			 * @param bool                 $tenancy Unused.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $options = [], bool $rbac = true, bool $tenancy = true): array {
				$page = intdiv((int)$options['offset'], (int)$options['limit']);
				if ($this->failsAtPage === $page) {
					throw new RuntimeException('page unreadable');
				}

				return array_slice($this->rows, (int)$options['offset'], (int)$options['limit']);
			}//end findAll()

			/**
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       The save options.
			 * @param bool                 $_rbac         Unused.
			 * @param bool                 $_multitenancy Unused.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				$this->saved->append(['uuid' => $options->uuid, 'schema' => $options->target->schema, 'object' => $object]);
				return $object;
			}//end saveObject()

		};
	}//end fakeObjectService()

	/**
	 * Build a store over a fake ObjectService.
	 *
	 * @param object $fake The fake ObjectService.
	 *
	 * @return HoursMigrationStore
	 */
	private function store(object $fake): HoursMigrationStore {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');

		return new HoursMigrationStore(
			new FakeContainer(['OCA\OpenRegister\Service\ObjectService' => $fake]),
			new InternalWriteMarker(),
			$settings,
			$this->createMock(LoggerInterface::class)
		);
	}//end store()

	/**
	 * Rows beyond one page of 2000 are all read.
	 *
	 * @return void
	 */
	public function testLoadAllReadsEveryPage(): void {
		$rows = array_map(static fn (int $n): array => ['id' => 'r' . $n], range(1, 2500));
		$complete = false;

		$loaded = $this->store($this->fakeObjectService($rows))->loadAll('Timesheet', $complete);

		$this->assertCount(2500, $loaded);
		$this->assertTrue($complete);
	}//end testLoadAllReadsEveryPage()

	/**
	 * A page that cannot be read ends the load, keeps what was read and says it is incomplete.
	 *
	 * @return void
	 */
	public function testAnUnreadablePageEndsTheLoadAsIncomplete(): void {
		$rows = array_map(static fn (int $n): array => ['id' => 'r' . $n], range(1, 2500));
		$complete = true;

		$loaded = $this->store($this->fakeObjectService($rows, 1))->loadAll('TimeEntry', $complete);

		$this->assertCount(2000, $loaded);
		$this->assertFalse($complete);
	}//end testAnUnreadablePageEndsTheLoadAsIncomplete()

	/**
	 * The timesheet is written under its own id with the caches merged in and no read-model envelope.
	 *
	 * @return void
	 */
	public function testSaveTimesheetMergesTheCachesAndDropsTheEnvelope(): void {
		$fake = $this->fakeObjectService();
		$timesheet = ['@self' => ['id' => 'ts-1'], 'hours' => 8.0, 'userId' => null];

		$this->store($fake)->saveTimesheet($timesheet, ['userId' => 'u1', 'administrationId' => 'a1']);

		$this->assertCount(1, $fake->saved);
		$this->assertSame('ts-1', $fake->saved[0]['uuid']);
		$this->assertSame('Timesheet', $fake->saved[0]['schema']);
		$this->assertSame(['hours' => 8.0, 'userId' => 'u1', 'administrationId' => 'a1'], $fake->saved[0]['object']);
	}//end testSaveTimesheetMergesTheCachesAndDropsTheEnvelope()

	/**
	 * The migration entry is saved under the deterministic uuid and carries the timesheet's hours and employee.
	 *
	 * @return void
	 */
	public function testSaveMigrationEntryUsesTheDeterministicUuid(): void {
		$fake = $this->fakeObjectService();
		$startedAt = (int)gmmktime(0, 0, 0, 6, 1, 2026);
		$timesheet = ['hours' => 7.5, 'description' => 'Legacy', 'employeeId' => ' emp-1 ', 'billable' => true, 'projectId' => ' '];

		$store = $this->store($fake);
		$store->saveMigrationEntry($store->entryOf('ts-1', $timesheet, $startedAt));

		$this->assertSame('TimeEntry', $fake->saved[0]['schema']);
		$this->assertSame((new MigrationEntryIdentity())->uuidFor('ts-1'), $fake->saved[0]['uuid']);
		$entry = $fake->saved[0]['object'];
		$this->assertSame('migration', $entry['origin']);
		$this->assertSame('ts-1', $entry['timesheetId']);
		$this->assertSame('2026-06-01T00:00:00Z', $entry['startedAt']);
		$this->assertSame('2026-06-01T07:30:00Z', $entry['endedAt']);
		$this->assertSame(7.5, $entry['hours']);
		$this->assertSame('emp-1', $entry['employeeId']);
		$this->assertTrue($entry['billable']);
		$this->assertNull($entry['projectId']);
	}//end testSaveMigrationEntryUsesTheDeterministicUuid()

	/**
	 * A timesheet without an employee link writes no employeeId key at all.
	 *
	 * @return void
	 */
	public function testAMissingEmployeeWritesNoEmployeeKey(): void {
		$fake = $this->fakeObjectService();

		$store = $this->store($fake);
		$store->saveMigrationEntry($store->entryOf('ts-2', ['hours' => 1.0, 'employeeId' => ''], 0));

		$this->assertArrayNotHasKey('employeeId', $fake->saved[0]['object']);
	}//end testAMissingEmployeeWritesNoEmployeeKey()
}//end class
