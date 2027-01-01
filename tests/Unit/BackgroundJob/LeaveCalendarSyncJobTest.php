<?php

/**
 * Leave Calendar Sync Job Test
 *
 * The queued job runs the leave calendar sync once.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\BackgroundJob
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

namespace OCA\Humaniq\Tests\Unit\BackgroundJob;

use OCA\Humaniq\BackgroundJob\LeaveCalendarSyncJob;
use OCA\Humaniq\Kernel\Contracts\LeaveCalendarServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The queued sync runs the calendar service without a date bound.
 */
#[CoversClass(\OCA\Humaniq\BackgroundJob\LeaveCalendarSyncJob::class)]
class LeaveCalendarSyncJobTest extends TestCase {

	/**
	 * The job runs the whole sync exactly once.
	 *
	 * @return void
	 */
	public function testTheQueuedJobRunsTheSyncOnce(): void {
		$calendar = $this->createMock(LeaveCalendarServiceInterface::class);
		$calendar->expects($this->once())->method('sync')->with(null)->willReturn([]);

		$job = new LeaveCalendarSyncJob($calendar, $this->createMock(ITimeFactory::class));
		$run = new \ReflectionMethod($job, 'run');
		$run->invoke($job, null);
	}//end testTheQueuedJobRunsTheSyncOnce()

}//end class
