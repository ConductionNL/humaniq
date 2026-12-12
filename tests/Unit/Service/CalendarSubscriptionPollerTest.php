<?php

/**
 * CalendarSubscriptionPoller tests
 *
 * Pins the two properties that decide whether a subscribed calendar helps or
 * harms: a failed poll keeps the periods it read last time, and nothing this
 * class does writes to the feed.
 *
 * The successful poll comes first as the control. Without it, "the cache
 * survived a failure" cannot be told apart from "the cache is never written".
 *
 * The gateway double uses `onlyMethods`, so it cannot answer a method
 * HoursRegisterGateway does not have.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\CalendarSubscriptionPoller;
use OCA\Humaniq\Service\HoursRegisterGateway;
use OCA\Humaniq\Service\IcalBusyParser;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Unit tests for CalendarSubscriptionPoller.
 */
class CalendarSubscriptionPollerTest extends TestCase {

	/**
	 * The writes the poller made, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $writes = [];

	/**
	 * The requests the poller issued, as [method, url] pairs.
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $requests = [];

	/**
	 * Reset the recorders.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->writes = [];
		$this->requests = [];
	}//end setUp()

	/**
	 * One subscription that has been polled successfully before.
	 *
	 * @return array<string, mixed> The subscription.
	 */
	private function subscription(): array {
		return [
			'id' => 'sub-1',
			'employeeId' => 'emp-1',
			'feedUrl' => 'https://calendar.example.invalid/emp-1.ics',
			'active' => true,
			'lastPollStatus' => 'ok',
			'busyPeriods' => [['start' => '2026-06-01T09:00:00+02:00', 'end' => '2026-06-01T10:00:00+02:00']],
		];
	}//end subscription()

	/**
	 * Build a poller whose HTTP client answers one body, or throws.
	 *
	 * @param string|null $body The iCalendar body, or null to fail the request.
	 *
	 * @return CalendarSubscriptionPoller The subject.
	 */
	private function poller(?string $body): CalendarSubscriptionPoller {
		$gateway = $this->getMockBuilder(HoursRegisterGateway::class)
			->disableOriginalConstructor()
			->onlyMethods(['loadAll', 'save'])
			->getMock();

		$gateway->method('loadAll')->willReturn([$this->subscription()]);
		$gateway->method('save')->willReturnCallback(
			function (array $payload, string $schema, ?string $uuid = null): object {
				$this->writes[] = ['payload' => $payload, 'schema' => $schema, 'uuid' => $uuid];

				return new \stdClass();
			}
		);

		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn((string)$body);

		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturnCallback(
			function (string $url, array $options = []) use ($body, $response): IResponse {
				$this->requests[] = ['GET', $url];
				if ($body === null) {
					throw new RuntimeException('could not connect');
				}

				return $response;
			}
		);

		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);

