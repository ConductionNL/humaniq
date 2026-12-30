<?php

/**
 * TimeEntryController unit tests
 *
 * The three timer endpoints, and specifically the two properties the endpoints
 * exist to hold: every request resolves from the CALLER and never from an id in
 * the request, and a second start is refused with the object the running timer
 * belongs to rather than with a bare failure.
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
 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\TimeEntryController;
use OCA\Humaniq\Listener\HoursWriteRefusedException;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\RunningTimerService;
use OCA\Humaniq\Service\TimeEstimateService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use OCA\Humaniq\Tests\Unit\Support\RecordingLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Status codes, refusals and the caller-scoped resolution.
 */
class TimeEntryControllerTest extends TestCase {

	/**
	 * The timer service, mocked.
	 *
	 * @var RunningTimerService&MockObject
	 */
	private RunningTimerService $timers;

	/**
	 * The register gateway, mocked.
	 *
	 * @var HoursRegisterGateway&MockObject
	 */
	private HoursRegisterGateway $gateway;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->timers  = $this->createMock(RunningTimerService::class);
		$this->gateway = $this->createMock(HoursRegisterGateway::class);
	}//end setUp()

	/**
	 * Build the subject with or without a signed-in caller.
	 *
	 * @param string|null $uid The caller's user id, or null for no session.
	 *
	 * @return TimeEntryController The subject.
	 */
	private function controller(?string $uid, ?LoggerInterface $logger = null, ?TimeEstimateService $estimates = null): TimeEntryController {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		return new TimeEntryController(
			$this->createMock(IRequest::class),
			$session,
			$this->timers,
			($logger ?? new NullLogger()),
			$this->gateway,
			($estimates ?? $this->createMock(TimeEstimateService::class))
		);
	}//end controller()

	/**
	 * With nothing running, the answer is a status and not an error.
	 *
	 * @return void
	 */
	public function testTimerAnswersNoneWhenNothingIsRunning(): void {
		$this->timers->method('running')->willReturn(null);

		$response = $this->controller('alice')->timer();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(RunningTimerService::STATUS_NONE, $response->getData()['status']);
	}//end testTimerAnswersNoneWhenNothingIsRunning()

	/**
	 * The running entry is resolved with the CALLER's id and no other.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	public function testTimerResolvesWithTheCallersOwnId(): void {
		$this->timers->expects($this->once())
			->method('running')
			->with('alice')
			->willReturn(['id' => 'entry-uuid']);

		$response = $this->controller('alice')->timer();

		$this->assertSame(RunningTimerService::STATUS_RUNNING, $response->getData()['status']);
		$this->assertSame('entry-uuid', $response->getData()['entry']['id']);
	}//end testTimerResolvesWithTheCallersOwnId()

	/**
	 * A start without an object reaches the service as a general timer, with
	 * the caller's own id, and answers 200 with the running entry.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	public function testAStartWithoutAnObjectStartsAGeneralTimer(): void {
		$this->timers->expects($this->once())
			->method('start')
			->with('alice', '', '')
			->willReturn(['status' => RunningTimerService::STATUS_RUNNING, 'entry' => ['id' => 'general-1']]);

		$response = $this->controller('alice')->startTimer();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('general-1', $response->getData()['entry']['id']);
	}//end testAStartWithoutAnObjectStartsAGeneralTimer()

	/**
	 * Half a reference answers 400; a second timer answers 409 with the
	 * entry that is running.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	public function testStartRefusalsMapToTheirStatusCodes(): void {
		$this->timers->method('start')->willReturnCallback(
			static fn (string $uid, string $type, string $ref): array => ($type === '' && $ref !== '')
				? ['status' => RunningTimerService::STATUS_INVALID, 'error' => 'half']
				: ['status' => RunningTimerService::STATUS_ALREADY_RUNNING, 'entry' => ['id' => 'general-1']]
		);

		$half = $this->controller('alice')->startTimer(null, 'case-uuid');
		$second = $this->controller('alice')->startTimer();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $half->getStatus());
		$this->assertSame(Http::STATUS_CONFLICT, $second->getStatus());
		$this->assertSame('general-1', $second->getData()['entry']['id']);
	}//end testStartRefusalsMapToTheirStatusCodes()

	/**
	 * No session, no timer. The endpoints are NoAdminRequired, not public.
	 *
	 * @return void
	 */
	public function testEveryEndpointRefusesWithoutASession(): void {
		$this->timers->expects($this->never())->method('running');
		$this->timers->expects($this->never())->method('start');
		$this->timers->expects($this->never())->method('stop');

		$controller = $this->controller(null);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->timer()->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->startTimer('dossiq:case', 'x')->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->stopTimer()->getStatus());
	}//end testEveryEndpointRefusesWithoutASession()

	/**
	 * A second start answers 409 and carries the entry already running, so the
	 * caller can name the object being timed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	public function testASecondStartAnswersConflictAndNamesTheRunningObject(): void {
		$this->timers->method('start')->willReturn(
			[
				'status' => RunningTimerService::STATUS_ALREADY_RUNNING,
				'entry' => ['domainObjectRef' => 'other-case'],
			]
		);

		$response = $this->controller('alice')->startTimer('dossiq:case', 'this-case');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('other-case', $response->getData()['entry']['domainObjectRef']);
	}//end testASecondStartAnswersConflictAndNamesTheRunningObject()

	/**
	 * A start missing half the object reference is a bad request, not a
	 * conflict and not a silent success.
	 *
	 * @return void
	 */
	public function testAStartWithoutAnObjectReferenceIsABadRequest(): void {
		$this->timers->method('start')->willReturn(
			['status' => RunningTimerService::STATUS_INVALID, 'error' => 'nope']
		);

		$this->assertSame(
			Http::STATUS_BAD_REQUEST,
			$this->controller('alice')->startTimer('dossiq:case', null)->getStatus()
		);
	}//end testAStartWithoutAnObjectReferenceIsABadRequest()

	/**
	 * A successful start is a plain 200 carrying the created entry.
	 *
	 * @return void
	 */
	public function testAStartAnswersTheCreatedEntry(): void {
		$this->timers->expects($this->once())
			->method('start')
			->with('alice', 'dossiq:case', 'case-uuid')
			->willReturn(['status' => RunningTimerService::STATUS_RUNNING, 'entry' => ['id' => 'new']]);

		$response = $this->controller('alice')->startTimer('dossiq:case', 'case-uuid');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('new', $response->getData()['entry']['id']);
	}//end testAStartAnswersTheCreatedEntry()

	/**
	 * Stopping resolves from the caller and takes no arguments at all, so
	 * stopping someone else's timer is not a request that can be phrased.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
	 */
	public function testStopResolvesFromTheCallerAlone(): void {
		$this->timers->expects($this->once())
			->method('stop')
			->with('alice')
			->willReturn(['status' => RunningTimerService::STATUS_STOPPED, 'entry' => ['hours' => 2.0]]);

		$response = $this->controller('alice')->stopTimer();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(2.0, $response->getData()['entry']['hours']);
	}//end testStopResolvesFromTheCallerAlone()

	/**
	 * Stopping nothing is a 404 with a sentence a person can act on.
	 *
	 * @return void
	 */
	public function testStoppingNothingAnswersNotFound(): void {
		$this->timers->method('stop')->willReturn(['status' => RunningTimerService::STATUS_NONE]);

		$response = $this->controller('alice')->stopTimer();

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertNotEmpty($response->getData()['error']);
	}//end testStoppingNothingAnswersNotFound()

	/**
	 * A deliberate refusal keeps its own message. The sentence is written for a
	 * person to read and is the entire point of raising the exception.
	 *
	 * @return void
	 */
	public function testARefusalKeepsItsMessage(): void {
		$this->timers->method('running')->willThrowException(
			new HoursWriteRefusedException('Er is geen medewerker gekoppeld aan je account.')
		);

		$response = $this->controller('alice')->timer();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Er is geen medewerker gekoppeld aan je account.', $response->getData()['error']);
	}//end testARefusalKeepsItsMessage()

	/**
	 * A refusal is logged at info without its text, which can name the
	 * person; the response still carries it.
	 *
	 * @return void
	 */
	public function testARefusalIsLoggedWithoutItsText(): void {
		$this->timers->method('running')->willThrowException(new HoursWriteRefusedException('Er is geen medewerker gekoppeld aan je account.'));
		$logger = new RecordingLogger();

		$this->controller('alice', $logger)->timer();

		$this->assertSame([['info', 'TimeEntryController: a timer request was refused.', ['exceptionClass' => HoursWriteRefusedException::class]]], $logger->records);
	}//end testARefusalIsLoggedWithoutItsText()

	/**
	 * The day's hours are read with the CALLER's id and the asked date, and
	 * summed; an entry without hours (a running timer) adds nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entries-summary/spec.md#requirement-a-user-reads-their-own-hours-of-a-day
	 */
	public function testSummarySumsTheCallersOwnEntriesOfTheDay(): void {
		$this->gateway->expects($this->once())
			->method('findFiltered')
			->with('TimeEntry', ['userId' => 'alice', 'date' => '2026-10-07'])
			->willReturn([
				['userId' => 'alice', 'date' => '2026-10-07', 'hours' => 1.5],
				['userId' => 'alice', 'date' => '2026-10-07', 'hours' => '0.75'],
				['userId' => 'alice', 'date' => '2026-10-07', 'hours' => 0.5],
				['userId' => 'alice', 'date' => '2026-10-07', 'startedAt' => '2026-10-07T15:00:00Z'],
			]);

		$response = $this->controller('alice')->summary('2026-10-07');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['date' => '2026-10-07', 'hours' => 2.75, 'entries' => 3], $response->getData());
	}//end testSummarySumsTheCallersOwnEntriesOfTheDay()

	/**
	 * A row the store hands back for someone else is never counted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entries-summary/spec.md#requirement-a-user-reads-their-own-hours-of-a-day
	 */
	public function testSummaryNeverCountsAnotherUsersEntry(): void {
		$this->gateway->method('findFiltered')->willReturn([
			['userId' => 'alice', 'date' => '2026-10-07', 'hours' => 2],
			['userId' => 'bob', 'date' => '2026-10-07', 'hours' => 8],
		]);

		$response = $this->controller('alice')->summary('2026-10-07');

		$this->assertSame(2.0, $response->getData()['hours']);
		$this->assertSame(1, $response->getData()['entries']);
	}//end testSummaryNeverCountsAnotherUsersEntry()

	/**
	 * Without a date the summary is of today.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entries-summary/spec.md#requirement-a-user-reads-their-own-hours-of-a-day
	 */
	public function testSummaryDefaultsToToday(): void {
		$today = (new \DateTimeImmutable('now'))->format('Y-m-d');
		$this->gateway->expects($this->once())
			->method('findFiltered')
			->with('TimeEntry', ['userId' => 'alice', 'date' => $today])
			->willReturn([]);

		$response = $this->controller('alice')->summary();

		$this->assertSame(['date' => $today, 'hours' => 0.0, 'entries' => 0], $response->getData());
	}//end testSummaryDefaultsToToday()

	/**
	 * No session is 401 before anything is read; a date that is not a day is 400.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entries-summary/spec.md#requirement-a-user-reads-their-own-hours-of-a-day
	 */
	public function testSummaryRefusesWithoutASessionAndOnABadDate(): void {
		$this->gateway->expects($this->never())->method('findFiltered');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(null)->summary('2026-10-07')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller('alice')->summary('2026-13-40')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller('alice')->summary('yesterday')->getStatus());
	}//end testSummaryRefusesWithoutASessionAndOnABadDate()

	/**
	 * A failed read is a 500 with a sentence, never a zero that reads as "no hours".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entries-summary/spec.md#requirement-a-user-reads-their-own-hours-of-a-day
	 */
	public function testSummaryFailsClosed(): void {
		$this->gateway->method('findFiltered')->willThrowException(new \RuntimeException('register down'));

		$response = $this->controller('alice')->summary('2026-10-07');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertArrayNotHasKey('hours', $response->getData());
	}//end testSummaryFailsClosed()

	/**
	 * A failed read is logged with the exception class only, and an entry
	 * without numeric hours is neither summed nor counted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/time-entries-summary/spec.md#requirement-a-user-reads-their-own-hours-of-a-day
	 */
	public function testSummaryLogsAFailedReadAndSkipsEntriesWithoutHours(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('TimeEntryController: the hours of a day could not be read.', ['exceptionClass' => \RuntimeException::class]);
		$calls = 0;
		$this->gateway->method('findFiltered')->willReturnCallback(
			static function () use (&$calls): array {
				$calls++;
				if ($calls === 1) {
					throw new \RuntimeException('register down');
				}

				return [
					['userId' => 'alice', 'hours' => 'n/a'],
					['userId' => 'alice', 'hours' => null],
					['userId' => 'alice', 'hours' => '1.25'],
					['userId' => 'alice', 'hours' => 2],
				];
			}
		);

		$failed = $this->controller('alice', $logger)->summary('2026-10-07');
		$this->assertSame(['error' => 'Je uren konden niet worden gelezen.'], $failed->getData());

		$response = $this->controller('alice')->summary(' 2026-10-07 ');
		$this->assertSame(['date' => '2026-10-07', 'hours' => 3.25, 'entries' => 2], $response->getData());
	}//end testSummaryLogsAFailedReadAndSkipsEntriesWithoutHours()

	/**
	 * The estimate needs both halves of the object reference, and answers 400
	 * before anything is read when either is blank.
	 *
	 * @return void
	 */
	public function testEstimateRefusesAnUnnamedObject(): void {
		$this->gateway->expects($this->never())->method('findFiltered');

		$controller = $this->controller('alice');
		$response   = $controller->estimate(' ', 'case-uuid');
		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'domainObjectType en domainObjectRef zijn verplicht.'], $response->getData());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->estimate('dossiq:case', null)->getStatus());
	}//end testEstimateRefusesAnUnnamedObject()

	/**
	 * Without a session the estimate is 401 and nothing is read.
	 *
	 * @return void
	 */
	public function testEstimateRefusesWithoutASession(): void {
		$this->gateway->expects($this->never())->method('findFiltered');

		$response = $this->controller(null)->estimate('dossiq:case', 'case-uuid');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Log in om de uren te bekijken.'], $response->getData());
	}//end testEstimateRefusesWithoutASession()

	/**
	 * The estimate reads the estimates and entries of the trimmed object ref
	 * and hands both to the estimate service, answering its summary.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hours-leaf/spec.md#REQ-HL-EST-002
	 */
	public function testEstimateSummarisesTheObjectsEstimatesAndEntries(): void {
		$this->gateway->expects($this->exactly(2))
			->method('findFiltered')
			->willReturnCallback(
				static function (string $schema, array $filters): array {
					TestCase::assertSame(['domainObjectRef' => 'case-uuid'], $filters);

					return [['schema' => $schema]];
				}
			);
		$estimates = $this->createMock(TimeEstimateService::class);
		$estimates->expects($this->once())
			->method('summary')
			->with(
				[['schema' => 'TimeEstimate']],
				[['schema' => 'TimeEntry']],
				'dossiq:case',
				'case-uuid'
			)
			->willReturn(['remaining' => 4.5]);

		$response = $this->controller('alice', null, $estimates)->estimate(' dossiq:case ', ' case-uuid ');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['remaining' => 4.5], $response->getData());
	}//end testEstimateSummarisesTheObjectsEstimatesAndEntries()

	/**
	 * A failed read is a 500, logged with the exception class only.
	 *
	 * @return void
	 */
	public function testEstimateFailsClosedAndLogsTheClass(): void {
		$this->gateway->method('findFiltered')->willThrowException(new \RuntimeException('register down'));
		$logger = new RecordingLogger();

		$response = $this->controller('alice', $logger)->estimate('dossiq:case', 'case-uuid');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'De schatting kon niet worden gelezen.'], $response->getData());
		$this->assertSame([['error', 'TimeEntryController: the estimate of an object could not be read.', ['exceptionClass' => \RuntimeException::class]]], $logger->records);
	}//end testEstimateFailsClosedAndLogsTheClass()

	/**
	 * A refused start or stop answers 400 with the refusal's own sentence.
	 *
	 * @return void
	 */
	public function testARefusedStartOrStopKeepsItsMessage(): void {
		$this->timers->method('start')->willThrowException(new HoursWriteRefusedException('Start geweigerd.'));
		$this->timers->method('stop')->willThrowException(new HoursWriteRefusedException('Stop geweigerd.'));

		$start = $this->controller('alice')->startTimer('dossiq:case', 'case-uuid');
		$stop  = $this->controller('alice')->stopTimer();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $start->getStatus());
		$this->assertSame('Start geweigerd.', $start->getData()['error']);
		$this->assertSame(Http::STATUS_BAD_REQUEST, $stop->getStatus());
		$this->assertSame('Stop geweigerd.', $stop->getData()['error']);
	}//end testARefusedStartOrStopKeepsItsMessage()

}//end class
