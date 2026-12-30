<?php

/**
 * Tests for RosterAssignmentProjectionListener.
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
 * @spec openspec/specs/rostering/spec.md#REQ-ROST-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use OCA\Humaniq\Listener\RosterAssignmentProjectionListener;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A roster assignment takes its planned times from its shift when it is written.
 */
#[CoversClass(\OCA\Humaniq\Listener\RosterAssignmentProjectionListener::class)]
#[UsesClass(\OCA\Humaniq\Service\RosterAssignmentProjectionService::class)]
class RosterAssignmentProjectionListenerTest extends TestCase {

	/**
	 * Shifts and employees the store answers, by id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $rows = [
		'early' => ['startTime' => '07:00', 'endTime' => '15:30', 'breakMinutes' => 30],
		'night' => ['startTime' => '22:00', 'endTime' => '06:00', 'breakMinutes' => 45],
		'emp-1' => ['nextcloudUserId' => 'sanne'],
		'untimed' => ['breakMinutes' => 30],
		'emp-2' => ['nextcloudUserId' => ''],
	];

	/**
	 * A new assignment carries the shift's times on its date and the employee's account.
	 *
	 * @return void
	 */
	public function testANewAssignmentProjectsTheShiftOntoItsDate(): void {
		$event = new ObjectCreatingEvent($this->entity(['shiftId' => 'early', 'employeeId' => 'emp-1', 'date' => '2026-07-13']));

		$this->listener()->handle($event);

		$this->assertSame(
			['plannedStart' => '2026-07-13T07:00:00', 'plannedEnd' => '2026-07-13T15:30:00', 'plannedBreakMinutes' => 30.0, 'userId' => 'sanne'],
			$event->getModifiedData()
		);
	}//end testANewAssignmentProjectsTheShiftOntoItsDate()

	/**
	 * A night shift ends on the following day.
	 *
	 * @return void
	 */
	public function testANightShiftEndsTheNextDay(): void {
		$event = new ObjectCreatingEvent($this->entity(['shiftId' => 'night', 'employeeId' => 'emp-1', 'date' => '2026-07-13']));

		$this->listener()->handle($event);

		$this->assertSame('2026-07-13T22:00:00', $event->getModifiedData()['plannedStart']);
		$this->assertSame('2026-07-14T06:00:00', $event->getModifiedData()['plannedEnd']);
	}//end testANightShiftEndsTheNextDay()

	/**
	 * An update that leaves date and shift alone keeps the stored projection,
	 * even when the shift itself was edited since.
	 *
	 * @return void
	 */
	public function testAnUnrelatedUpdateKeepsTheStoredPlan(): void {
		$stored = ['shiftId' => 'early', 'employeeId' => 'emp-1', 'userId' => 'sanne', 'date' => '2026-07-13', 'plannedStart' => '2026-07-13T06:00:00', 'plannedEnd' => '2026-07-13T14:00:00', 'plannedBreakMinutes' => 15];
		$event = new ObjectUpdatingEvent($this->entity(['note' => 'x'] + $stored), $this->entity($stored));

		$this->listener()->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAnUnrelatedUpdateKeepsTheStoredPlan()

	/**
	 * Moving the assignment to another date projects it again.
	 *
	 * @return void
	 */
	public function testAMovedAssignmentIsProjectedAgain(): void {
		$stored = ['shiftId' => 'early', 'employeeId' => 'emp-1', 'userId' => 'sanne', 'date' => '2026-07-13', 'plannedStart' => '2026-07-13T07:00:00', 'plannedEnd' => '2026-07-13T15:30:00', 'plannedBreakMinutes' => 30];
		$event = new ObjectUpdatingEvent($this->entity(['date' => '2026-07-15'] + $stored), $this->entity($stored));

		$this->listener()->handle($event);

		$this->assertSame(['plannedStart' => '2026-07-15T07:00:00', 'plannedEnd' => '2026-07-15T15:30:00'], $event->getModifiedData());
	}//end testAMovedAssignmentIsProjectedAgain()

	/**
	 * An unreadable shift projects nothing.
	 *
	 * @return void
	 */
	public function testAnUnreadableShiftProjectsNothing(): void {
		$event = new ObjectCreatingEvent($this->entity(['shiftId' => 'gone', 'date' => '2026-07-13']));

		$this->listener()->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAnUnreadableShiftProjectsNothing()

	/**
	 * A RosterAssignment entity.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntity
	 */
	public function testAnotherEventIsIgnored(): void {
		$records = $this->createMock(RecordStoreInterface::class);
		$records->expects($this->never())->method('findObjectData');

		(new RosterAssignmentProjectionListener($records, new NullLogger()))->handle(new \OCP\EventDispatcher\Event());
	}//end testAnotherEventIsIgnored()

	public function testAnAssignmentWithoutADateProjectsNothing(): void {
		$event = new ObjectCreatingEvent($this->entity(['shiftId' => 'early']));

		$this->listener()->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAnAssignmentWithoutADateProjectsNothing()

	public function testAShiftThatFailsToLoadIsLoggedAndProjectsNothing(): void {
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('humaniq: the shift of a roster assignment could not be read', ['exception' => 'store down']);
		$event = new ObjectCreatingEvent($this->entity(['shiftId' => 'broken', 'date' => '2026-07-13']));

		$this->listener($logger)->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAShiftThatFailsToLoadIsLoggedAndProjectsNothing()

	public function testAShiftWithoutTimesProjectsNothing(): void {
		$event = new ObjectCreatingEvent($this->entity(['shiftId' => 'untimed', 'date' => '2026-07-13']));

		$this->listener()->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAShiftWithoutTimesProjectsNothing()

	public function testAnEmployeeThatFailsToLoadIsLoggedAndStampsNoUser(): void {
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('humaniq: the employee of a roster assignment could not be read', ['exception' => 'store down']);
		$event = new ObjectCreatingEvent($this->entity(['employeeId' => 'broken']));

		$this->listener($logger)->handle($event);

		$this->assertSame([], $event->getModifiedData());
	}//end testAnEmployeeThatFailsToLoadIsLoggedAndStampsNoUser()

	public function testAnEmployeeWithoutAnAccountStampsNoUser(): void {
		$event = new ObjectCreatingEvent($this->entity(['shiftId' => 'early', 'employeeId' => 'emp-2', 'date' => '2026-07-13']));

		$this->listener()->handle($event);

		$this->assertArrayNotHasKey('userId', $event->getModifiedData());
		$this->assertSame('2026-07-13T07:00:00', $event->getModifiedData()['plannedStart']);
	}//end testAnEmployeeWithoutAnAccountStampsNoUser()

	private function entity(array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid('assignment-1');
		$entity->setSchema('RosterAssignment');
		$entity->setObject($data);
		return $entity;
	}//end entity()

	/**
	 * The listener over an in-memory store.
	 *
	 * @return RosterAssignmentProjectionListener
	 */
	private function listener(?\Psr\Log\LoggerInterface $logger=null): RosterAssignmentProjectionListener {
		$records = $this->createMock(RecordStoreInterface::class);
		$records->method('findObjectData')->willReturnCallback(function (string $id): ?array {
			if ($id === 'broken') {
				throw new \RuntimeException('store down');
			}

			return ($this->rows[$id] ?? null);
		});

		return new RosterAssignmentProjectionListener($records, ($logger ?? new NullLogger()));
	}//end listener()
}//end class
