<?php

/**
 * Leave Calendar Sync Job
 *
 * Queued when a leave request or sick leave case changes: runs the leave calendar sync once, so the shared calendar follows an approval without anyone running a command. Nextcloud keeps one pending copy however often it is queued.
 *
 * @category BackgroundJob
 * @package  OCA\Humaniq\BackgroundJob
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

namespace OCA\Humaniq\BackgroundJob;

use OCA\Humaniq\Kernel\Contracts\LeaveCalendarServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Override;

/**
 * One-off leave calendar sync.
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#REQ-LC-007
 */
class LeaveCalendarSyncJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param LeaveCalendarServiceInterface $calendar The calendar sync.
	 * @param ITimeFactory                  $time     The clock.
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#REQ-LC-007
	 */
	public function __construct(private readonly LeaveCalendarServiceInterface $calendar, ITimeFactory $time) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Run the sync once. It skips cleanly when no calendar is configured.
	 *
	 * @param mixed $argument Unused job argument.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/leave-calendar-nc/spec.md#REQ-LC-007
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) -- $argument is mandated by the QueuedJob::run() signature.
	 */
	#[Override]
	protected function run($argument): void {
		$this->calendar->sync();
	}//end run()

}//end class
