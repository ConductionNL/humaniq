<?php

/**
 * Unit tests for LeaveDayCosts.
 *
 * The days of a request inside the balance year, and none when its dates are
 * not plain days.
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
 * @spec openspec/specs/leave-hours-from-pattern/spec.md#REQ-LHP-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveDayCosts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Days of a request.
 */
#[CoversClass(\OCA\Humaniq\Service\LeaveDayCosts::class)]
#[UsesClass(\OCA\Humaniq\Service\EmployeeWorkingTime::class)]
#[UsesClass(\OCA\Humaniq\Service\WorkingDay::class)]
#[UsesClass(\OCA\Humaniq\Service\WorkingHoursService::class)]
#[UsesClass(\OCA\Humaniq\Service\WorkingTimeSources::class)]
class LeaveDayCostsTest extends TestCase {

	/**
	 * Two weekdays on the contract average cost two fifths of the week; the
	 * same request with a timestamp or a missing end date costs no day.
	 *
	 * @return void
	 */
	public function testOnlyPlainDayDatesAreCosted(): void {
		$costs = new LeaveDayCosts();

		$plain = $costs->cost(['employeeId' => 'emp-1', 'startDate' => '2026-03-02', 'endDate' => '2026-03-03'], 40.0, 2026, []);
		$this->assertSame(16.0, $plain['hours']);
		$this->assertSame(['2026-03-02', '2026-03-03'], array_column($plain['days'], 'date'));

		foreach ([['2026-03-02T00:00:00', '2026-03-03'], ['2026-03-02', '']] as [$start, $end]) {
			$unusable = $costs->cost(['employeeId' => 'emp-1', 'startDate' => $start, 'endDate' => $end], 40.0, 2026, []);
			$this->assertSame(0.0, $unusable['hours']);
			$this->assertSame([], $unusable['days']);
		}
	}//end testOnlyPlainDayDatesAreCosted()
}//end class
