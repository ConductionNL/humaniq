<?php

/**
 * Humaniq DayTimelineSettings
 *
 * Whether the day timeline is switched on. It is off until an administrator
 * switches it on, because a timeline of what an employee touched is an
 * employee monitoring system that needs the works council's consent first
 * (WOR article 27).
 *
 * @category Service
 * @package  OCA\Humaniq\Service\DayTimeline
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\DayTimeline;

use OCP\AppFramework\Services\IAppConfig;

/**
 * Reads and writes the "Day timeline" switch in humaniq's app config.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
 */
final class DayTimelineSettings {

	/**
	 * The app config key of the switch.
	 */
	public const KEY = 'day_timeline_enabled';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig humaniq's app config.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
	) {

	}//end __construct()

	/**
	 * Whether an administrator switched the day timeline on. False when the key was never set.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
	 */
	public function isOn(): bool {
		return $this->appConfig->getAppValueBool(self::KEY, false);
	}//end isOn()

	/**
	 * Switch the day timeline on or off.
	 *
	 * @param bool $on True to switch it on.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
	 */
	public function switchTo(bool $on): void {
		$this->appConfig->setAppValueBool(self::KEY, $on);
	}//end switchTo()
}//end class
