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
use OCP\AppFramework\Services\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The day timeline is off until an administrator switches it on.
 */
class DayTimelineSettingsTest extends TestCase {

	/**
	 * A fresh installation reads the default, which is off.
	 *
	 * @return void
	 */
	public function testItIsOffByDefault(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())
			->method('getAppValueBool')
			->with('day_timeline_enabled', false)
			->willReturnArgument(1);

		self::assertFalse((new DayTimelineSettings(appConfig: $config))->isOn());
	}//end testItIsOffByDefault()

	/**
	 * Switching it on stores true under the key, and reading it back says on.
	 *
	 * @return void
	 */
	public function testSwitchingItOnIsStoredAndRead(): void {
		$stored = [];
		$config = $this->createMock(IAppConfig::class);
		$config->method('setAppValueBool')->willReturnCallback(
			static function (string $key, bool $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);
		$config->method('getAppValueBool')->willReturnCallback(
			static function (string $key, bool $default) use (&$stored): bool {
				return ($stored[$key] ?? $default);
			}
		);

		$settings = new DayTimelineSettings(appConfig: $config);
		$settings->switchTo(on: true);
		self::assertSame(expected: ['day_timeline_enabled' => true], actual: $stored);
		self::assertTrue($settings->isOn());

		$settings->switchTo(on: false);
		self::assertFalse($settings->isOn());
	}//end testSwitchingItOnIsStoredAndRead()
}//end class
