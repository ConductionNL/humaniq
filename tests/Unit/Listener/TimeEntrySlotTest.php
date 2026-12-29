<?php

/**
 * TimeEntrySlot unit tests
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

use OCA\Humaniq\Listener\TimeEntrySlot;
use PHPUnit\Framework\TestCase;

/**
 * The slot carries the employee, the month and the stored parent as given.
 */
class TimeEntrySlotTest extends TestCase {

	/**
	 * The three values are kept, and the stored parent defaults to none.
	 *
	 * @return void
	 */
	public function testSlotKeepsItsValuesAndDefaultsTheStoredParentToNone(): void {
		$slot = new TimeEntrySlot(employeeId: 'employee-a', period: '2026-05', storedParentId: 'ts-a');
		$this->assertSame('employee-a', $slot->employeeId);
		$this->assertSame('2026-05', $slot->period);
		$this->assertSame('ts-a', $slot->storedParentId);

		$this->assertSame('', (new TimeEntrySlot(employeeId: 'employee-b', period: '2026-06'))->storedParentId);
	}//end testSlotKeepsItsValuesAndDefaultsTheStoredParentToNone()

}//end class
