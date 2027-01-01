<?php

/**
 * Humaniq DailyTimedJob
 *
 * A background job that runs once a day, at whatever time cron gets to it.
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

use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;

/**
 * Runs once every 24 hours and is not bound to a time of day.
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-a-daily-job-re-syncs-the-leave-calendar
 */
abstract class DailyTimedJob extends TimedJob {

	public const INTERVAL_SECONDS = 86400;

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $time The clock.
	 */
	public function __construct(ITimeFactory $time) {
		parent::__construct(time: $time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(sensitivity: IJob::TIME_INSENSITIVE);
	}//end __construct()
}//end class
