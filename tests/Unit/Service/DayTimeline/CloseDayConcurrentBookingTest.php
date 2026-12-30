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
use OCA\Humaniq\Service\DayTimeline\CloseDayBooking;
use OCA\Humaniq\Service\DayTimeline\CloseDayDiscards;
use OCA\Humaniq\Service\DayTimeline\CloseDayProposal;
use OCA\Humaniq\Service\DayTimeline\CloseDayService;
use OCA\Humaniq\Service\DayTimeline\DayTimelineService;
use OCA\Humaniq\Service\DayTimeline\DayTimelineSettings;
use OCA\Humaniq\Service\DayTimeline\TimeDivision;
use OCA\Humaniq\Service\DayTimeline\TimelineBlock;
use OCA\Humaniq\Service\DayTimeline\TimelineBlockBuilder;
use OCA\Humaniq\Service\DayTimeline\TimelineDay;
use OCA\Humaniq\Service\DayTimeline\TimelinePart;
use OCA\Humaniq\Service\DayTimeline\TimelineSourceInterface;
use OCA\Humaniq\Service\DayTimeline\UserDay;
use OCA\Humaniq\Service\HandoffLock;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Support\FeatureToggleState;
use OCP\IConfig;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A second answer on a register row books only what the first left of it.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-only-a-confirmed-row-shall-be-booked-req-dtl-cd-003
 */
class CloseDayConcurrentBookingTest extends TestCase {

	private const OBJECT = 'r/case/11111111-1111-1111-1111-111111111111';

	/**
	 * The entries the gateway holds for the day.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $entries = [];

	/**
	 * The service over a 60 minute register row, a gateway that remembers its saves and the given lock.
	 *
	 * @param ILockingProvider|null $provider The locking provider, or none for a service without a lock.
	 *
	 * @return CloseDayService
	 */
	private function service(?ILockingProvider $provider): CloseDayService {
		$source = $this->createStub(TimelineSourceInterface::class);
		$source->method('name')->willReturn('calendar');
		$source->method('isAvailable')->willReturn(true);
		$source->method('read')->willReturnCallback(
			static function (TimelineDay $day): TimelinePart {
				$start = $day->from->getTimestamp() + 9 * 3600;
				return new TimelinePart(appointments: [new TimelineBlock(object: self::OBJECT, title: 'Case', app: 'calendar', start: $start, end: $start + 3600)]);
			}
		);

		$toggles = $this->createStub(FeatureToggleState::class);
		$toggles->method('current')->willReturn(['dayTimeline' => true]);
		$timelines = new DayTimelineService(
			settings: new DayTimelineSettings(toggles: $toggles),
			builder: new TimelineBlockBuilder(),
			division: new TimeDivision(),
			logger: $this->createStub(LoggerInterface::class),
			sources: [$source],
		);

		$gateway = $this->createStub(HoursRegisterGateway::class);
		$gateway->method('findFiltered')->willReturnCallback(fn (): array => $this->entries);
		$gateway->method('save')->willReturnCallback(
			function (array $payload): object {
				$this->entries[] = ['domainObjectType' => $payload['domainObjectType'], 'domainObjectRef' => $payload['domainObjectRef'], 'hours' => (strtotime($payload['endedAt']) - strtotime($payload['startedAt'])) / 3600, 'userId' => 'anna'];
				return new \stdClass();
			}
		);

		$config = $this->createStub(IConfig::class);
		$config->method('getUserValue')->willReturn('');
		$lock = null;
		if ($provider !== null) {
			$container = $this->createStub(ContainerInterface::class);
			$container->method('get')->willReturn($provider);
			$lock = new HandoffLock($container);
		}

		return new CloseDayService($timelines, new CloseDayProposal(), new CloseDayDiscards($config), $gateway, $lock);
	}//end service()

	/**
	 * A booking of the register row for the given minutes.
	 *
	 * @param int $minutes The minutes to book.
	 *
	 * @return CloseDayBooking
	 */
	private function booking(int $minutes): CloseDayBooking {
		return new CloseDayBooking(row: ['object' => self::OBJECT, 'title' => 'Case', 'blocks' => []], day: new UserDay('anna', new DateTimeImmutable('2026-12-30 10:00', new \DateTimeZone('UTC'))), minutes: $minutes);
	}//end booking()

	/**
	 * The second full booking of the same row is refused and nothing more is saved.
	 *
	 * @return void
	 */
	public function testSecondBookingOfTheWholeRowIsRefused(): void {
		$service = $this->service($this->createStub(ILockingProvider::class));

		self::assertNull($service->book($this->booking(60)));
		self::assertSame('Only 0 minutes of this row are left to book.', $service->book($this->booking(60)));
		self::assertCount(1, $this->entries);
	}//end testSecondBookingOfTheWholeRowIsRefused()

	/**
	 * A booking that fits what is left is still booked.
	 *
	 * @return void
	 */
	public function testBookingThatFitsWhatIsLeftIsBooked(): void {
		$service = $this->service($this->createStub(ILockingProvider::class));

		self::assertNull($service->book($this->booking(40)));
		self::assertSame('Only 20 minutes of this row are left to book.', $service->book($this->booking(30)));
		self::assertNull($service->book($this->booking(20)));
		self::assertCount(2, $this->entries);
	}//end testBookingThatFitsWhatIsLeftIsBooked()

	/**
	 * A row whose lock another process holds is not booked.
	 *
	 * @return void
	 */
	public function testRowHeldByAnotherBookingIsNotBooked(): void {
		$provider = $this->createStub(ILockingProvider::class);
		$provider->method('acquireLock')->willThrowException(new \RuntimeException('locked'));
		$service = $this->service($provider);

		self::assertSame('This row is being booked. Try again in a moment.', $service->book($this->booking(60)));
		self::assertSame([], $this->entries);
	}//end testRowHeldByAnotherBookingIsNotBooked()

	/**
	 * Without a lock the row is booked as before, with no check against what is left.
	 *
	 * @return void
	 */
	public function testWithoutALockEveryBookingIsSaved(): void {
		$service = $this->service(null);

		self::assertNull($service->book($this->booking(60)));
		self::assertNull($service->book($this->booking(60)));
		self::assertCount(2, $this->entries);
	}//end testWithoutALockEveryBookingIsSaved()
}//end class
