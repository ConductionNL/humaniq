<?php

/**
 * AuditTimelineSource unit tests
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
use DateTimeZone;
use OCA\Humaniq\Service\DayTimeline\AuditTimelineSource;
use OCA\Humaniq\Service\DayTimeline\TimelineDay;
use OCA\Humaniq\Service\DayTimeline\TimelineEvent;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The caller's own audit entries become events.
 */
class AuditTimelineSourceTest extends TestCase {

	/**
	 * The source over a container that holds the given contract, or none.
	 *
	 * @param OwnAuditActivityContract|null $activity The contract's implementation; null when OpenRegister has none.
	 * @param string                        $contract The contract's name.
	 *
	 * @return AuditTimelineSource
	 */
	private function source(?OwnAuditActivityContract $activity, string $contract=OwnAuditActivityContract::class): AuditTimelineSource {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn($activity !== null);
		$container->method('get')->willReturn($activity);
		return new AuditTimelineSource(container: $container, contract: $contract, window: OwnAuditWindow::class);
	}//end source()

	/**
	 * Reads and writes become events on register/schema/uuid; other actions and broken entries are dropped.
	 *
	 * @return void
	 */
	public function testTheCallersReadsAndWritesBecomeEvents(): void {
		$from     = new DateTimeImmutable('2026-12-29', new DateTimeZone('UTC'));
		$activity = $this->createMock(OwnAuditActivityContract::class);
		$activity->expects($this->once())->method('entriesOf')->with(
			'alice',
			$this->callback(
				static fn (OwnAuditWindow $window): bool => $window->from == $from && $window->until == $from->modify('+1 day')
			)
		)->willReturn(
			[
				['created' => '2026-12-29T09:00:00+00:00', 'action' => 'read', 'register' => 'zaken', 'schema' => 'zaak', 'object' => 'uuid-a', 'title' => 'Case A', 'app' => 'dossiq'],
				['created' => '2026-12-29T09:30:00+00:00', 'action' => 'update', 'register' => 'crm', 'schema' => 'lead', 'object' => 'uuid-b', 'title' => 'Lead B', 'app' => 'pipelinq'],
				['created' => '2026-12-29T09:40:00+00:00', 'action' => 'lock', 'register' => 'crm', 'schema' => 'lead', 'object' => 'uuid-b'],
				['created' => 'not a time', 'action' => 'read', 'object' => 'uuid-c'],
				['created' => '2026-12-29T10:00:00+00:00', 'action' => 'create', 'register' => 'r', 'schema' => 's', 'object' => ''],
				['created' => '2026-12-29T10:10:00+00:00', 'action' => 'delete', 'register' => 'r', 'schema' => 's', 'object' => 'uuid-d', 'title' => '', 'app' => ''],
			]
		);

		$events = $this->source(activity: $activity)->read(day: new TimelineDay(userId: 'alice', from: $from, until: $from->modify('+1 day')))->events;

		self::assertSame(
			expected: [
				[(new DateTimeImmutable('2026-12-29T09:00:00+00:00'))->getTimestamp(), 'zaken/zaak/uuid-a', 'Case A', 'dossiq'],
				[(new DateTimeImmutable('2026-12-29T09:30:00+00:00'))->getTimestamp(), 'crm/lead/uuid-b', 'Lead B', 'pipelinq'],
				[(new DateTimeImmutable('2026-12-29T10:10:00+00:00'))->getTimestamp(), 'r/s/uuid-d', 'uuid-d', 'openregister'],
			],
			actual: array_map(static fn (TimelineEvent $event): array => [$event->at, $event->object, $event->title, $event->app], $events)
		);
	}//end testTheCallersReadsAndWritesBecomeEvents()

	/**
	 * Without OpenRegister's contract, or with audit trails off, the source is unavailable.
	 *
	 * @return void
	 */
	public function testTheSourceIsMissingWithoutTheContractOrWithAuditOff(): void {
		self::assertFalse($this->source(activity: null, contract: 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\NoSuchContract')->isAvailable());
		$on = $this->createMock(OwnAuditActivityContract::class);
		$on->method('isEnabled')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('has')->willReturn(true);
		$container->method('get')->willReturn($on);
		$noWindow = new AuditTimelineSource(container: $container, contract: OwnAuditActivityContract::class, window: 'OCA\\OpenRegister\\Db\\AuditTrail\\NoSuchWindow');
		self::assertFalse($noWindow->isAvailable());
		self::assertFalse($this->source(activity: null)->isAvailable());

		$off = $this->createMock(OwnAuditActivityContract::class);
		$off->method('isEnabled')->willReturn(false);
		self::assertFalse($this->source(activity: $off)->isAvailable());

		self::assertTrue($this->source(activity: $on)->isAvailable());
		self::assertSame(expected: 'audit', actual: $this->source(activity: $on)->name());
		self::assertSame(expected: 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\Audit\\OwnAuditActivityInterface', actual: AuditTimelineSource::CONTRACT);
		self::assertSame(expected: 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\Audit\\AuditWindow', actual: AuditTimelineSource::WINDOW);
	}//end testTheSourceIsMissingWithoutTheContractOrWithAuditOff()
}//end class