		return new CalendarSubscriptionPoller(
			gateway: $gateway,
			clientService: $clientService,
			parser: new IcalBusyParser(),
			logger: new NullLogger()
		);
	}//end poller()

	/**
	 * The control: a feed that answers is cached, and the cached periods carry
	 * nothing but their start and end.
	 *
	 * @return void
	 */
	public function testASuccessfulPollCachesThePeriods(): void {
		$ical = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nSUMMARY:Tandarts\r\n"
			. "DTSTART:20260604T070000Z\r\nDTEND:20260604T100000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

		$report = $this->poller($ical)->pollAll();

		$this->assertSame(['polled' => 1, 'ok' => 1, 'degraded' => 0], $report);
		$this->assertCount(1, $this->writes);

		$payload = $this->writes[0]['payload'];
		$this->assertSame('ok', $payload['lastPollStatus']);
		$this->assertCount(1, $payload['busyPeriods']);
		$this->assertSame(['start', 'end'], array_keys($payload['busyPeriods'][0]));
		$this->assertStringNotContainsString('Tandarts', json_encode($payload) ?: '');
	}//end testASuccessfulPollCachesThePeriods()

	/**
	 * An unreachable feed does not empty an agenda: the degradation is
	 * recorded and the previously cached periods are written back unchanged.
	 *
	 * @return void
	 */
	public function testAnUnreachableFeedKeepsThePreviousCache(): void {
		$report = $this->poller(null)->pollAll();

		$this->assertSame(['polled' => 1, 'ok' => 0, 'degraded' => 1], $report);
		$this->assertCount(1, $this->writes);

		$payload = $this->writes[0]['payload'];
		$this->assertSame('unreachable', $payload['lastPollStatus']);
		$this->assertSame(
			$this->subscription()['busyPeriods'],
			$payload['busyPeriods'],
			'A calendar server that is briefly down must not make somebody look free all week'
		);
	}//end testAnUnreachableFeedKeepsThePreviousCache()

	/**
	 * Something that answers but is not a calendar is a failed read, not an
	 * empty one.
	 *
	 * @return void
	 */
	public function testAnAnswerThatIsNotACalendarIsADegradation(): void {
		$report = $this->poller('<html><body>Sign in</body></html>')->pollAll();

		$this->assertSame(1, $report['degraded']);
		$this->assertSame('unreadable', $this->writes[0]['payload']['lastPollStatus']);
		$this->assertSame($this->subscription()['busyPeriods'], $this->writes[0]['payload']['busyPeriods']);
	}//end testAnAnswerThatIsNotACalendarIsADegradation()

	/**
	 * The cached row keeps the subscription's fields in their order without
	 * its id and @self, replaces the periods and adds the poll stamp; an empty
	 * calendar is an empty cache, not a degradation.
	 *
	 * @return void
	 */
	public function testThePayloadOfASuccessfulPoll(): void {
		$subscription = ['@self' => ['id' => 'sub-1'], 'id' => ' sub-1 ', 'feedUrl' => ' https://calendar.example.invalid/x.ics ', 'busyPeriods' => [['start' => 'a', 'end' => 'b']], 'active' => true];

		$this->assertTrue($this->poller("BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n")->poll($subscription));

		$this->assertSame([['GET', 'https://calendar.example.invalid/x.ics']], $this->requests);
		$this->assertSame('CalendarSubscription', $this->writes[0]['schema']);
		$this->assertSame('sub-1', $this->writes[0]['uuid']);
		$payload = $this->writes[0]['payload'];
		$this->assertSame(['feedUrl', 'busyPeriods', 'active', 'lastPolledAt', 'lastPollStatus'], array_keys($payload));
		$this->assertSame([], $payload['busyPeriods']);
		$this->assertSame('ok', $payload['lastPollStatus']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $payload['lastPolledAt']);
	}//end testThePayloadOfASuccessfulPoll()

	/**
	 * A subscription without an address or an id is not polled at all, and a
	 * cache that cannot be written is a failed poll.
	 *
	 * @return void
	 */
	public function testABlankSubscriptionIsSkippedAndAFailedCacheIsAFailure(): void {
		$poller = $this->poller("BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n");
		$this->assertFalse($poller->poll(['id' => 'sub-1', 'feedUrl' => ' ']));
		$this->assertFalse($poller->poll(['id' => '', 'feedUrl' => 'https://calendar.example.invalid/x.ics']));
		$this->assertSame([], $this->requests);
		$this->assertSame([], $this->writes);

		$gateway = $this->getMockBuilder(HoursRegisterGateway::class)->disableOriginalConstructor()->onlyMethods(['save'])->getMock();
		$gateway->expects($this->once())->method('save')->willThrowException(new RuntimeException('store down'));
		$response = $this->createMock(IResponse::class);
		$response->method('getBody')->willReturn("BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n");
		$client = $this->createMock(IClient::class);
		$client->method('get')->willReturn($response);
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('humaniq: the busy periods of calendar subscription sub-1 could not be cached: store down');

		$failing = new CalendarSubscriptionPoller(gateway: $gateway, clientService: $clientService, parser: new IcalBusyParser(), logger: $logger);

		$this->assertFalse($failing->poll($this->subscription()));
	}//end testABlankSubscriptionIsSkippedAndAFailedCacheIsAFailure()

	/**
	 * Nothing is written outward: every request the poller makes against a
	 * subscribed address is a GET.
	 *
	 * @return void
	 */
	public function testOnlyReadsAreIssuedAgainstTheFeed(): void {
		$ical = "BEGIN:VCALENDAR\r\nBEGIN:VEVENT\r\nDTSTART:20260604T070000Z\r\nDTEND:20260604T080000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
		$this->poller($ical)->pollAll();

		$this->assertSame([['GET', 'https://calendar.example.invalid/emp-1.ics']], $this->requests);
		foreach ($this->writes as $write) {
			$this->assertSame(
				'CalendarSubscription',
				$write['schema'],
				'Every write the poller makes lands in humaniq, never in the feed'
			);
		}
	}//end testOnlyReadsAreIssuedAgainstTheFeed()

	/**
	 * An inactive subscription is not polled and not counted.
	 *
	 * @return void
	 */
	public function testAnInactiveSubscriptionIsNotPolled(): void {
		$gateway = $this->getMockBuilder(HoursRegisterGateway::class)->disableOriginalConstructor()->onlyMethods(['loadAll', 'save'])->getMock();
		$gateway->method('loadAll')->willReturn([array_merge($this->subscription(), ['active' => false])]);
		$gateway->expects(self::never())->method('save');
		$clientService = $this->createMock(IClientService::class);
		$clientService->expects(self::never())->method('newClient');

		$report = (new CalendarSubscriptionPoller($gateway, $clientService, new IcalBusyParser(), new NullLogger()))->pollAll();

		self::assertSame(['polled' => 0, 'ok' => 0, 'degraded' => 0], $report);
	}//end testAnInactiveSubscriptionIsNotPolled()

	/**
	 * A degradation that cannot be recorded is logged as a warning and still answers false.
	 *
	 * @return void
	 */
	public function testAnUnrecordableDegradationIsLogged(): void {
		$gateway = $this->getMockBuilder(HoursRegisterGateway::class)->disableOriginalConstructor()->onlyMethods(['loadAll', 'save'])->getMock();
		$gateway->expects(self::once())->method('save')->willThrowException(new RuntimeException('register read-only'));
		$client = $this->createMock(IClient::class);
		$client->method('get')->willThrowException(new RuntimeException('could not connect'));
		$clientService = $this->createMock(IClientService::class);
		$clientService->method('newClient')->willReturn($client);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('info')->with(self::stringContains('sub-1 kon niet worden gelezen (unreachable): could not connect'));
		$logger->expects(self::once())->method('warning')->with('humaniq: the degradation of calendar subscription sub-1 could not be recorded: register read-only');

		self::assertFalse((new CalendarSubscriptionPoller($gateway, $clientService, new IcalBusyParser(), $logger))->poll($this->subscription()));
	}//end testAnUnrecordableDegradationIsLogged()
}//end class
