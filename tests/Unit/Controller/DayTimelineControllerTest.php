<?php

/**
 * DayTimelineController unit tests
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
 * @spec openspec/changes/day-timeline/specs/day-timeline/spec.md#requirement-only-the-person-themself-shall-see-their-timeline-req-dtl-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use DateTimeImmutable;
use DateTimeZone;
use OCA\Humaniq\Controller\DayTimelineController;
use OCA\Humaniq\Service\DayTimeline\TimelineSourceInterface;
use OCA\Humaniq\Service\DayTimeline\DayTimelineService;
use OCA\Humaniq\Service\DayTimeline\DayTimelineSettings;
use OCA\Humaniq\Service\DayTimeline\TimeDivision;
use OCA\Humaniq\Service\DayTimeline\TimelineBlockBuilder;
use OCA\Humaniq\Service\DayTimeline\TimelineDay;
use OCA\Humaniq\Service\DayTimeline\TimelinePart;
use OCA\Humaniq\Support\FeatureToggleState;
use OCP\IDateTimeZone;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The timeline endpoint answers for the caller only.
 */
class DayTimelineControllerTest extends TestCase {

	/**
	 * The user ids the source was read for, and the days.
	 *
	 * @var list<array{0: string, 1: string}>
	 */
	private array $reads = [];

	/**
	 * The controller, signed in as the given user, with the switch in the given position.
	 *
	 * @param string|null $uid The signed-in user, null for none.
	 * @param bool        $on  Whether the day timeline is switched on.
	 *
	 * @return DayTimelineController
	 */
	private function controller(?string $uid, bool $on=true): DayTimelineController {
		$source = $this->createMock(TimelineSourceInterface::class);
		$source->method('name')->willReturn('audit');
		$source->method('isAvailable')->willReturn(true);
		$source->method('read')->willReturnCallback(
			function (TimelineDay $day): TimelinePart {
				$this->reads[] = [$day->userId, $day->from->format('Y-m-d')];
				return new TimelinePart();
			}
		);

		$toggles = $this->createMock(FeatureToggleState::class);
		$toggles->method('current')->willReturn(['dayTimeline' => $on]);
		$service = new DayTimelineService(
			settings: new DayTimelineSettings(toggles: $toggles),
			builder: new TimelineBlockBuilder(),
			division: new TimeDivision(),
			logger: $this->createMock(LoggerInterface::class),
			sources: [$source],
		);

		$session = $this->createMock(IUserSession::class);
		$user    = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);
		$zone = $this->createMock(IDateTimeZone::class);
		$zone->method('getTimeZone')->willReturn(new DateTimeZone('Europe/Amsterdam'));

		return new DayTimelineController(
			request: $this->createMock(IRequest::class),
			timelines: $service,
			userSession: $session,
			timeZone: $zone,
		);
	}//end controller()

	/**
	 * The caller gets their own day, read for their own user id.
	 *
	 * @return void
	 */
	public function testTheCallerGetsTheirOwnDay(): void {
		$response = $this->controller(uid: 'manager')->timeline(date: '2026-12-29');

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: [['manager', '2026-12-29']], actual: $this->reads);
		$body = json_decode((string)json_encode($response->getData()), true);
		self::assertSame(expected: '2026-12-29', actual: $body['date']);
		self::assertSame(expected: [], actual: $body['missingSources']);
	}//end testTheCallerGetsTheirOwnDay()

	/**
	 * The endpoint takes no user: its only parameter is the date, and its one route has no placeholder.
	 *
	 * @return void
	 */
	public function testTheEndpointTakesNoUserParameter(): void {
		$parameters = array_map(
			static fn (\ReflectionParameter $parameter): string => $parameter->getName(),
			(new ReflectionMethod(DayTimelineController::class, 'timeline'))->getParameters()
		);
		self::assertSame(expected: ['date'], actual: $parameters);

		$routes = require dirname(__DIR__, 3).'/appinfo/routes.php';
		$ours   = array_values(array_filter($routes['routes'], static fn (array $route): bool => str_starts_with($route['name'], 'dayTimeline#')));
		self::assertNotSame(expected: [], actual: $ours);
		foreach ($ours as $route) {
			self::assertSame(expected: 'dayTimeline#timeline', actual: $route['name']);
			self::assertSame(expected: 'GET', actual: $route['verb']);
			self::assertStringNotContainsString(needle: '{', haystack: $route['url'], message: 'no route names a user');
		}
	}//end testTheEndpointTakesNoUserParameter()

	/**
	 * Signed out answers 401 and reads nothing.
	 *
	 * @return void
	 */
	public function testSignedOutIsRefused(): void {
		self::assertSame(expected: 401, actual: $this->controller(uid: null)->timeline()->getStatus());
		self::assertSame(expected: [], actual: $this->reads);
	}//end testSignedOutIsRefused()

	/**
	 * A malformed date answers 400 and reads nothing.
	 *
	 * @return void
	 */
	public function testAMalformedDateIsRefused(): void {
		foreach (['29-12-2026', '2026-02-30', 'today'] as $date) {
			self::assertSame(expected: 400, actual: $this->controller(uid: 'alice')->timeline(date: $date)->getStatus(), message: $date);
		}

		self::assertSame(expected: [], actual: $this->reads);
	}//end testAMalformedDateIsRefused()

	/**
	 * While switched off the endpoint answers 403, says why, and reads nothing.
	 *
	 * @return void
	 */
	public function testSwitchedOffAnswers403(): void {
		$response = $this->controller(uid: 'alice', on: false)->timeline(date: '2026-12-29');

		self::assertSame(expected: 403, actual: $response->getStatus());
		self::assertSame(expected: 'switched_off', actual: $response->getData()['reason']);
		self::assertSame(expected: [], actual: $this->reads);
	}//end testSwitchedOffAnswers403()

	/**
	 * Without a date the caller's today is read, in their time zone.
	 *
	 * @return void
	 */
	public function testNoDateMeansToday(): void {
		$this->controller(uid: 'alice')->timeline();

		$today = (new DateTimeImmutable('now', new DateTimeZone('Europe/Amsterdam')))->format('Y-m-d');
		self::assertSame(expected: [['alice', $today]], actual: $this->reads);
	}//end testNoDateMeansToday()
}//end class
