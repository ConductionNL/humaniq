<?php

/**
 * CloseDayController unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Controller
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
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-only-the-callers-own-day-req-dtl-cd-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use DateTimeZone;
use OCA\Humaniq\Controller\CloseDayController;
use OCA\Humaniq\Service\DayTimeline\CloseDayDiscards;
use OCA\Humaniq\Service\DayTimeline\CloseDayProposal;
use OCA\Humaniq\Service\DayTimeline\DayTimelineService;
use OCA\Humaniq\Service\DayTimeline\DayTimelineSettings;
use OCA\Humaniq\Service\DayTimeline\TimeDivision;
use OCA\Humaniq\Service\DayTimeline\TimelineBlock;
use OCA\Humaniq\Service\DayTimeline\TimelineBlockBuilder;
use OCA\Humaniq\Service\DayTimeline\TimelineDay;
use OCA\Humaniq\Service\DayTimeline\TimelinePart;
use OCA\Humaniq\Service\DayTimeline\TimelineSourceInterface;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Support\FeatureToggleState;
use OCP\IConfig;
use OCP\IDateTimeZone;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The close-day endpoints read and change only the caller's own day.
 */
#[CoversClass(CloseDayController::class)]
final class CloseDayControllerTest extends TestCase {

	/**
	 * The user ids and days the timeline source was read for.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $reads = [];

	/**
	 * The filters the booked entries were read with.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $filters = [];

	/**
	 * The stored user preferences, per user.
	 *
	 * @var array<string, string>
	 */
	private array $prefs = [];

