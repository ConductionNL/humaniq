<?php

/**
 * LeaveCalendarRun: the state of one leave-to-calendar sync run.
 *
 * @category Tests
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
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CalendarTarget;
use OCA\Humaniq\Service\LeaveCalendarRun;
use PHPUnit\Framework\TestCase;

/**
 * A run keeps its target and lookups and collects outcomes in order.
 */
class LeaveCalendarRunTest extends TestCase {

	/**
	 * The outcomes come back in the order they were recorded.
	 *
	 * @return void
	 */
	public function testRecordsOutcomesInOrder(): void {
		$target = new CalendarTarget(backend: null, calendarId: 7, principal: 'principals/users/hr', calendarUri: 'leave');
		$run = new LeaveCalendarRun(target: $target, employeesById: ['e-1' => ['name' => 'Sanne']], from: '2026-01-01');

		self::assertSame([], $run->results());

		$run->record(['leaveId' => 'l-1', 'status' => 'created']);
		$run->record(['leaveId' => 'l-2', 'status' => 'skipped']);

		self::assertSame([['leaveId' => 'l-1', 'status' => 'created'], ['leaveId' => 'l-2', 'status' => 'skipped']], $run->results());
		self::assertSame($target, $run->target);
		self::assertSame('Sanne', $run->employeesById['e-1']['name']);
		self::assertSame('2026-01-01', $run->from);
	}//end testRecordsOutcomesInOrder()
}//end class
