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
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Service\DayTimeline\CallerDay;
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
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Support\FeatureToggleState;
use OCP\IConfig;
use OCP\IDateTimeZone;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The close-day endpoints read and change only the caller's own day.
 */
#[CoversClass(CloseDayController::class)]
#[CoversClass(CloseDayService::class)]
#[CoversClass(CloseDayDiscards::class)]
#[CoversClass(CallerDay::class)]
#[CoversClass(\OCA\Humaniq\Service\DayTimeline\UserDay::class)]
#[CoversClass(\OCA\Humaniq\Service\DayTimeline\CloseDayBooking::class)]
#[CoversClass(\OCA\Humaniq\Service\DayTimeline\DayParameter::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\CloseDayProposal::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\CloseDayRow::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\DayLedger::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\DayTimeline::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\DayTimelineService::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\DayTimelineSettings::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\TimeDivision::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\TimelineBlock::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\TimelineBlockBuilder::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\TimelineDay::class)]
#[UsesClass(\OCA\Humaniq\Service\DayTimeline\TimelinePart::class)]
final class CloseDayControllerTest extends TestCase {

	/**
	 * A register object's row key: its register, schema and uuid.
	 */
	private const M = 'r/case/11111111-1111-1111-1111-111111111111';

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
	 * The payloads saved, with their schema.
	 *
	 * @var list<array{0: array<string, mixed>, 1: string}>
	 */
	private array $saves = [];