	/**
	 * The controller, signed in as the given user.
	 *
	 * @param string|null $uid       The signed-in user, null for none.
	 * @param bool        $on        Whether the day timeline is switched on.
	 * @param bool        $storeDown Whether reading the booked entries fails.
	 *
	 * @return CloseDayController
	 */
	private function controller(?string $uid, bool $on=true, bool $storeDown=false): CloseDayController {
		$source = $this->createStub(TimelineSourceInterface::class);
		$source->method('name')->willReturn('calendar');
		$source->method('isAvailable')->willReturn(true);
		$source->method('read')->willReturnCallback(
			function (TimelineDay $day): TimelinePart {
				$this->reads[] = [$day->userId, $day->from->format('Y-m-d')];
				$start         = $day->from->getTimestamp() + 9 * 3600;
				return new TimelinePart(
					appointments: [
						new TimelineBlock(object: 'cal/m', title: 'Meeting M', app: 'calendar', start: $start, end: $start + 50 * 60),
						new TimelineBlock(object: 'cal/n', title: 'Meeting N', app: 'calendar', start: $start + 3600, end: $start + 3600 + 30 * 60),
					]
				);
			}
		);

		$toggles = $this->createStub(FeatureToggleState::class);
		$toggles->method('current')->willReturn(['dayTimeline' => $on]);
		$timelines = new DayTimelineService(
			settings: new DayTimelineSettings(toggles: $toggles),
			builder: new TimelineBlockBuilder(),
			division: new TimeDivision(),
			logger: $this->createStub(LoggerInterface::class),
			sources: [$source],
		);

		$gateway = $this->createStub(HoursRegisterGateway::class);
		$gateway->method('findFiltered')->willReturnCallback(
			function (string $schema, array $filters) use ($storeDown): array {
				if ($storeDown === true) {
					throw new RuntimeException('store down');
				}

				$this->filters[] = ['schema' => $schema] + $filters;
				return [['sourceRef' => 'cal/m', 'hours' => 0.5, 'userId' => $filters['userId']]];
			}
		);

		$config = $this->createStub(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(fn (string $user): string => ($this->prefs[$user] ?? ''));
		$config->method('setUserValue')->willReturnCallback(
			function (string $user, string $app, string $key, string $value): void {
				$this->prefs[$user] = $value;
			}
		);

		$session = $this->createStub(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createStub(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$zone = $this->createStub(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Amsterdam'));

		return new CloseDayController(
			request: $this->createStub(IRequest::class),
			timelines: $timelines,
			proposal: new CloseDayProposal(),
			discards: new CloseDayDiscards(config: $config),
			gateway: $gateway,
			session: $session,
			timeZone: $zone,
			logger: $this->createStub(LoggerInterface::class),
		);
	}//end controller()

	/**
	 * The rows are the caller's own timeline less the caller's own booked time.
	 *
	 * @return void
	 */
	public function testRowsAreTheCallersOwnProposalLessBooked(): void {
		$response = $this->controller(uid: 'anna')->rows(date: '2026-12-29');

		self::assertSame(200, $response->getStatus());
		self::assertSame([['anna', '2026-12-29']], $this->reads);
		self::assertSame([['schema' => 'TimeEntry', 'userId' => 'anna', 'date' => '2026-12-29']], $this->filters);
		$body = $response->getData();
		self::assertSame(['cal/m', 'cal/n'], array_column($body['rows'], 'object'));
		self::assertSame([20, 30], array_column($body['rows'], 'proposedMinutes'));
		self::assertSame([30, 0], array_column($body['rows'], 'bookedMinutes'));
	}//end testRowsAreTheCallersOwnProposalLessBooked()

	/**
	 * A discarded row is gone from the caller's rows of that day only, and books nothing.
	 *
	 * @return void
	 */
	public function testDiscardHidesTheRowForThatDayOnly(): void {
		$controller = $this->controller(uid: 'anna');

		$answer = $controller->discard(date: '2026-12-29', object: 'cal/n');
		$controller->discard(date: '2026-12-29', object: 'cal/n');

		self::assertSame(['date' => '2026-12-29', 'discarded' => ['cal/n']], $answer->getData());
		self::assertSame(['cal/m'], array_column($controller->rows(date: '2026-12-29')->getData()['rows'], 'object'));
		self::assertSame(['cal/m', 'cal/n'], array_column($controller->rows(date: '2026-12-28')->getData()['rows'], 'object'));
		self::assertSame(['anna'], array_keys($this->prefs));
	}//end testDiscardHidesTheRowForThatDayOnly()

	/**
	 * Another user's discards do not hide the caller's rows.
	 *
	 * @return void
	 */
	public function testAnotherUsersDiscardDoesNotTouchTheCaller(): void {
		$this->controller(uid: 'manager')->discard(date: '2026-12-29', object: 'cal/n');

		$rows = $this->controller(uid: 'anna')->rows(date: '2026-12-29')->getData()['rows'];

		self::assertSame(['cal/m', 'cal/n'], array_column($rows, 'object'));
	}//end testAnotherUsersDiscardDoesNotTouchTheCaller()

	/**
	 * Without a caller both endpoints answer 401 and read nothing.
	 *
	 * @return void
	 */
	public function testNoCallerIsRefused(): void {
		$controller = $this->controller(uid: null);

		self::assertSame(401, $controller->rows(date: '2026-12-29')->getStatus());
		self::assertSame(401, $controller->discard(date: '2026-12-29', object: 'cal/m')->getStatus());
		self::assertSame([], $this->reads);
		self::assertSame([], $this->prefs);
	}//end testNoCallerIsRefused()

	/**
	 * A malformed day or a missing object is a 400.
	 *
	 * @return void
	 */
	public function testMalformedDayOrMissingObjectIsRefused(): void {
		$controller = $this->controller(uid: 'anna');

		self::assertSame(400, $controller->rows(date: '2026-02-30')->getStatus());
		self::assertSame(400, $controller->discard(date: '29-12-2026', object: 'cal/m')->getStatus());
		self::assertSame(400, $controller->discard(date: '2026-12-29', object: '  ')->getStatus());
		self::assertSame([], $this->prefs);
	}//end testMalformedDayOrMissingObjectIsRefused()

	/**
	 * A switched-off timeline is a 403, and a failing store a 500.
	 *
	 * @return void
	 */
	public function testSwitchedOffAndStoreDown(): void {
		self::assertSame(403, $this->controller(uid: 'anna', on: false)->rows()->getStatus());
		self::assertSame(500, $this->controller(uid: 'anna', storeDown: true)->rows(date: '2026-12-29')->getStatus());
	}//end testSwitchedOffAndStoreDown()

	/**
	 * Neither endpoint takes a user: their only parameters are the day and the object.
	 *
	 * @return void
	 */
	public function testNoEndpointTakesAUser(): void {
		foreach (['rows' => ['date'], 'discard' => ['date', 'object']] as $method => $expected) {
			$names = array_map(static fn ($parameter): string => $parameter->getName(), (new ReflectionMethod(CloseDayController::class, $method))->getParameters());
			self::assertSame($expected, $names);
		}
	}//end testNoEndpointTakesAUser()
}//end class
