<?php

/**
 * Humaniq LeaveCalendarSyncJob
 *
 * The daily safety net for the leave calendar: runs the same sync as
 * `occ humaniq:calendar:sync`, so approved leave that the live path missed
 * still reaches the shared calendar. Without a configured calendar the sync
 * answers one `skipped-no-calendar` row and the job writes nothing.
 *
 * @category BackgroundJob
 * @package  OCA\Humaniq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-a-daily-job-re-syncs-the-leave-calendar
 */

declare(strict_types=1);

namespace OCA\Humaniq\BackgroundJob;

use OCA\Humaniq\Kernel\Contracts\LeaveCalendarServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Re-syncs the leave calendar once a day.
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-a-daily-job-re-syncs-the-leave-calendar
 */
class LeaveCalendarSyncJob extends TimedJob {

	private const INTERVAL_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory                  $time     The clock.
	 * @param LeaveCalendarServiceInterface $calendar The sync `occ humaniq:calendar:sync` runs.
	 * @param LoggerInterface               $logger   The log.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly LeaveCalendarServiceInterface $calendar,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);

		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
	}//end __construct()

	/**
	 * Run the full sync and log how it ended; a failing sync is logged, never thrown.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-a-daily-job-re-syncs-the-leave-calendar
	 */
	#[Override]
	protected function run($argument): void {
		try {
			$results = $this->calendar->sync();
		} catch (Throwable $e) {
			$this->logger->error('LeaveCalendarSyncJob: the leave calendar sync failed.', ['exception' => $e]);
			return;
		}

		$counts = [];
		foreach ($results as $row) {
			$status          = (string)($row['status'] ?? 'unknown');
			$counts[$status] = ($counts[$status] ?? 0) + 1;
		}

		$this->logger->info('LeaveCalendarSyncJob: run complete', ['outcomes' => $counts]);
	}//end run()
}//end class