	/**
	 * The controller, signed in as the given user.
	 *
	 * @param string|null $uid       The signed-in user, null for none.
	 * @param bool        $on        Whether the day timeline is switched on.
	 * @param bool        $storeDown Whether reading the booked entries fails.
	 * @param \Throwable|null $saveFails What saving a booking throws, null to save.
	 * @param array<string, string> $params The request parameters.
	 *
	 * @return CloseDayController
	 */
	private function controller(?string $uid, bool $on=true, bool $storeDown=false, ?\Throwable $saveFails=null, array $params=[]): CloseDayController {
		$source = $this->createStub(TimelineSourceInterface::class);
		$source->method('name')->willReturn('calendar');
		$source->method('isAvailable')->willReturn(true);
		$source->method('read')->willReturnCallback(
			function (TimelineDay $day): TimelinePart {
				$this->reads[] = [$day->userId, $day->from->format('Y-m-d')];
				$start         = $day->from->getTimestamp() + 9 * 3600;
				return new TimelinePart(
					appointments: [
						new TimelineBlock(object: self::M, title: 'Meeting M', app: 'calendar', start: $start, end: $start + 50 * 60),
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
				return [['domainObjectType' => 'r:case', 'domainObjectRef' => '11111111-1111-1111-1111-111111111111', 'hours' => 0.5, 'userId' => $filters['userId']]];
			}
		);

		$gateway->method('save')->willReturnCallback(
			function (array $payload, string $schema) use ($saveFails): object {
				if ($saveFails !== null) {
					throw $saveFails;
				}

				$this->saves[] = [$payload, $schema];
				return new \stdClass();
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

		$request = $this->createStub(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $name, mixed $default=null): mixed => ($params[$name] ?? $default));

		return new CloseDayController(
			request: $request,
			closeDay: new CloseDayService(timelines: $timelines, proposal: new CloseDayProposal(), discards: new CloseDayDiscards(config: $config), gateway: $gateway),
			caller: new CallerDay(session: $session, timeZone: $zone),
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
		self::assertSame([self::M, 'cal/n'], array_column($body['rows'], 'object'));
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
		self::assertSame([self::M], array_column($controller->rows(date: '2026-12-29')->getData()['rows'], 'object'));
		self::assertSame([self::M, 'cal/n'], array_column($controller->rows(date: '2026-12-28')->getData()['rows'], 'object'));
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

		self::assertSame([self::M, 'cal/n'], array_column($rows, 'object'));
	}//end testAnotherUsersDiscardDoesNotTouchTheCaller()

	/**
	 * Without a caller both endpoints answer 401 and read nothing.
	 *
	 * @return void
	 */
	public function testNoCallerIsRefused(): void {
		$controller = $this->controller(uid: null);

		self::assertSame(401, $controller->rows(date: '2026-12-29')->getStatus());
		self::assertSame(401, $controller->discard(date: '2026-12-29', object: self::M)->getStatus());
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
		self::assertSame(400, $controller->discard(date: '29-12-2026', object: self::M)->getStatus());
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
		foreach (['rows' => ['date'], 'discard' => ['date', 'object'], 'answer' => []] as $method => $expected) {
			$names = array_map(static fn ($parameter): string => $parameter->getName(), (new ReflectionMethod(CloseDayController::class, $method))->getParameters());
			self::assertSame($expected, $names);
		}
	}//end testNoEndpointTakesAUser()
	/**
	 * Booking a row with edited minutes and an activity saves one entry from the row's first block.
	 *
	 * @return void
	 */
	public function testBookingSavesOneEntryOnTheRowsObject(): void {
		$response = $this->controller(uid: 'anna', params: ['date' => '2026-12-29', 'object' => 'cal/n', 'answer' => 'book', 'minutes' => '25', 'activityCode' => 'meeting'])->answer();

		self::assertSame(201, $response->getStatus());
		self::assertSame(['object' => 'cal/n', 'bookedMinutes' => 25], $response->getData());
		self::assertCount(1, $this->saves);
		[$payload, $schema] = $this->saves[0];
		self::assertSame('TimeEntry', $schema);
		self::assertArrayNotHasKey('sourceRef', $payload);
		self::assertArrayNotHasKey('domainObjectType', $payload);
		self::assertSame('Meeting N', $payload['description']);
		self::assertSame('meeting', $payload['activityCode']);
		self::assertSame(25 * 60, strtotime($payload['endedAt']) - strtotime($payload['startedAt']));
		self::assertSame('2026-12-29T09:00:00+00:00', $payload['startedAt']);
		self::assertArrayNotHasKey('userId', $payload);
	}//end testBookingSavesOneEntryOnTheRowsObject()

	/**
	 * Booking as proposed books the remainder after what is already booked.
	 *
	 * @return void
	 */
	public function testBookingAsProposedBooksTheRemainder(): void {
		$response = $this->controller(uid: 'anna', params: ['date' => '2026-12-29', 'object' => self::M, 'answer' => 'book'])->answer();

		self::assertSame(['object' => self::M, 'bookedMinutes' => 20], $response->getData());
		self::assertSame('r:case', $this->saves[0][0]['domainObjectType']);
		self::assertSame('11111111-1111-1111-1111-111111111111', $this->saves[0][0]['domainObjectRef']);
		self::assertArrayNotHasKey('sourceRef', $this->saves[0][0]);
		self::assertArrayNotHasKey('activityCode', $this->saves[0][0]);
	}//end testBookingAsProposedBooksTheRemainder()

	/**
	 * A row outside the caller's day, bad minutes or an unknown answer book nothing.
	 *
	 * @return void
	 */
	public function testInvalidAnswersBookNothing(): void {
		$controller = $this->controller(uid: 'anna');

		self::assertSame(404, $this->controller(uid: 'anna', params: ['date' => '2026-12-29', 'object' => 'someone/else', 'answer' => 'book'])->answer()->getStatus());
		self::assertSame(400, $this->controller(uid: 'anna', params: ['date' => '2026-12-29', 'object' => self::M, 'answer' => 'book', 'minutes' => '0'])->answer()->getStatus());
		self::assertSame(400, $this->controller(uid: 'anna', params: ['date' => '2026-12-29', 'object' => self::M, 'answer' => 'book', 'minutes' => '1.5'])->answer()->getStatus());
		self::assertSame(400, $this->controller(uid: 'anna', params: ['date' => '2026-12-29', 'object' => self::M, 'answer' => 'book', 'minutes' => '1441'])->answer()->getStatus());
		self::assertSame(400, $this->controller(uid: 'anna', params: ['date' => '2026-12-29', 'object' => self::M, 'answer' => 'approve'])->answer()->getStatus());
		self::assertSame(401, $this->controller(uid: null, params: ['date' => '2026-12-29', 'object' => self::M, 'answer' => 'book'])->answer()->getStatus());
		self::assertSame([], $this->saves);
	}//end testInvalidAnswersBookNothing()

	/**
	 * A booking the hours leaf refuses answers 422 in its words; any other failure 500.
	 *
	 * @return void
	 */
	public function testRefusedAndFailedBookings(): void {
		$refused = $this->controller(uid: 'anna', saveFails: new HoursWriteRefusedException('The timesheet is approved.'), params: ['date' => '2026-12-29', 'object' => 'cal/n', 'answer' => 'book'])->answer();
		$failed  = $this->controller(uid: 'anna', saveFails: new RuntimeException('down'), params: ['date' => '2026-12-29', 'object' => 'cal/n', 'answer' => 'book'])->answer();

		self::assertSame(422, $refused->getStatus());
		self::assertSame(['error' => 'The timesheet is approved.'], $refused->getData());
		self::assertSame(500, $failed->getStatus());
	}//end testRefusedAndFailedBookings()

	/**
	 * The discard answer hides the row and books nothing.
	 *
	 * @return void
	 */
	public function testDiscardAnswerHidesTheRow(): void {
		$controller = $this->controller(uid: 'anna');

		self::assertSame(200, $this->controller(uid: 'anna', params: ['date' => '2026-12-29', 'object' => self::M, 'answer' => 'discard'])->answer()->getStatus());
		self::assertSame(['cal/n'], array_column($controller->rows(date: '2026-12-29')->getData()['rows'], 'object'));
		self::assertSame([], $this->saves);
	}//end testDiscardAnswerHidesTheRow()
}//end class
