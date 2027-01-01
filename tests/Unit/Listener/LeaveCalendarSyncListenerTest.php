<?php

/**
 * Leave Calendar Sync Listener Test
 *
 * A saved or deleted leave request or sick leave case queues the calendar sync.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Listener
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
 * @spec openspec/specs/leave-calendar-nc/spec.md#REQ-LC-007
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\BackgroundJob\LeaveCalendarSyncJob;
use OCA\Humaniq\Listener\LeaveCalendarSyncListener;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The listener queues one calendar sync per absence change and nothing else.
 */
#[CoversClass(\OCA\Humaniq\Listener\LeaveCalendarSyncListener::class)]
class LeaveCalendarSyncListenerTest extends TestCase {

	/**
	 * The jobs queued so far.
	 *
	 * @var list<string>
	 */
	private array $queued = [];

	/**
	 * A saved or deleted leave request or sick leave case queues the sync.
	 *
	 * @return void
	 */
	public function testASavedOrDeletedAbsenceQueuesTheSync(): void {
		$listener = $this->listener();

		$listener->handle(new ObjectCreatedEvent($this->entity('LeaveRequest')));
		$listener->handle(new ObjectUpdatedEvent($this->entity('LeaveRequest'), $this->entity('LeaveRequest')));
		$listener->handle(new ObjectDeletedEvent($this->entity('LeaveRequest')));
		$listener->handle(new ObjectCreatedEvent($this->entity('SickLeaveCase')));
		$listener->handle(new ObjectUpdatedEvent($this->entity('SickLeaveCase'), $this->entity('SickLeaveCase')));

		self::assertSame(array_fill(0, 5, LeaveCalendarSyncJob::class), $this->queued);
	}//end testASavedOrDeletedAbsenceQueuesTheSync()

	/**
	 * Another schema queues nothing.
	 *
	 * @return void
	 */
	public function testAnotherSchemaQueuesNothing(): void {
		$this->listener()->handle(new ObjectCreatedEvent($this->entity('Employee')));

		self::assertSame([], $this->queued);
	}//end testAnotherSchemaQueuesNothing()

	/**
	 * A pre-save event is not a change yet: nothing is resolved or queued.
	 *
	 * @return void
	 */
	public function testAPreSaveEventQueuesNothing(): void {
		$this->listener()->handle(new ObjectCreatingEvent($this->entity('LeaveRequest')));

		self::assertSame([], $this->queued);
	}//end testAPreSaveEventQueuesNothing()

	/**
	 * A listener whose job list records what it is asked to queue.
	 *
	 * @return LeaveCalendarSyncListener
	 */
	private function listener(): LeaveCalendarSyncListener {
		$jobs = $this->createMock(IJobList::class);
		$jobs->method('add')->willReturnCallback(function (string $job): void {
			$this->queued[] = $job;
		});
		$mapper = new class() {
			public function find(string $id): object {
				return new class($id) {
					public function __construct(private string $slug) {
					}

					public function getSlug(): string {
						return $this->slug;
					}
				};
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($mapper);

		return new LeaveCalendarSyncListener(jobList: $jobs, container: $container);
	}//end listener()

	/**
	 * An object of the given schema, whose schema id is its slug.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $schema): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('obj-1');
		$entity->setSchema($schema);
		$entity->setObject([]);
		return $entity;
	}//end entity()

}//end class
