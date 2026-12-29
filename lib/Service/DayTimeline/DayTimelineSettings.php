<?php

/**
 * Humaniq DayTimelineSettings
 *
 * Whether the day timeline is switched on: the feature toggle `dayTimeline`,
 * declared in lib/Settings/register.d/day-timeline.json and switched in the
 * admin settings through OpenRegister's settings plane. It is off until an
 * administrator switches it on, and off whenever the toggles cannot be read, because a timeline of what an employee touched is an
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

use OCA\Humaniq\Support\FeatureToggleState;

/**
 * Reads the "Day timeline" feature toggle.
 *
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
 */
final class DayTimelineSettings {

	/**
	 * The feature toggle's key.
	 */
	public const KEY = 'dayTimeline';

	/**
	 * Constructor.
	 *
	 * @param FeatureToggleState $toggles The effective feature toggles.
	 */
	public function __construct(
		private readonly FeatureToggleState $toggles,
	) {

	}//end __construct()

	/**
	 * Whether an administrator switched the day timeline on. False when it was never
	 * switched on, and false when OpenRegister cannot say (fail closed).
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-off-until-an-administrator-switches-it-on-req-dtl-004
	 */
	public function isOn(): bool {
		return (($this->toggles->current() ?? [])[self::KEY] ?? false) === true;
	}//end isOn()
}//end class
