<?php

/**
 * DayTimelineSettings unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service\DayTimeline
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

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use OCA\Humaniq\Service\DayTimeline\DayTimelineSettings;
use OCA\Humaniq\Support\FeatureToggleState;
use PHPUnit\Framework\TestCase;

/**
 * The day timeline is off until an administrator switches it on.
 */
class DayTimelineSettingsTest extends TestCase {

	/**
	 * Whether the settings say on, for what the toggles answer.
	 *
	 * @param array<string, bool>|null $current The effective toggles, null when OpenRegister cannot say.
	 *
	 * @return bool
	 */
	private function isOn(?array $current): bool {
		$toggles = $this->createMock(FeatureToggleState::class);
		$toggles->expects($this->once())->method('current')->willReturn($current);
		return (new DayTimelineSettings(toggles: $toggles))->isOn();
	}//end isOn()

	/**
	 * Only the toggle switched on says on.
	 *
	 * @return void
	 */
	public function testOnlyTheSwitchedOnToggleSaysOn(): void {
		self::assertTrue($this->isOn(current: ['dayTimeline' => true, 'wbso' => false]));
		self::assertFalse($this->isOn(current: ['dayTimeline' => false]));
	}//end testOnlyTheSwitchedOnToggleSaysOn()

	/**
	 * Never switched, or toggles that cannot be read, say off.
	 *
	 * @return void
	 */
	public function testItIsOffByDefaultAndWhenTheTogglesCannotBeRead(): void {
		self::assertFalse($this->isOn(current: ['wbso' => true]));
		self::assertFalse($this->isOn(current: null));
	}//end testItIsOffByDefaultAndWhenTheTogglesCannotBeRead()

	/**
	 * The toggle is declared off by default, with the works council warning.
	 *
	 * @return void
	 */
	public function testTheToggleIsDeclaredOffWithTheWorksCouncilWarning(): void {
		$fragment = json_decode((string)file_get_contents(dirname(__DIR__, 4).'/lib/Settings/register.d/day-timeline.json'), true);
		$toggle   = $fragment['features'][0];

		self::assertSame(expected: DayTimelineSettings::KEY, actual: $toggle['key']);
		self::assertFalse($toggle['default']);
		self::assertStringContainsString(needle: 'works council', haystack: $toggle['description']);
		self::assertStringContainsString(needle: 'WOR article 27', haystack: $toggle['description']);
		self::assertStringContainsString(needle: 'docs/hr/day-timeline.md', haystack: $toggle['description']);
	}//end testTheToggleIsDeclaredOffWithTheWorksCouncilWarning()
}//end class
