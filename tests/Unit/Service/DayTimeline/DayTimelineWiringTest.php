<?php

/**
 * DayTimelineWiring unit tests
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-the-timeline-shall-be-built-from-what-the-caller-touched-req-dtl-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use DateTimeImmutable;
use OCA\Humaniq\Service\DayTimeline\TimelineSourceInterface;
use OCA\Humaniq\Service\DayTimeline\AuditTimelineSource;
use OCA\Humaniq\Service\DayTimeline\CalendarTimelineSource;
use OCA\Humaniq\Service\DayTimeline\DayTimelineService;
use OCA\Humaniq\Service\DayTimeline\DayTimelineSettings;
use OCA\Humaniq\Service\DayTimeline\DayTimelineWiring;
use OCA\Humaniq\Service\DayTimeline\FilesActivityTimelineSource;
use OCA\Humaniq\Support\FeatureToggleState;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The service is registered with the audit, Files and calendar sources.
 */
class DayTimelineWiringTest extends TestCase {

	/**
	 * The registered factory builds a service that reads the calendar source.
	 *
	 * @return void
	 */
	public function testTheServiceReadsTheCalendarSource(): void {
		$factory = null;
		$context = $this->createMock(IRegistrationContext::class);
		$context->expects($this->once())->method('registerService')->willReturnCallback(
			static function (string $name, callable $callable) use (&$factory): void {
				self::assertSame(expected: DayTimelineService::class, actual: $name);
				$factory = $callable;
			}
		);
		(new DayTimelineWiring())->register(context: $context);

		$calendar = $this->createMock(TimelineSourceInterface::class);
		$calendar->method('isAvailable')->willReturn(false);
		$calendar->method('name')->willReturn('calendar');
		$toggles = $this->createMock(FeatureToggleState::class);
		$toggles->method('current')->willReturn(['dayTimeline' => true]);
		$audit = $this->createMock(TimelineSourceInterface::class);
		$audit->method('isAvailable')->willReturn(false);
		$audit->method('name')->willReturn('audit');
		$files = $this->createMock(TimelineSourceInterface::class);
		$files->method('isAvailable')->willReturn(false);
		$files->method('name')->willReturn('files');
		$services  = [
			AuditTimelineSource::class => $audit,
			FilesActivityTimelineSource::class => $files,
			CalendarTimelineSource::class => $calendar,
			DayTimelineSettings::class    => new DayTimelineSettings(toggles: $toggles),
			LoggerInterface::class        => $this->createMock(LoggerInterface::class),
		];
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): object => $services[$id]);

		self::assertIsCallable($factory);
		$service = $factory($container);
		self::assertInstanceOf(expected: DayTimelineService::class, actual: $service);
		self::assertSame(expected: ['audit', 'files', 'calendar'], actual: $service->forCaller(userId: 'alice', day: new DateTimeImmutable('2026-12-29'))->missing);
		self::assertSame(expected: [AuditTimelineSource::class, FilesActivityTimelineSource::class, CalendarTimelineSource::class], actual: DayTimelineWiring::SOURCES);
	}//end testTheServiceReadsTheCalendarSource()
}//end class
