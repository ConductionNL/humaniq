<?php

/**
 * TimeEntryPlacement unit tests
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
 * @spec openspec/changes/time-entry-follows-employee-and-month/specs/time-entry-capture/spec.md#Requirement:-A-time-entry-SHALL-follow-its-employee-and-month-to-the-right-timesheet-(REQ-TEC-020)
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Listener;

use DateTimeZone;
use OCA\Humaniq\Listener\TimeEntryPlacement;
use OCA\Humaniq\Listener\TimeEntrySlot;
use OCA\Humaniq\Listener\TimeEntryWrite;
use OCA\Humaniq\Service\RecordStoreInterface;
use PHPUnit\Framework\TestCase;

/**
 * The day and the timesheet a TimeEntry write belongs to.
 */
class TimeEntryPlacementTest extends TestCase {

	/**
	 * A placement over a store holding the given timesheets.
	 *
	 * @param array<string, array<string, mixed>> $timesheets Timesheet data by uuid.
	 *
	 * @return TimeEntryPlacement
	 */
	private function placement(array $timesheets): TimeEntryPlacement {
		$store = $this->createMock(RecordStoreInterface::class);
		$store->method('findObjectData')->willReturnCallback(static fn (string $uuid): ?array => ($timesheets[$uuid] ?? null));

		return new TimeEntryPlacement(store: $store);
	}//end placement()

	/**
	 * A named other parent is a move; a carried-over stored parent is kept
	 * only while it fits the employee and month.
	 *
	 * @return void
	 */
	public function testTheParentForAWrite(): void {
		$placement = $this->placement(timesheets: ['ts-a' => ['employeeId' => 'employee-a', 'period' => '2026-05']]);

		$this->assertSame('ts-b', $placement->parentFor(slot: new TimeEntrySlot(employeeId: 'employee-a', period: '2026-05', storedParentId: 'ts-a'), named: 'ts-b'));
		$this->assertSame('ts-a', $placement->parentFor(slot: new TimeEntrySlot(employeeId: 'employee-a', period: '2026-05', storedParentId: 'ts-a'), named: 'ts-a'));
		$this->assertSame('ts-a', $placement->parentFor(slot: new TimeEntrySlot(employeeId: 'employee-a', period: '2026-05', storedParentId: 'ts-a'), named: ''));
		$this->assertSame('', $placement->parentFor(slot: new TimeEntrySlot(employeeId: 'employee-b', period: '2026-05', storedParentId: 'ts-a'), named: 'ts-a'));
		$this->assertSame('', $placement->parentFor(slot: new TimeEntrySlot(employeeId: 'employee-a', period: '2026-06', storedParentId: 'ts-a'), named: ''));
		$this->assertSame('', $placement->parentFor(slot: new TimeEntrySlot(employeeId: 'employee-a', period: '2026-05', storedParentId: ''), named: ''));
	}//end testTheParentForAWrite()

	/**
	 * A clocked start is read in the instance time zone.
	 *
	 * @return void
	 */
	public function testAClockedStartIsReadInTheInstanceZone(): void {
		$write = new TimeEntryWrite();
		$write->incoming = ['startedAt' => '2026-11-30T23:30:00Z', 'endedAt' => '2026-12-01T07:30:00Z'];
		$write->startedAt = (int)strtotime('2026-11-30T23:30:00Z');

		$placement = $this->placement(timesheets: []);
		$this->assertSame('2026-12-01', $placement->day(write: $write, timeZone: new DateTimeZone('Europe/Amsterdam')));
		$this->assertSame('2026-11-30', $placement->day(write: $write, timeZone: new DateTimeZone('UTC')));
	}//end testAClockedStartIsReadInTheInstanceZone()

	/**
	 * A booking without start and end keeps its date in any zone.
	 *
	 * @return void
	 */
	public function testADayBookingKeepsItsDate(): void {
		$write = new TimeEntryWrite();
		$write->stored = ['date' => '2026-12-01'];
		$write->startedAt = (int)strtotime('2026-12-01');

		$placement = $this->placement(timesheets: []);
		$this->assertSame('2026-12-01', $placement->day(write: $write, timeZone: new DateTimeZone('America/New_York')));
		$this->assertSame('2026-12-01', $placement->day(write: $write, timeZone: new DateTimeZone('Pacific/Kiritimati')));
	}//end testADayBookingKeepsItsDate()

	/**
	 * A parent fits only its own employee and month; an unreadable parent or
	 * one without those fields is kept.
	 *
	 * @return void
	 */
	public function testAParentFitsItsEmployeeAndMonth(): void {
		$placement = $this->placement(timesheets: []);
		$parent = ['employeeId' => 'employee-a', 'period' => '2026-05'];

		$this->assertTrue($placement->fits(parent: $parent, slot: new TimeEntrySlot(employeeId: 'employee-a', period: '2026-05')));
		$this->assertFalse($placement->fits(parent: $parent, slot: new TimeEntrySlot(employeeId: 'employee-b', period: '2026-05')));
		$this->assertFalse($placement->fits(parent: $parent, slot: new TimeEntrySlot(employeeId: 'employee-a', period: '2026-06')));
		$this->assertTrue($placement->fits(parent: null, slot: new TimeEntrySlot(employeeId: 'employee-b', period: '2026-06')));
		$this->assertTrue($placement->fits(parent: ['status' => 'draft'], slot: new TimeEntrySlot(employeeId: 'employee-b', period: '2026-06')));
	}//end testAParentFitsItsEmployeeAndMonth()

}//end class
