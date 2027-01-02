<?php

/**
 * CloseDayService booking and CloseDayDiscards unit tests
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\DayTimeline;

use DateTimeImmutable;
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Service\DayTimeline\CloseDayBooking;
use OCA\Humaniq\Service\DayTimeline\CloseDayDiscards;
use OCA\Humaniq\Service\DayTimeline\CloseDayProposal;
use OCA\Humaniq\Service\DayTimeline\CloseDayService;
use OCA\Humaniq\Service\DayTimeline\DayTimelineService;
use OCA\Humaniq\Service\DayTimeline\DayTimelineSettings;
use OCA\Humaniq\Service\DayTimeline\TimeDivision;
use OCA\Humaniq\Service\DayTimeline\TimelineBlockBuilder;
use OCA\Humaniq\Service\DayTimeline\UserDay;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Support\FeatureToggleState;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A host-less row is hidden before it is booked, and a refused booking shows it again.
 */
#[CoversClass(CloseDayService::class)]
#[CoversClass(CloseDayDiscards::class)]
#[UsesClass(CloseDayBooking::class)]
#[UsesClass(UserDay::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\DayTimelineService::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\DayTimelineSettings::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\CloseDayProposal::class)]
final class CloseDayBookingFlowTest extends TestCase {

	/**
	 * The stored preference, by key.
	 *
	 * @var array<string, string>
	 */
	private array $prefs = [];

	/**
	 * A config that keeps the user preference in memory.
	 *
	 * @return IConfig
	 */
	private function config(): IConfig {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(fn (string $u, string $a, string $k, string $d='') => ($this->prefs[$k] ?? $d));
		$config->method('setUserValue')->willReturnCallback(function (string $u, string $a, string $k, string $v): void {
			$this->prefs[$k] = $v;
		});

		return $config;
	}//end config()

	/**
	 * The real day timeline service, which is final; it is never read by booking.
	 *
	 * @return DayTimelineService
	 */
	private function timelines(): DayTimelineService {
		return new DayTimelineService(
			settings: new DayTimelineSettings(toggles: $this->createStub(FeatureToggleState::class)),
			builder: new TimelineBlockBuilder(),
			division: new TimeDivision(),
			logger: $this->createStub(LoggerInterface::class),
		);
	}//end timelines()

	/**
	 * The service over a gateway that saves or refuses.
	 *
	 * @param HoursRegisterGateway $gateway The gateway double.
	 *
	 * @return CloseDayService
	 */
	private function service(HoursRegisterGateway $gateway): CloseDayService {
		return new CloseDayService(
			$this->timelines(),
			new CloseDayProposal(),
			new CloseDayDiscards($this->config()),
			$gateway
		);
	}//end service()

	/**
	 * A booking of a row with the given object key.
	 *
	 * @param string $object The row's object key.
	 *
	 * @return CloseDayBooking
	 */
	private function booking(string $object): CloseDayBooking {
		return new CloseDayBooking(row: ['object' => $object, 'title' => 'Meeting', 'blocks' => []], day: new UserDay('anna', new DateTimeImmutable('2026-12-30 10:00')), minutes: 60);
	}//end booking()

	/**
	 * A host-less row is discarded even when the booking later succeeds, and the entry is saved once.
	 *
	 * @return void
	 */
	public function testHostlessRowIsHiddenAndBooked(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->expects($this->once())->method('save')->willReturn(new \stdClass());
		$service = $this->service($gateway);

		self::assertNull($service->book($this->booking('calendar-event')));
		self::assertSame(['2026-12-30' => ['calendar-event']], json_decode($this->prefs[CloseDayDiscards::KEY], true));
	}//end testHostlessRowIsHiddenAndBooked()

	/**
	 * A refused booking returns the reason and leaves the row visible.
	 *
	 * @return void
	 */
	public function testRefusedBookingRestoresTheRow(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('save')->willThrowException(new HoursWriteRefusedException('Closed period.'));
		$service = $this->service($gateway);

		self::assertSame('Closed period.', $service->book($this->booking('calendar-event')));
		self::assertSame(['2026-12-30' => []], json_decode($this->prefs[CloseDayDiscards::KEY], true));
	}//end testRefusedBookingRestoresTheRow()

	/**
	 * A booking that fails for any other reason shows the row again and still throws.
	 *
	 * @return void
	 */
	public function testFailedBookingRestoresTheRowAndThrows(): void {
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->method('save')->willThrowException(new \RuntimeException('store down'));
		$service = $this->service($gateway);

		try {
			$service->book($this->booking('calendar-event'));
			self::fail('The failure must reach the caller.');
		} catch (\RuntimeException $failed) {
			self::assertSame('store down', $failed->getMessage());
		}

		self::assertSame(['2026-12-30' => []], json_decode($this->prefs[CloseDayDiscards::KEY], true));
	}//end testFailedBookingRestoresTheRowAndThrows()

	/**
	 * A failing preference write books nothing, so a retry cannot book twice.
	 *
	 * @return void
	 */
	public function testFailedHideBooksNothing(): void {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn('');
		$config->method('setUserValue')->willThrowException(new \RuntimeException('db down'));
		$gateway = $this->createMock(HoursRegisterGateway::class);
		$gateway->expects($this->never())->method('save');
		$service = new CloseDayService($this->timelines(), new CloseDayProposal(), new CloseDayDiscards($config), $gateway);

		$this->expectException(\RuntimeException::class);
		$service->book($this->booking('calendar-event'));
	}//end testFailedHideBooksNothing()

	/**
	 * An empty or over-long object key is not stored.
	 *
	 * @return void
	 */
	public function testDiscardIgnoresAnythingThatIsNotARowKey(): void {
		$discards = new CloseDayDiscards($this->config());
		$day      = new UserDay('anna', new DateTimeImmutable('2026-12-30'));

		self::assertSame([], $discards->discard($day, ''));
		self::assertSame([], $discards->discard($day, str_repeat('x', CloseDayDiscards::MAX_OBJECT_LENGTH + 1)));
		self::assertSame(['a'], $discards->discard($day, 'a'));
		self::assertSame(['a'], $discards->discard($day, 'a'));
		self::assertSame([], $discards->restore($day, 'a'));
	}//end testDiscardIgnoresAnythingThatIsNotARowKey()
}//end class
