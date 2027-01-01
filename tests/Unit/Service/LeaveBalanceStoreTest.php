<?php

/**
 * Unit tests for LeaveBalanceStore.
 *
 * Pins what the leave balance projection reads and writes: every row of one
 * schema (empty and logged when it cannot be read), and recomputed figures
 * written only onto the balances they changed, with a failed write logged and
 * not counted.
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
 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveBalanceStore;
use OCA\Humaniq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for LeaveBalanceStore.
 */
class LeaveBalanceStoreTest extends TestCase {

	/**
	 * A fake ObjectService answering rows per schema and recording or refusing saves.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows        Rows by schema.
	 * @param bool                                            $failsSaves Whether saveObject throws.
	 *
	 * @return object
	 */
	private function fakeObjectService(array $rows, bool $failsSaves = false): object {
		return new class($rows, $failsSaves) {
			/**
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @var array<int, array{uuid: string|null, schema: string, object: array<string, mixed>}>
			 */
			public array $saved = [];

			/**
			 * @param array<string, array<int, array<string, mixed>>> $rows       Rows by schema.
			 * @param bool                                            $failsSaves Whether saveObject throws.
			 */
			public function __construct(private array $rows, private bool $failsSaves) {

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
			 * @param array<string, mixed> $options Query options.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function findAll(array $options = []): array {
				return ($this->rows[$this->schema] ?? []);
			}//end findAll()

			/**
			 * @param array<string, mixed> $object       The object.
			 * @param ObjectSaveOptions    $options      The save options.
			 * @param bool                 $_rbac        Unused.
			 * @param bool                 $_multitenancy Unused.
			 *
			 * @return array<string, mixed>
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				if ($this->failsSaves === true) {
					throw new RuntimeException('store down');
				}

				$this->saved[] = ['uuid' => $options->uuid, 'schema' => $options->target->schema, 'object' => $object];

				return $object;
			}//end saveObject()
		};
	}//end fakeObjectService()

	/**
	 * Build a store over a fake ObjectService.
	 *
	 * @param object               $fake      The fake ObjectService.
	 * @param LoggerInterface|null $logger    The logger, a bare mock when null.
	 * @param bool                 $available Whether OpenRegister is installed.
	 *
	 * @return LeaveBalanceStore
	 */
	private function store(object $fake, ?LoggerInterface $logger = null, bool $available = true): LeaveBalanceStore {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($fake);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$settings->method('isOpenRegisterAvailable')->willReturn($available);

		return new LeaveBalanceStore($settings, $container, ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end store()

	/**
	 * Every row of the asked schema comes back, and no other schema's.
	 *
	 * @return void
	 */
	public function testLoadAllAnswersTheRowsOfTheAskedSchema(): void {
		$fake = $this->fakeObjectService(['LeaveType' => [['id' => 't1']], 'LeaveBalance' => [['id' => 'b1'], ['id' => 'b2']]]);

		$rows = $this->store($fake)->loadAll('LeaveBalance');

		$this->assertSame(['b1', 'b2'], array_column($rows, 'id'));
	}//end testLoadAllAnswersTheRowsOfTheAskedSchema()

	/**
	 * Without OpenRegister the rows are empty and the reason is logged.
	 *
	 * @return void
	 */
	public function testLoadAllIsEmptyAndLoggedWhenOpenRegisterIsAbsent(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not load LeaveBalance'));

		$rows = $this->store($this->fakeObjectService([]), $logger, false)->loadAll('LeaveBalance');

		$this->assertSame([], $rows);
	}//end testLoadAllIsEmptyAndLoggedWhenOpenRegisterIsAbsent()

	/**
	 * Only a balance whose figures changed is written, carrying its other fields and its id.
	 *
	 * @return void
	 */
	public function testWriteAllocationsWritesOnlyTheBalancesThatChanged(): void {
		$fake = $this->fakeObjectService([]);
		$changed = ['id' => 'b1', 'employeeId' => 'e1', 'usedHours' => 0.0, '@self' => ['id' => 'b1']];
		$same = ['id' => 'b2', 'employeeId' => 'e1', 'usedHours' => 8.0];

		$written = $this->store($fake)->writeAllocations(
			[$changed, $same],
			['b1' => ['usedHours' => 16.0], 'b2' => ['usedHours' => 8.0]]
		);

		$this->assertSame(1, $written);
		$this->assertCount(1, $fake->saved);
		$this->assertSame('b1', $fake->saved[0]['uuid']);
		$this->assertSame('LeaveBalance', $fake->saved[0]['schema']);
		$this->assertSame(['id' => 'b1', 'employeeId' => 'e1', 'usedHours' => 16.0], $fake->saved[0]['object']);
	}//end testWriteAllocationsWritesOnlyTheBalancesThatChanged()

	/**
	 * A balance without an allocation is left alone.
	 *
	 * @return void
	 */
	public function testWriteAllocationsSkipsABalanceWithoutAnAllocation(): void {
		$fake = $this->fakeObjectService([]);

		$written = $this->store($fake)->writeAllocations([['id' => 'b1', 'usedHours' => 0.0]], []);

		$this->assertSame(0, $written);
		$this->assertSame([], $fake->saved);
	}//end testWriteAllocationsSkipsABalanceWithoutAnAllocation()

	/**
	 * A failed write is logged with the balance id and not counted.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsLoggedAndNotCounted(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('LeaveBalance b1'));

		$written = $this->store($this->fakeObjectService([], true), $logger)->writeAllocations(
			[['id' => 'b1', 'usedHours' => 0.0]],
			['b1' => ['usedHours' => 4.0]]
		);

		$this->assertSame(0, $written);
	}//end testAFailedWriteIsLoggedAndNotCounted()
}//end class
